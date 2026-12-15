<?php

namespace App\Modules\Shared\Import;

use App\Models\User;
use App\Modules\Shared\Domain\Models\Import;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    public function __construct(public readonly int $importId) {}

    public function handle(ImportRegistry $registry, CauserResolver $causer): void
    {
        $import = Import::query()->findOrFail($this->importId);
        $user = User::query()->findOrFail($import->user_id);

        if ($import->status !== 'pending' || ! $user->is_active) {
            return;
        }

        $import->update(['status' => 'processing']);
        $importer = $registry->make($import->type);

        Auth::setUser($user);
        $causer->setCauser($user);

        try {
            if (! $importer->authorize($user)) {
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
        } catch (Throwable $e) {
            $this->fail($import, [['line' => 0, 'column' => '', 'message' => 'Erro inesperado ao processar o ficheiro. Contacte o suporte.']], 0);
            report($e);
        } finally {
            $causer->setCauser(null);
            Auth::forgetUser();
        }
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

        foreach (SpreadsheetFile::rows($path, pathinfo($import->original_name, PATHINFO_EXTENSION), $columns) as $line => $row) {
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
    }
}
