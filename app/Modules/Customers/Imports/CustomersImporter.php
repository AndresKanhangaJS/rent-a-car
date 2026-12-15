<?php

namespace App\Modules\Customers\Imports;

use App\Models\User;
use App\Modules\Customers\Application\Actions\RegisterCustomer;
use App\Modules\Customers\Application\CustomerRules;
use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Enums\IdDocumentType;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Import\Importer;
use BackedEnum;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** RF-08 / RN-08: importação de clientes (particulares e empresas) com as regras do formulário. */
class CustomersImporter implements Importer
{
    private const array FIELD_TO_COLUMN = ['branch_id' => 'branch'];

    /** @var array<string, int>|null */
    private ?array $branches = null;

    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(private readonly RegisterCustomer $register) {}

    public function type(): string
    {
        return 'customers.customers';
    }

    public function label(): string
    {
        return 'Clientes';
    }

    public function authorize(User $user): bool
    {
        return $user->can('import', Customer::class);
    }

    public function columns(): array
    {
        return [
            'branch' => ['header' => 'Delegação (código)', 'example' => 'LDA-SEDE', 'required' => true],
            'type' => ['header' => 'Tipo', 'example' => 'Particular', 'required' => true],
            'name' => ['header' => 'Nome / Denominação', 'example' => 'Cliente Exemplo', 'required' => true],
            'nif' => ['header' => 'NIF', 'example' => '', 'required' => false],
            'email' => ['header' => 'Email', 'example' => 'cliente@example.com', 'required' => false],
            'phone' => ['header' => 'Telefone', 'example' => '+244 923 000 000', 'required' => true],
            'address' => ['header' => 'Morada', 'example' => 'Rua Exemplo, 1', 'required' => true],
            'city' => ['header' => 'Cidade', 'example' => 'Luanda', 'required' => false],
            'province' => ['header' => 'Província', 'example' => 'Luanda', 'required' => false],
            'country' => ['header' => 'País', 'example' => 'AO', 'required' => false],
            'birth_date' => ['header' => 'Data de nascimento', 'example' => '1990-05-20', 'required' => false],
            'nationality' => ['header' => 'Nacionalidade', 'example' => 'AO', 'required' => false],
            'id_document_type' => ['header' => 'Tipo de documento', 'example' => 'Bilhete de Identidade', 'required' => false],
            'id_document_number' => ['header' => 'Número do documento', 'example' => '000000000LA000', 'required' => false],
            'id_document_country' => ['header' => 'País emissor', 'example' => 'AO', 'required' => false],
            'id_document_expires_on' => ['header' => 'Validade do documento', 'example' => '2030-01-31', 'required' => false],
            'contact_name' => ['header' => 'Pessoa de contacto (empresa)', 'example' => '', 'required' => false],
            'trade_name' => ['header' => 'Nome comercial (empresa)', 'example' => '', 'required' => false],
            'marketing_consent' => ['header' => 'Consentimento marketing', 'example' => 'Não', 'required' => false],
        ];
    }

    public function validate(array $row, User $user): array
    {
        $this->branches ??= Branch::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => (int) $id])->all();

        $errors = [];
        $branchId = $this->branches[mb_strtoupper($row['branch'] ?? '')] ?? null;

        if (($row['branch'] ?? '') !== '' && $branchId === null) {
            $errors['branch'] = 'Delegação inexistente ou inactiva.';
        }

        $type = self::enumValue(CustomerType::class, $row['type'] ?? '');
        $input = CustomerRules::normalize([
            ...array_map(fn ($v) => (string) $v, $row),
            'branch_id' => $branchId ?? (($row['branch'] ?? '') === '' ? null : 0),
            'type' => $type,
            'id_document_type' => self::enumValue(IdDocumentType::class, $row['id_document_type'] ?? ''),
            'birth_date' => self::date($row['birth_date'] ?? ''),
            'id_document_expires_on' => self::date($row['id_document_expires_on'] ?? ''),
            'marketing_consent' => in_array(self::key($row['marketing_consent'] ?? ''), ['sim', 's', '1', 'yes', 'true'], true),
        ]);
        unset($input['branch']);

        $validator = Validator::make($input, CustomerRules::rules($user, $input), CustomerRules::messages(), CustomerRules::attributes());

        foreach ($validator->errors()->messages() as $field => $messages) {
            $errors[self::FIELD_TO_COLUMN[$field] ?? $field] ??= $messages[0];
        }

        // Duplicados dentro do ficheiro (D3a: por delegação).
        $keys = array_filter([
            'nif' => ($n = Customer::normalizeCode($input['nif'] ?? null)) !== null ? "{$branchId}|nif|{$n}" : null,
            'id_document_number' => $type === CustomerType::Individual->value && ($d = Customer::normalizeCode($input['id_document_number'] ?? null)) !== null
                ? "{$branchId}|doc|{$input['id_document_type']}|{$input['id_document_country']}|{$d}" : null,
        ]);
        foreach ($keys as $column => $key) {
            if (isset($this->seen[$key])) {
                $errors[$column] ??= 'Valor repetido no ficheiro.';
            }
            $this->seen[$key] = true;
        }

        return $errors === [] ? [$validator->validated(), []] : [null, $errors];
    }

    public function store(array $rows, User $user): void
    {
        foreach ($rows as $data) {
            $this->register->handle($data, $user);
        }
    }

    private static function key(string $value): string
    {
        return Str::lower(Str::ascii(trim($value)));
    }

    /** Aceita AAAA-MM-DD ou DD/MM/AAAA. */
    private static function date(string $value): string
    {
        return preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($value), $m) === 1
            ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])
            : trim($value);
    }

    /**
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
