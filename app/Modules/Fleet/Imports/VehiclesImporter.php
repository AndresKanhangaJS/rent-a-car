<?php

namespace App\Modules\Fleet\Imports;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\ImportVehicles;
use App\Modules\Fleet\Application\VehicleRules;
use App\Modules\Fleet\Domain\Enums\FuelType;
use App\Modules\Fleet\Domain\Enums\Ownership;
use App\Modules\Fleet\Domain\Enums\Transmission;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Import\Importer;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** RF-12 / RN-12: importação de viaturas com as mesmas regras do registo manual. */
class VehiclesImporter implements Importer
{
    /** Chave do formulário => coluna do ficheiro (para devolver os erros na coluna certa). */
    private const array FIELD_TO_COLUMN = [
        'branch_id' => 'branch', 'category_id' => 'category', 'model_id' => 'model', 'plate' => 'plate',
        'plate_country' => 'plate_country', 'vin' => 'vin', 'year' => 'year', 'colour' => 'colour',
        'fuel_type' => 'fuel_type', 'transmission' => 'transmission', 'seats' => 'seats',
        'odometer_km' => 'odometer_km', 'ownership' => 'ownership', 'lessor' => 'lessor', 'notes' => 'notes',
    ];

    /** @var array<string, int>|null */
    private ?array $branches = null;

    /** @var array<string, int>|null */
    private ?array $categories = null;

    /** @var array<string, int>|null */
    private ?array $models = null;

    /** @var array<string, true>|null matrículas existentes (país|normalizada) */
    private ?array $existingPlates = null;

    /** @var array<string, true>|null */
    private ?array $existingVins = null;

    /** @var array<string, true> */
    private array $seenPlates = [];

    /** @var array<string, true> */
    private array $seenVins = [];

    public function __construct(private readonly ImportVehicles $import, private readonly BranchAccess $access) {}

    public function type(): string
    {
        return 'fleet.vehicles';
    }

    public function label(): string
    {
        return 'Viaturas';
    }

    public function authorize(User $user): bool
    {
        return $user->can('import', Vehicle::class);
    }

    public function columns(): array
    {
        return [
            'branch' => ['header' => 'Delegação (código)', 'example' => 'LDA-SEDE', 'required' => true],
            'category' => ['header' => 'Categoria (código)', 'example' => 'SUV', 'required' => true],
            'make' => ['header' => 'Marca', 'example' => 'Toyota', 'required' => true],
            'model' => ['header' => 'Modelo', 'example' => 'Hilux', 'required' => true],
            'plate' => ['header' => 'Matrícula', 'example' => 'LD-12-34-AB', 'required' => true],
            'plate_country' => ['header' => 'País da matrícula', 'example' => 'AO', 'required' => false],
            'vin' => ['header' => 'VIN', 'example' => 'JTEBU5JR0K5612345', 'required' => true],
            'year' => ['header' => 'Ano', 'example' => '2022', 'required' => true],
            'colour' => ['header' => 'Cor', 'example' => 'Branco', 'required' => true],
            'fuel_type' => ['header' => 'Combustível', 'example' => 'Gasóleo', 'required' => true],
            'transmission' => ['header' => 'Caixa', 'example' => 'Manual', 'required' => true],
            'seats' => ['header' => 'Lugares', 'example' => '5', 'required' => true],
            'odometer_km' => ['header' => 'Quilometragem', 'example' => '45000', 'required' => true],
            'ownership' => ['header' => 'Propriedade', 'example' => 'Própria', 'required' => false],
            'lessor' => ['header' => 'Entidade de leasing', 'example' => '', 'required' => false],
            'notes' => ['header' => 'Observações', 'example' => '', 'required' => false],
        ];
    }

