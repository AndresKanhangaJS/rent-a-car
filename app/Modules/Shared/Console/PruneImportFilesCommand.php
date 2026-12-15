<?php

namespace App\Modules\Shared\Console;

use App\Modules\Shared\Domain\Models\Import;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** ADR 009: ficheiros carregados são eliminados após 30 dias (o registo da importação mantém-se). */
class PruneImportFilesCommand extends Command
{
    protected $signature = 'imports:prune-files {--days=30}';

    protected $description = 'Elimina os ficheiros de importação mais antigos que N dias';

    public function handle(): int
    {
        $count = 0;

        Import::query()
            ->where('created_at', '<', now()->subDays((int) $this->option('days')))
            ->where('path', '!=', '')
            ->each(function (Import $import) use (&$count) {
                Storage::disk('local')->delete($import->path);
                $import->update(['path' => '']);
                $count++;
            });

        $this->info("{$count} ficheiro(s) eliminado(s).");

        return self::SUCCESS;
    }
}
