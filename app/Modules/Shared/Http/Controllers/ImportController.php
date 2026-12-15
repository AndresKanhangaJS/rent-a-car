<?php

namespace App\Modules\Shared\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Shared\Domain\Models\Import;
use App\Modules\Shared\Http\ListQuery;
use App\Modules\Shared\Import\ImportRegistry;
use App\Modules\Shared\Import\ProcessImport;
use App\Modules\Shared\Import\SpreadsheetFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ADR 009: carregar ficheiro, acompanhar estado, relatório de erros, modelo. Cada utilizador vê as suas importações. */
class ImportController extends Controller
{
    public function index(Request $request, ImportRegistry $registry): Response
    {
        /** @var User $user */
        $user = $request->user();
        $list = ListQuery::fromRequest($request, ['created_at'], 'created_at', 'desc');

        $imports = Import::query()->where('user_id', $user->id)
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')
            ->simplePaginate($list->perPage)->withQueryString()
            ->through(fn (Import $i) => $this->present($i, $registry));

        return Inertia::render('imports/index', [
            'imports' => JsonResource::collection($imports),
            'types' => $registry->optionsFor($user),
            'filters' => $list->toArray(),
        ]);
    }

    public function show(Request $request, Import $import, ImportRegistry $registry): Response
    {
        abort_unless($import->user_id === $request->user()?->id, 403);

        return Inertia::render('imports/show', [
            'import' => [...$this->present($import, $registry), 'errors' => $import->errors ?? []],
        ]);
    }

    public function store(Request $request, ImportRegistry $registry): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'type' => ['required', 'string', Rule::in(array_column($registry->optionsFor($user), 'value'))],
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv', 'mimes:xlsx,csv,txt'],
        ], [
            'type.in' => 'Tipo de importação inválido ou sem permissão.',
            'file.extensions' => 'Use um ficheiro .xlsx ou .csv.',
            'file.mimes' => 'Use um ficheiro .xlsx ou .csv.',
            'file.max' => 'O ficheiro não pode exceder 5 MB.',
        ], ['file' => 'ficheiro', 'type' => 'tipo']);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('imports', Str::uuid().'.'.$extension, 'local');

        $import = Import::query()->create([
            'type' => $request->string('type')->toString(),
            'status' => 'pending',
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'path' => (string) $path,
            'user_id' => $user->id,
        ]);

        activity('import')->event('import-uploaded')->causedBy($user)->performedOn($import)
            ->withProperties(['type' => $import->type, 'file' => $import->original_name])
            ->log('Ficheiro de importação carregado');

        ProcessImport::dispatch($import->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficheiro recebido. A validação está em curso.']);

        return to_route('imports.show', $import);
    }

    public function template(Request $request, string $type, ImportRegistry $registry): BinaryFileResponse
    {
        abort_unless($registry->has($type), 404);
        $importer = $registry->make($type);
        abort_unless($importer->authorize($request->user()), 403);

        $path = sys_get_temp_dir().'/'.Str::uuid().'.xlsx';
        SpreadsheetFile::writeTemplate($path, $importer->columns());

        return response()->download($path, 'modelo-'.Str::slug($importer->label()).'.xlsx')->deleteFileAfterSend();
    }

    /** Relatório de erros em CSV (com protecção contra injecção de fórmulas). */
    public function errors(Request $request, Import $import): StreamedResponse
    {
        abort_unless($import->user_id === $request->user()?->id, 403);

        return response()->streamDownload(function () use ($import) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Linha', 'Coluna', 'Erro'], ';', escape: '');
            foreach ($import->errors ?? [] as $error) {
                fputcsv($out, array_map(self::safeCell(...), [(string) $error['line'], $error['column'], $error['message']]), ';', escape: '');
            }
            fclose($out);
        }, "erros-importacao-{$import->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function safeCell(string $value): string
    {
        // Fórmulas (também precedidas de espaços) e DDE com «|» não são interpretadas pela folha de cálculo.
        return preg_match('/^(\s*[=+\-@|]|[\t\r])/u', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Import $import, ImportRegistry $registry): array
    {
        return [
            'id' => $import->id,
            'type' => $import->type,
            'type_label' => $registry->has($import->type) ? $registry->make($import->type)->label() : $import->type,
            'status' => $import->status,
            'original_name' => $import->original_name,
            'rows_total' => $import->rows_total,
            'rows_imported' => $import->rows_imported,
            'errors_count' => count($import->errors ?? []),
            'created_at' => $import->created_at?->toIso8601String(),
            'finished_at' => $import->finished_at?->toIso8601String(),
        ];
    }
}