    public function validate(array $row, User $user): array
    {
        $this->loadLookups();
        $errors = [];

        $branchId = $this->branches[mb_strtoupper($row['branch'] ?? '')] ?? null;
        $categoryId = $this->categories[mb_strtoupper($row['category'] ?? '')] ?? null;
        $modelId = $this->models[self::key($row['make'] ?? '').'|'.self::key($row['model'] ?? '')] ?? null;

        if (($row['branch'] ?? '') !== '' && $branchId === null) {
            $errors['branch'] = 'Delegação inexistente ou inactiva.';
        }
        if (($row['category'] ?? '') !== '' && $categoryId === null) {
            $errors['category'] = 'Categoria inexistente ou inactiva.';
        }
        if (($row['make'] ?? '') !== '' && ($row['model'] ?? '') !== '' && $modelId === null) {
            $errors['model'] = 'Marca/modelo não existe no catálogo (ou está inactivo).';
        }

        $input = VehicleRules::normalize([
            'branch_id' => $branchId ?? ($row['branch'] === '' ? null : 0),
            'category_id' => $categoryId ?? ($row['category'] === '' ? null : 0),
            'model_id' => $modelId ?? (($row['model'] ?? '') === '' ? null : 0),
            'plate' => $row['plate'] ?? '',
            'plate_country' => $row['plate_country'] ?? '',
            'vin' => $row['vin'] ?? '',
            'year' => $row['year'] ?? '',
            'colour' => $row['colour'] ?? '',
            'fuel_type' => self::enumValue(FuelType::class, $row['fuel_type'] ?? ''),
            'transmission' => self::enumValue(Transmission::class, $row['transmission'] ?? ''),
            'seats' => $row['seats'] ?? '',
            'odometer_km' => $row['odometer_km'] ?? '',
            'ownership' => ($row['ownership'] ?? '') === '' ? Ownership::Owned->value : self::enumValue(Ownership::class, $row['ownership']),
            'lessor' => ($row['lessor'] ?? '') === '' ? null : $row['lessor'],
            'notes' => ($row['notes'] ?? '') === '' ? null : $row['notes'],
        ]);

        // Mesmas regras do formulário (RN-12), sem as que consultam a BD por linha: delegação, categoria e
        // modelo já vêm resolvidos dos catálogos em memória; acesso, matrícula e VIN verificam-se abaixo.
        $rules = array_map(fn (array $r) => array_values(array_filter($r, 'is_string')), VehicleRules::rules($user, $input));
        $validator = Validator::make($input, $rules, VehicleRules::messages(), VehicleRules::attributes());

        if ($branchId !== null && ! $this->access->canAccess($user, $branchId)) {
            $errors['branch'] = 'Não tem acesso a esta delegação.';
        }

        foreach ($validator->errors()->messages() as $field => $messages) {
            $column = self::FIELD_TO_COLUMN[$field] ?? $field;
            $errors[$column] ??= $messages[0];
        }

        // Duplicados na frota e dentro do próprio ficheiro.
        $plateKey = ($input['plate_country'] ?? 'AO').'|'.Vehicle::normalizePlate((string) $input['plate']);
        if ($input['plate'] !== '' && isset($this->existingPlates[$plateKey])) {
            $errors['plate'] ??= 'Já existe uma viatura com esta matrícula.';
        }
        if ($input['vin'] !== '' && isset($this->existingVins[$input['vin']])) {
            $errors['vin'] ??= 'Já existe uma viatura com este VIN.';
        }
        if ($input['plate'] !== '' && isset($this->seenPlates[$plateKey])) {
            $errors['plate'] ??= 'Matrícula repetida no ficheiro.';
        }
        if ($input['vin'] !== '' && isset($this->seenVins[$input['vin']])) {
            $errors['vin'] ??= 'VIN repetido no ficheiro.';
        }
        $this->seenPlates[$plateKey] = true;
        $this->seenVins[(string) $input['vin']] = true;

        return $errors === [] ? [$validator->validated(), []] : [null, $errors];
    }

    public function store(array $rows, User $user): void
    {
        $this->import->handle($rows, $user);
    }

    private function loadLookups(): void
    {
        $this->branches ??= Branch::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => (int) $id])->all();
        $this->categories ??= VehicleCategory::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => (int) $id])->all();
        $this->models ??= VehicleModel::query()->where('is_active', true)
            ->whereHas('make', fn ($q) => $q->where('is_active', true))->with('make:id,name')->get(['id', 'make_id', 'name'])
            ->mapWithKeys(fn (VehicleModel $m) => [self::key($m->make->name).'|'.self::key($m->name) => $m->id])->all();

        if ($this->existingPlates === null) {
            $this->existingPlates = $this->existingVins = [];
            foreach (DB::table('vehicles')->select(['plate_country', 'plate_normalized', 'vin'])->cursor() as $v) {
                $this->existingPlates[$v->plate_country.'|'.$v->plate_normalized] = true;
                $this->existingVins[$v->vin] = true;
            }
        }
    }

    private static function key(string $value): string
    {
        return Str::lower(Str::ascii(trim($value)));
    }

    /**
     * Aceita o valor interno ou o rótulo em português (sem acentos/maiúsculas).
     *
     * @param  class-string<BackedEnum>  $enum
     */
    private static function enumValue(string $enum, string $value): string
    {
        foreach ($enum::cases() as $case) {
            if (self::key((string) $case->value) === self::key($value) || (method_exists($case, 'label') && self::key($case->label()) === self::key($value))) {
                return (string) $case->value;
            }
        }

        return $value;
    }
}
