<?php

namespace App\Modules\Fleet\Application;

use App\Models\User;
use App\Modules\Fleet\Domain\Enums\FuelType;
use App\Modules\Fleet\Domain\Enums\Ownership;
use App\Modules\Fleet\Domain\Enums\Transmission;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Organization\Application\BranchAccess;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Regras de validação da viatura (spec Frota §10). Partilhadas pelo formulário e pela importação (RN-12).
 */
final class VehicleRules
{
    /**
     * Normalização prévia (maiúsculas, espaços).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        foreach (['plate', 'plate_country', 'vin'] as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $input[$key] = mb_strtoupper(trim($input[$key]));
            }
        }

        if (($input['plate_country'] ?? '') === '') {
            $input['plate_country'] = 'AO';
        }

        if (($input['ownership'] ?? '') !== Ownership::Leased->value) {
            $input['lessor'] = null;
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input  necessário para a unicidade da matrícula (país + matrícula normalizada)
     * @return array<string, mixed>
     */
    public static function rules(User $user, array $input, ?Vehicle $vehicle = null): array
    {
        $creating = $vehicle === null;
        $access = app(BranchAccess::class);

        return [
            'branch_id' => $creating
                ? ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
                    function (string $attribute, mixed $value, Closure $fail) use ($user, $access) {
                        if (! $access->canAccess($user, (int) $value)) {
                            $fail('Não tem acesso a esta delegação.');
                        }
                    }]
                : ['prohibited'],
            'category_id' => ['required', 'integer', self::activeOrCurrent('vehicle_categories', $vehicle?->category_id)],
            'model_id' => ['required', 'integer', self::activeOrCurrent('vehicle_models', $vehicle?->model_id)],
            'plate' => ['required', 'string', 'min:2', 'max:15', 'regex:/^[A-Z0-9][A-Z0-9 -]*$/',
                function (string $attribute, mixed $value, Closure $fail) use ($input, $vehicle) {
                    $exists = Vehicle::query()->withoutGlobalScopes()
                        ->where('plate_country', (string) ($input['plate_country'] ?? 'AO'))
                        ->where('plate_normalized', Vehicle::normalizePlate((string) $value))
                        ->when($vehicle, fn ($q) => $q->whereKeyNot($vehicle->id))
                        ->exists();

                    if ($exists) {
                        $fail('Já existe uma viatura com esta matrícula.');
                    }
                }],
            'plate_country' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'vin' => ['required', 'string', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/',
                Rule::unique('vehicles', 'vin')->ignore($vehicle?->id)],
            'year' => ['required', 'integer', 'between:1980,'.((int) date('Y') + 1)],
            'colour' => ['required', 'string', 'max:40'],
            'fuel_type' => ['required', Rule::enum(FuelType::class)],
            'transmission' => ['required', Rule::enum(Transmission::class)],
            'seats' => ['required', 'integer', 'between:1,60'],
            'odometer_km' => $creating ? ['required', 'integer', 'between:0,2000000'] : ['prohibited'],
            'ownership' => ['required', Rule::enum(Ownership::class)],
            'lessor' => ['nullable', 'required_if:ownership,'.Ownership::Leased->value, 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'plate.regex' => 'A matrícula só pode ter letras, números, espaços e hífens.',
            'plate_country.*' => 'Indique o país da matrícula com 2 letras (ex.: AO, NA, ZA).',
            'vin.regex' => 'O VIN deve ter 17 caracteres (letras e números, sem I, O ou Q).',
            'vin.unique' => 'Já existe uma viatura com este VIN.',
            'lessor.required_if' => 'Indique a entidade de leasing.',
            'branch_id.prohibited' => 'A delegação só muda por transferência.',
            'odometer_km.prohibited' => 'Use «Registar km» para actualizar a quilometragem.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'branch_id' => 'delegação', 'category_id' => 'categoria', 'model_id' => 'modelo', 'plate' => 'matrícula',
            'plate_country' => 'país da matrícula', 'vin' => 'VIN', 'year' => 'ano', 'colour' => 'cor',
            'fuel_type' => 'combustível', 'transmission' => 'caixa', 'seats' => 'lugares', 'odometer_km' => 'quilometragem',
            'ownership' => 'propriedade', 'lessor' => 'entidade de leasing', 'notes' => 'observações',
        ];
    }

    /** Registo activo, ou o valor actual da viatura (permite manter uma categoria/modelo entretanto desactivado). */
    private static function activeOrCurrent(string $table, ?int $current): Exists
    {
        return Rule::exists($table, 'id')->where(fn ($q) => $q->where('is_active', true)->when($current, fn ($q) => $q->orWhere('id', $current)));
    }

    /** Corrida entre validação e gravação: o índice único da BD decide; o utilizador recebe 422, não 500. */
    public static function fromUniqueViolation(UniqueConstraintViolationException $e): ValidationException
    {
        return str_contains($e->getMessage(), 'vehicles_vin_unique')
            ? ValidationException::withMessages(['vin' => 'Já existe uma viatura com este VIN.'])
            : ValidationException::withMessages(['plate' => 'Já existe uma viatura com esta matrícula.']);
    }
}
