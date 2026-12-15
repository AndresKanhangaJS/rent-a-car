<?php

namespace App\Modules\Customers\Http\Requests;

use App\Models\User;
use App\Modules\Customers\Application\CustomerRules;
use App\Modules\Customers\Domain\Models\Customer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Inertia\Inertia;

/** Criação e edição completa do cliente (RF-01, RF-02). */
class CustomerRequest extends FormRequest
{
    private ?int $duplicateId = null;

    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer
            ? $this->user()?->can('update', $customer) ?? false
            : $this->user()?->can('create', Customer::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->replace(CustomerRules::normalize($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $customer = $this->route('customer');

        return CustomerRules::rules($user, $this->all(), $customer instanceof Customer ? $customer : null, function (int $id) {
            $this->duplicateId = $id;
        });
    }

    public function messages(): array
    {
        return CustomerRules::messages();
    }

    public function attributes(): array
    {
        return CustomerRules::attributes();
    }

    /** RF-09 / §11: ligação para o cliente existente. */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->duplicateId !== null && ($existing = Customer::query()->find($this->duplicateId)) !== null) {
            Inertia::flash('duplicate', ['id' => $existing->id, 'name' => $existing->name]);
        }

        parent::failedValidation($validator);
    }
}
