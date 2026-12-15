<?php

namespace App\Modules\Customers\Http\Requests;

use App\Modules\Customers\Application\CustomerRules;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;
use Illuminate\Foundation\Http\FormRequest;

class DriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && ($this->user()?->can('update', $customer) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->replace([
            ...CustomerRules::normalize($this->all()),
            'is_primary' => $this->boolean('is_primary'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->route('customer');
        $driver = $this->route('driver');

        return CustomerRules::driverRules($customer, $this->all(), $driver instanceof Driver ? $driver : null);
    }

    public function messages(): array
    {
        return CustomerRules::messages();
    }

    public function attributes(): array
    {
        return CustomerRules::attributes();
    }
}
