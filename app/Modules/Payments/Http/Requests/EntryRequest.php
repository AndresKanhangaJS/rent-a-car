<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Enums\PaymentMethod;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Reservations\Application\Actions\ReservationForPayment;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Spec Pagamentos §10. A autorização (Policy) e as regras que dependem da conta ficam no controller e na Action. */
class EntryRequest extends FormRequest
{
    private const string LOCAL = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['method', 'reference', 'notes', 'received_at'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }

        // «12 500,00» → unidades mínimas na moeda do documento (ADR 006); inválido mantém-se para falhar a regra integer.
        $amount = $this->input('amount');
        if ($amount !== null && $amount !== '') {
            $decimals = app(BranchExtras::class)->decimals()[$this->currency()] ?? 2;
            $this->merge(['amount' => Amount::parse($amount, $decimals) ?? $amount]);
        }
    }

    private function currency(): string
    {
        $account = $this->route('account');
        if ($account instanceof PaymentAccount) {
            return $account->currency;
        }

        return (string) (app(ReservationForPayment::class)->handle((int) $this->route('reservation'))['currency'] ?? 'AOA');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in([EntryType::Payment->value, EntryType::Refund->value, EntryType::DepositOut->value, EntryType::DepositApplied->value])],
            'amount' => ['required', 'integer', 'min:1', 'max:'.Amount::MAX],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'received_at' => ['nullable', 'date_format:'.self::LOCAL],
            'branch_id' => ['nullable', 'integer'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $v) {
            $at = $this->receivedAt();
            if ($at !== null && ($at->isFuture() || $at->lessThan(now('Africa/Luanda')->startOfDay()))) {
                $v->errors()->add('received_at', 'A data tem de ser de hoje e não pode ser futura.');
            }
        }];
    }

    public function receivedAt(): ?CarbonImmutable
    {
        $raw = $this->input('received_at');
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        $at = CarbonImmutable::createFromFormat(self::LOCAL, $raw, 'Africa/Luanda');

        return $at === null ? null : $at->utc();
    }

    /**
     * @return array{type: string, amount: int, method: string|null, reference: string|null, notes: string|null, received_at: CarbonImmutable|null}
     */
    public function entry(): array
    {
        return [
            'type' => (string) ($this->validated('type') ?? EntryType::Payment->value), 'amount' => (int) $this->validated('amount'),
            'method' => $this->validated('method'), 'reference' => $this->validated('reference'), 'notes' => $this->validated('notes'),
            'received_at' => $this->receivedAt(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount' => 'valor', 'method' => 'forma de pagamento', 'reference' => 'referência', 'notes' => 'observação', 'received_at' => 'data'];
    }
}
