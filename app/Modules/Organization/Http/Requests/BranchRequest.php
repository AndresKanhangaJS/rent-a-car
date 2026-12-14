<?php

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $branch = $this->route('branch');

        return $branch instanceof Branch
            ? $this->user()?->can('update', $branch) ?? false
            : $this->user()?->can('create', Branch::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => is_string($this->input('code')) ? strtoupper(trim($this->input('code'))) : $this->input('code'),
            'is_headquarters' => $this->boolean('is_headquarters'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = ! $this->route('branch') instanceof Branch;

        return [
            'code' => $creating
                ? ['required', 'string', 'regex:/^[A-Z0-9-]{2,10}$/', Rule::unique('branches', 'code')]
                : ['prohibited'],
            'name' => ['required', 'string', 'max:120'],
            'is_headquarters' => ['boolean'],
            'province' => ['required', Rule::enum(Province::class)],
            'municipality' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+244 ?9\d{2} ?\d{3} ?\d{3}$/'],
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'O código deve ter 2 a 10 caracteres: letras maiúsculas, números ou hífen.',
            'code.prohibited' => 'O código da delegação não pode ser alterado.',
            'phone.regex' => 'Use o formato +244 9XX XXX XXX.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'código', 'name' => 'nome', 'province' => 'província', 'municipality' => 'município',
            'address' => 'morada', 'phone' => 'telefone', 'email' => 'email',
        ];
    }
}
