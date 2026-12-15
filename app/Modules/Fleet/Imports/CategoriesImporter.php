<?php

namespace App\Modules\Fleet\Imports;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\SaveVehicleCategory;
use App\Modules\Fleet\Http\Requests\CategoryRequest;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Shared\Import\Importer;
use Illuminate\Support\Facades\Validator;

class CategoriesImporter implements Importer
{
    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(private readonly SaveVehicleCategory $save) {}

    public function type(): string
    {
        return 'fleet.categories';
    }

    public function label(): string
    {
        return 'Categorias de viatura';
    }

    public function authorize(User $user): bool
    {
        return $user->can(Permission::CategoriesManage->value);
    }

    public function columns(): array
    {
        return [
            'code' => ['header' => 'Código', 'example' => 'SUV', 'required' => true],
            'name' => ['header' => 'Nome', 'example' => 'SUV', 'required' => true],
            'acriss_code' => ['header' => 'Código ACRISS', 'example' => 'IFAR', 'required' => false],
            'description' => ['header' => 'Descrição', 'example' => '', 'required' => false],
        ];
    }

    public function validate(array $row, User $user): array
    {
        $input = [
            'code' => mb_strtoupper(trim($row['code'] ?? '')),
            'name' => trim($row['name'] ?? ''),
            'acriss_code' => ($row['acriss_code'] ?? '') === '' ? null : mb_strtoupper(trim($row['acriss_code'])),
            'description' => ($row['description'] ?? '') === '' ? null : $row['description'],
            'is_active' => true,
        ];

        $validator = Validator::make($input, CategoryRequest::rulesFor(null), [], ['code' => 'código', 'name' => 'nome', 'acriss_code' => 'código ACRISS']);
        $errors = array_map(fn (array $m) => $m[0], $validator->errors()->messages());

        foreach (['code', 'name'] as $key) {
            $k = $key.'|'.mb_strtolower($input[$key]);
            if ($input[$key] !== '' && isset($this->seen[$k])) {
                $errors[$key] ??= 'Valor repetido no ficheiro.';
            }
            $this->seen[$k] = true;
        }

        return $errors === [] ? [$validator->validated(), []] : [null, $errors];
    }

    public function store(array $rows, User $user): void
    {
        foreach ($rows as $data) {
            $this->save->handle($data);
        }
    }
}
