<?php

namespace App\Modules\Shared\Import;

use App\Models\User;
use App\Modules\Shared\Domain\Models\Import;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;
use Throwable;

/**
 * Valida todas as linhas e grava tudo-ou-nada (ADR 009, RN-12 da spec Frota).
 * Corre com o utilizador que carregou o ficheiro como contexto (isolamento por delegação e autoria da auditoria).
 */
class ProcessImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $importId)
    {
        // Fila própria: importações longas não atrasam emails/MFA e têm retry_after > timeout (ver config/queue.php).
        $this->onQueue('imports');

        if (config('queue.default') === 'redis') {
            $this->onConnection('redis-imports');
        }
    }

    public function handle(ImportRegistry $registry, CauserResolver $causer): void
    {
        // Transição atómica: só um worker processa a importação (evita duplicação em reentregas).
        $claimed = Import::query()->whereKey($this->importId)->where('status', 'pending')->update(['status' => 'processing']);

        if ($claimed === 0) {
            return;
        }

        $import = Import::query()->findOrFail($this->importId);
        $user = User::query()->findOrFail($import->user_id);

        Auth::setUser($user);
        $causer->setCauser($user);

        try {
            $importer = $registry->make($import->type);

            if (! $user->is_active || ! $importer->authorize($user)) {
                $this->fail($import, [['line' => 0, 'column' => '', 'message' => 'Sem permissão para este tipo de importação.']], 0);

                return;
            }

            [$rows, $errors, $total] = $this->validateAll($import, $importer, $user);

            if ($errors !== []) {
                $this->fail($import, $errors, $total);

                return;
            }

            DB::transaction(fn () => $importer->store($rows, $user));

            $import->update(['status' => 'completed', 'rows_total' => $total, 'rows_imported' => count($rows), 'errors' => null, 'finished_at' => now()]);

            activity('import')->event('import-completed')->causedBy($user)->performedOn($import)
                ->withProperties(['type' => $import->type, 'file' => $import->original_name, 'rows' => count($rows)])
                ->log("Importação concluída: {$importer->label()}");
        } catch (RuntimeException $e) {
            $this->fail($import, [['line' => 0, 'column' => '', 'message' => $e->getMessage()]], 0);
        } catch (ValidationException $e) {
            // Regra de negócio verificada na gravação (ex.: conflito com dados alterados entretanto).
            $this->fail($import, array_map(fn (string $m) => ['line' => 0, 'column' => '', 'message' => $m], array_values(Arr::flatten($e->errors()))), 0);
        } catch (Throwable $e) {
            $this->fail($import, [['line' => 0, 'column' => '', 'message' => 'Erro inesperado ao processar o ficheiro. Contacte o suporte.']], 0);
            report($e);
        } finally {
            $causer->setCauser(null);
            Auth::forgetUser();
        }
    }

    /** Worker morto ou tempo limite: a importação não fica eternamente «A validar». */
    public function failed(?Throwable $exception): void
    {
        $import = Import::query()->find($this->importId);

        if ($import === null || ! in_array($import->status, ['pending', 'processing'], true)) {
            return;
        }

        $this->fail($import, [['line' => 0, 'column' => '', 'message' => 'A importação foi interrompida (tempo limite ou falha do servidor). Nada foi importado; volte a carregar o ficheiro.']], 0);
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array{line: int, column: string, message: string}>, 2: int}
     */
    private function validateAll(Import $import, Importer $importer, User $user): array
    {
        $columns = $importer->columns();
        $path = Storage::disk('local')->path($import->path);
        $rows = [];
        $errors = [];
        $total = 0;

        $extension = pathinfo($import->original_name, PATHINFO_EXTENSION);

        foreach (SpreadsheetFile::rows($path, $extension, $columns, Import::MAX_ROWS * 2 + 1) as $line => $row) {
            if (++$total > Import::MAX_ROWS) {
                throw new RuntimeException('O ficheiro tem mais de '.Import::MAX_ROWS.' linhas. Divida-o em vários ficheiros.');
            }

            [$data, $rowErrors] = $importer->validate($row, $user);

            foreach ($rowErrors as $key => $message) {
                if (count($errors) < Import::MAX_ERRORS) {
                    $errors[] = ['line' => $line, 'column' => $columns[$key]['header'] ?? $key, 'message' => $message];
                }
            }

            if ($rowErrors === [] && $data !== null) {
                $rows[] = $data;
            }
        }

        if ($total === 0) {
            throw new RuntimeException('O ficheiro não tem linhas de dados.');
        }

        return [$rows, $errors, $total];
    }

    /**
     * @param  list<array{line: int, column: string, message: string}>  $errors
     */
    private function fail(Import $import, array $errors, int $total): void
    {
        $import->update(['status' => 'failed', 'errors' => $errors, 'rows_total' => $total, 'rows_imported' => 0, 'finished_at' => now()]);

        activity('import')->event('import-failed')->causedBy($import->user)->performedOn($import)
            ->withProperties(['type' => $import->type, 'file' => $import->original_name, 'rows' => $total, 'errors' => count($errors)])
            ->log('Importação recusada: '.count($errors).' erro(s)');
    }
}
