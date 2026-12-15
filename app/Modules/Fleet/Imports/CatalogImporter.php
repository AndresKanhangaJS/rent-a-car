<?php

namespace App\Modules\Fleet\Imports;

use App\Models\User;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Shared\Import\Importer;
use Illuminate\Support\Str;

/** Marcas e modelos (D7): cria a marca se não existir; modelo repetido é erro. */
class CatalogImporter implements Importer
{
    /** @var array<string, bool>|null */
    private ?array $existing = null;

    /** @var array<string, true> */
    private array $seen = [];

    public function type(): string
    {
        return 'fleet.catalog';
    }

    public function label(): string
    {
        return 'Marcas e modelos';
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::CatalogManage->value);
    }

    public function columns(): array
    {
        return [
            'make' => ['header' => 'Marca', 'example' => 'Toyota', 'required' => true],
            'model' => ['header' => 'Modelo', 'example' => 'Land Cruiser', 'required' => true],
        ];
    }

    public function validate(array $row, User $user): array
    {
        $this->existing ??= VehicleModel::query()->with('make:id,name')->get(['id', 'make_id', 'name'])
            ->mapWithKeys(fn (VehicleModel $m) => [self::key($m->make->name, $m->name) => true])->all();

        $make = trim($row['make'] ?? '');
        $model = trim($row['model'] ?? '');
        $errors = [];

        foreach (['make' => $make, 'model' => $model] as $field => $value) {
            if ($value === '') {
                $errors[$field] = 'Campo obrigatório.';
            } elseif (mb_strlen($value) > 80) {
                $errors[$field] = 'Máximo 80 caracteres.';
            }
        }

        if ($errors === []) {
            $key = self::key($make, $model);
            if (isset($this->existing[$key])) {
                $errors['model'] = 'Este modelo já existe no catálogo.';
            } elseif (isset($this->seen[$key])) {
                $errors['model'] = 'Modelo repetido no ficheiro.';
            }
            $this->seen[$key] = true;
        }

        return $errors === [] ? [['make' => $make, 'model' => $model], []] : [null, $errors];
    }

    public function store(array $rows, User $user): void
    {
        /** @var array<string, int> $makes */
        $makes = [];

        foreach ($rows as $row) {
            $key = mb_strtolower($row['make']);
            // Collation utf8mb4_unicode_ci: comparação sem maiúsculas que usa o índice único.
            $makes[$key] ??= VehicleMake::query()->where('name', $row['make'])->value('id')
                ?? VehicleMake::query()->create(['name' => $row['make'], 'is_active' => true])->id;

            VehicleModel::query()->create(['make_id' => $makes[$key], 'name' => $row['model'], 'is_active' => true]);
        }
    }

    private static function key(string $make, string $model): string
    {
        return Str::lower(Str::ascii(trim($make))).'|'.Str::lower(Str::ascii(trim($model)));
    }
}
