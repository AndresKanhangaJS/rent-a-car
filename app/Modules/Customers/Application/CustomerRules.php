<?php

namespace App\Modules\Customers\Application;

use App\Models\User;
use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Enums\IdDocumentType;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerIndividual;
use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Organization\Application\BranchAccess;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Regras de validação do cliente (spec Clientes §10). Partilhadas pelo formulário e pela importação (RN-08).
 */
final class CustomerRules
{
    public const string ISO_COUNTRY = '/^[A-Z]{2}$/';

    /** Campos fiscais (editáveis pelo Financeiro — §9). */
    public const array FISCAL = ['name', 'nif', 'address', 'city', 'province', 'country'];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_string($value)) {
                $input[$key] = trim($value);
            }
        }

        foreach (['nif', 'country', 'nationality', 'id_document_country', 'id_document_number', 'licence_country', 'licence_number'] as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $input[$key] = mb_strtoupper($input[$key]);
            }
        }

        foreach (['nif', 'email', 'city', 'province', 'notes', 'trade_name', 'contact_phone', 'contact_email', 'id_document_expires_on', 'licence_number', 'licence_categories'] as $key) {
            if (($input[$key] ?? null) === '') {
                $input[$key] = null;
            }
        }

        if (($input['country'] ?? '') === '') {
            $input['country'] = 'AO';
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input  normalizado
     * @param  (Closure(int): void)|null  $onDuplicate  recebe o id do cliente existente (RF-09)
     * @return array<string, mixed>
     */
    public static function rules(User $user, array $input, ?Customer $customer = null, ?Closure $onDuplicate = null): array
    {
        $creating = $customer === null;
        $type = $creating ? CustomerType::tryFrom((string) ($input['type'] ?? '')) : $customer->type;
        $branchId = $creating ? (int) ($input['branch_id'] ?? 0) : $customer->branch_id;
        $isCompany = $type === CustomerType::Company;
        $access = app(BranchAccess::class);

        $rules = [
            'branch_id' => $creating
                ? ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
                    function (string $attribute, mixed $value, Closure $fail) use ($user, $access) {
                        if (! $access->canAccess($user, (int) $value)) {
                            $fail('Não tem acesso a esta delegação.');
                        }
                    }]
                : ['prohibited'],
            'type' => $creating ? ['required', Rule::enum(CustomerType::class)] : ['prohibited'],
            ...self::fiscalRules($branchId, $isCompany, $customer, $onDuplicate),
            'email' => [$isCompany ? 'required' : 'nullable', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^\+?[0-9 ()-]+$/', self::digitsBetween(6, 20)],
            'marketing_consent' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if ($isCompany) {
            return [...$rules,
                'trade_name' => ['nullable', 'string', 'max:150'],
                'contact_name' => ['required', 'string', 'max:150'],
                'contact_phone' => ['nullable', 'string', 'max:25', 'regex:/^\+?[0-9 ()-]+$/'],
                'contact_email' => ['nullable', 'email', 'max:150'],
            ];
        }

        $rules = [...$rules,
            'birth_date' => ['required', 'date', 'before:today'],
            'nationality' => ['required', 'string', 'regex:'.self::ISO_COUNTRY],
            'id_document_type' => ['required', Rule::enum(IdDocumentType::class)],
            'id_document_number' => ['required', 'string', 'min:4', 'max:30', 'regex:/^[A-Z0-9 .\/-]+$/',
                function (string $attribute, mixed $value, Closure $fail) use ($input, $branchId, $customer, $onDuplicate) {
                    $existing = CustomerIndividual::query()
                        ->where('branch_id', $branchId)
                        ->where('id_document_type', (string) ($input['id_document_type'] ?? ''))
                        ->where('id_document_country', (string) ($input['id_document_country'] ?? ''))
                        ->where('id_document_number_normalized', Customer::normalizeCode((string) $value))
                        ->when($customer, fn ($q) => $q->where('customer_id', '!=', $customer->id))
                        ->value('customer_id');

                    if ($existing !== null) {
                        $onDuplicate?->__invoke((int) $existing);
                        $fail('Já existe um cliente com este documento.');
                    }
                }],
            'id_document_country' => ['required', 'string', 'regex:'.self::ISO_COUNTRY],
            'id_document_expires_on' => ['nullable', 'date'],
        ];

        // Na criação de um particular, a carta (opcional) torna-o condutor principal (RN-03).
        if ($creating) {
            $rules = [...$rules,
                'licence_number' => ['nullable', 'string', 'min:4', 'max:30'],
                'licence_country' => ['required_with:licence_number', 'nullable', 'string', 'regex:'.self::ISO_COUNTRY],
                'licence_issued_on' => ['required_with:licence_number', 'nullable', 'date', 'before_or_equal:today'],
                'licence_expires_on' => ['required_with:licence_number', 'nullable', 'date', 'after:licence_issued_on'],
                'licence_categories' => ['nullable', 'string', 'max:50'],
            ];

            if (($input['licence_number'] ?? null) !== null) {
                $rules['birth_date'][] = 'before_or_equal:'.self::adultBirthLimit();
            }
        }

        return $rules;
    }

    /**
     * @param  (Closure(int): void)|null  $onDuplicate
     * @return array<string, mixed>
     */
    public static function fiscalRules(int $branchId, bool $isCompany, ?Customer $customer, ?Closure $onDuplicate = null): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'nif' => [$isCompany ? 'required' : 'nullable', 'string', 'max:25', 'regex:/^[A-Z0-9 .\/-]+$/',
                function (string $attribute, mixed $value, Closure $fail) use ($branchId, $customer, $onDuplicate) {
                    $normalized = (string) Customer::normalizeCode((string) $value);

                    if (strlen($normalized) < 6 || strlen($normalized) > 20) {
                        $fail('O NIF deve ter entre 6 e 20 letras ou dígitos.');

                        return;
                    }

                    $existing = Customer::query()->withoutGlobalScopes()
                        ->where('branch_id', $branchId)->where('nif_normalized', $normalized)
                        ->when($customer, fn ($q) => $q->whereKeyNot($customer->id))
                        ->value('id');

                    if ($existing !== null) {
                        $onDuplicate?->__invoke((int) $existing);
                        $fail('Já existe um cliente com este NIF.');
                    }
                }],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'string', 'max:40'],
            'country' => ['required', 'string', 'regex:'.self::ISO_COUNTRY],
        ];
    }

    /**
     * Regras do condutor (RF-04, RN-10).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function driverRules(Customer $customer, array $input, ?Driver $driver = null): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'birth_date' => ['required', 'date', 'before_or_equal:'.self::adultBirthLimit()],
            'licence_number' => ['required', 'string', 'min:4', 'max:30',
                function (string $attribute, mixed $value, Closure $fail) use ($customer, $input, $driver) {
                    $exists = Driver::query()->where('customer_id', $customer->id)
                        ->where('licence_country', (string) ($input['licence_country'] ?? ''))
                        ->where('licence_number', (string) $value)
                        ->when($driver, fn ($q) => $q->whereKeyNot($driver->id))
                        ->exists();

                    if ($exists) {
                        $fail('Este cliente já tem um condutor com esta carta.');
                    }
                }],
            'licence_country' => ['required', 'string', 'regex:'.self::ISO_COUNTRY],
            'licence_issued_on' => ['required', 'date', 'before_or_equal:today'],
            'licence_expires_on' => ['required', 'date', 'after:licence_issued_on'],
            'licence_categories' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /** Data de nascimento mais recente admitida para um condutor (18 anos — D5). */
    public static function adultBirthLimit(): string
    {
        return now('Africa/Luanda')->subYears(Driver::MINIMUM_AGE)->toDateString();
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'birth_date.before_or_equal' => 'O condutor tem de ter pelo menos 18 anos.',
            'birth_date.before' => 'A data de nascimento tem de ser anterior a hoje.',
            '*.regex' => 'O campo :attribute tem um formato inválido.',
            'country.regex' => 'Indique o país com o código de 2 letras (ex.: AO, PT, ZA).',
            'nationality.regex' => 'Indique a nacionalidade com o código de 2 letras (ex.: AO, PT).',
            'id_document_country.regex' => 'Indique o país emissor com o código de 2 letras.',
            'licence_country.regex' => 'Indique o país da carta com o código de 2 letras.',
            'licence_expires_on.after' => 'A validade da carta tem de ser posterior à data de emissão.',
            'branch_id.prohibited' => 'A delegação do cliente não pode ser alterada.',
            'type.prohibited' => 'O tipo de cliente não pode ser alterado.',
            'nif.required' => 'O NIF é obrigatório para empresas.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'branch_id' => 'delegação', 'type' => 'tipo', 'name' => 'nome', 'nif' => 'NIF', 'email' => 'email',
            'phone' => 'telefone', 'address' => 'morada', 'city' => 'cidade', 'province' => 'província', 'country' => 'país',
            'birth_date' => 'data de nascimento', 'nationality' => 'nacionalidade', 'id_document_type' => 'tipo de documento',
            'id_document_number' => 'número do documento', 'id_document_country' => 'país emissor',
            'id_document_expires_on' => 'validade do documento', 'trade_name' => 'nome comercial',
            'contact_name' => 'pessoa de contacto', 'contact_phone' => 'telefone do contacto', 'contact_email' => 'email do contacto',
            'full_name' => 'nome completo', 'licence_number' => 'número da carta', 'licence_country' => 'país da carta',
            'licence_issued_on' => 'data de emissão da carta', 'licence_expires_on' => 'validade da carta',
            'licence_categories' => 'categorias', 'notes' => 'observações',
        ];
    }

    /** Corrida entre validação e gravação: o índice único decide; 422 em vez de 500. */
    public static function fromUniqueViolation(UniqueConstraintViolationException $e): ValidationException
    {
        return str_contains($e->getMessage(), 'customer_individuals_document_unique')
            ? ValidationException::withMessages(['id_document_number' => 'Já existe um cliente com este documento.'])
            : ValidationException::withMessages(['nif' => 'Já existe um cliente com este NIF.']);
    }

    private static function digitsBetween(int $min, int $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($min, $max) {
            $digits = strlen(Customer::normalizePhone((string) $value));

            if ($digits < $min || $digits > $max) {
                $fail("O telefone deve ter entre {$min} e {$max} dígitos.");
            }
        };
    }
}
