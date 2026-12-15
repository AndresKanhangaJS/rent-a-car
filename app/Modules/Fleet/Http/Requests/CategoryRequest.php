<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CategoriesManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => is_string($this->input('code')) ? mb_strtoupper(trim($this->input('code'))) : $this->input('code'),
            'acriss_code' => is_string($this->input('acriss_code')) ? mb_strtoupper(trim($this->input('acriss_code'))) : $this->input('acriss_code'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::rulesFor($this->route('category'));
    }

    /**
     * Partilhadas com a importação de categorias (RN-12).
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(mixed $category): array
    {
        $editing = $category instanceof VehicleCategory;

        return [
            'code' => $editing ? ['prohibited'] : ['required', 'string', 'regex:/^[A-Z0-9-]{2,20}$/', Rule::unique('vehicle_categories', 'code')],
            'name' => ['required', 'string', 'max:120', Rule::unique('vehicle_categories', 'name')->ignore($editing ? $category->id : null)],
            'acriss_code' => ['nullable', 'string', 'regex:/^[A-Z*]{4}$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'O código deve ter 2 a 20 caracteres: letras, números ou hífen.',
            'code.prohibited' => 'O código da categoria não pode ser alterado.',
            'acriss_code.regex' => 'O código ACRISS tem 4 letras (ex.: ECMR).',
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'código', 'name' => 'nome', 'acriss_code' => 'código ACRISS', 'description' => 'descrição'];
    }
}
