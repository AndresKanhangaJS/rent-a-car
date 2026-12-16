<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-02: contrato sem reserva (walk-in). Cliente, condutores e viatura validam-se na Action (RN-01, RN-02, RN-04). */
class RentalRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user?->can('create', RentalContract::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'extras' => is_array($this->input('extras')) ? array_filter($this->input('extras'), fn ($q) => $q !== null && $q !== '' && $q !== 0 && $q !== '0') : [],
            'driver_id' => $this->input('driver_id') === '' ? null : $this->input('driver_id'),
            'notes' => $this->input('notes') === '' ? null : $this->input('notes'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
                function (string $attribute, mixed $value, Closure $fail) use ($user) {
                    if (! app(BranchAccess::class)->canAccess($user, (int) $value)) {
                        $fail('Não tem acesso a esta delegação.');
                    }
                }],
            'customer_id' => ['required', 'integer'],
            'driver_id' => ['nullable', 'integer'],
            'vehicle_id' => ['required', 'integer'],
            'return_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'expected_return_at' => ['required', 'date_format:'.self::LOCAL],
            'extras' => ['array', 'max:30'],
            'extras.*' => ['integer', 'min:0', 'max:99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $data['expected_return_at'] = self::localToUtc($data['expected_return_at']);
        $data['extras'] = array_map('intval', $data['extras'] ?? []);

        return $key === null ? $data : data_get($data, $key, $default);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...self::sharedAttributes(), 'customer_id' => 'cliente', 'return_branch_id' => 'delegação de devolução', 'branch_id' => 'delegação'];
    }
}
