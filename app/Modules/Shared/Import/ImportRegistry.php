<?php

namespace App\Modules\Shared\Import;

use App\Models\User;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** Registo dos importadores disponíveis (singleton). */
class ImportRegistry
{
    /** @var array<string, class-string<Importer>> */
    private array $importers = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string<Importer>  $class
     */
    public function register(string $class): void
    {
        $this->importers[$this->container->make($class)->type()] = $class;
    }

    public function has(string $type): bool
    {
        return isset($this->importers[$type]);
    }

    /** Instância nova (estado por ficheiro). */
    public function make(string $type): Importer
    {
        if (! $this->has($type)) {
            throw new InvalidArgumentException("Tipo de importação desconhecido: {$type}");
        }

        return $this->container->make($this->importers[$type]);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function optionsFor(User $user): array
    {
        $options = [];

        foreach (array_keys($this->importers) as $type) {
            $importer = $this->make($type);

            if ($importer->authorize($user)) {
                $options[] = ['value' => $type, 'label' => $importer->label()];
            }
        }

        return $options;
    }
}
