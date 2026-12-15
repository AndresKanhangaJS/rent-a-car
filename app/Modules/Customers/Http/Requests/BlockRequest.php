<?php

namespace App\Modules\Customers\Http\Requests;

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RN-05: motivo da lista activa + observação opcional. */
class BlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && ($this->user()?->can('block', $customer) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason_id' => ['required', 'integer', Rule::exists('customer_block_reasons', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['reason_id' => 'motivo', 'notes' => 'observação'];
    }

    public function reason(): CustomerBlockReason
    {
        return CustomerBlockReason::query()->findOrFail($this->integer('reason_id'));
    }
}
