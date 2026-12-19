<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-07 / §10: devolução. A delegação de devolução tem de ser acessível a quem regista. */
class CheckInRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $contract = $this->route('contract');

        return $contract instanceof RentalContract && ($user?->can('checkIn', $contract) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $contract = $this->route('contract');
        $currency = $contract instanceof RentalContract ? (string) $contract->currency : 'AOA';
        $checklist = [];
        foreach ((array) $this->input('checklist', []) as $id => $mark) {
            $mark = (array) $mark;
            $checklist[$id] = [...$mark, 'amount' => self::money($mark['amount'] ?? null, $currency)];
        }
        $this->merge([
            'checklist' => $checklist,
            'returned_at' => $this->input('returned_at') === '' ? null : $this->input('returned_at'),
            'status_reason' => $this->input('status_reason') === '' ? null : $this->input('status_reason'),
            'return_time_reason' => $this->input('return_time_reason') === '' ? null : $this->input('return_time_reason'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'returned_at' => ['nullable', 'date_format:'.self::LOCAL],
            'actual_return_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
                function (string $attribute, mixed $value, Closure $fail) use ($user) {
                    if (! app(BranchAccess::class)->canAccess($user, (int) $value)) {
                        $fail('Não tem acesso a esta delegação.');
                    }
                }],
            'in_km' => ['required', 'integer', 'min:0', 'max:2000000'],
            'in_fuel' => ['required', 'integer', 'min:0', 'max:4'],
            'vehicle_status_id' => ['required', 'integer'],
            'status_reason' => ['nullable', 'string', 'max:500'],
            'return_time_reason' => ['nullable', 'string', 'max:500'],
            ...self::damageRules(),
            ...self::checklistRules(true),
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $data['returned_at'] = self::localToUtc($data['returned_at'] ?? null);

        return $key === null ? $data : data_get($data, $key, $default);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...self::sharedAttributes(), 'checklist.*.amount' => 'valor'];
    }
}
