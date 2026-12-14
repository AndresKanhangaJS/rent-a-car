<?php

namespace App\Modules\Identity\Http\Requests;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        if (! $user instanceof User) {
            return $this->user()?->can('create', User::class) ?? false;
        }

        if (! ($this->user()?->can('update', $user) ?? false)) {
            return false;
        }

        // RN-08 / CA-08: o próprio utilizador não pode alterar o seu papel nem as suas delegações (403).
        return ! $this->user()->is($user) || ! $this->changesOwnAccess($user);
    }

    private function changesOwnAccess(User $user): bool
    {
        $role = Role::tryFrom((string) $this->input('role'));

        if ($user->role() !== $role) {
            return true;
        }

        if ($role->isGlobal()) {
            return false;
        }

        $current = $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $requested = collect((array) $this->input('branches'))->map(fn ($id) => (int) $id)->sort()->values()->all();

        return $current !== $requested;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'branches' => array_values((array) $this->input('branches', [])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'string', 'max:255',
                app()->isProduction() ? 'email:rfc,dns' : 'email:rfc',
                Rule::unique('users', 'email')->ignore($user instanceof User ? $user->id : null),
            ],
            'role' => ['required', Rule::enum(Role::class)],
            'branches' => ['array'],
            'branches.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $role = Role::tryFrom((string) $this->input('role'));

                if ($role !== null && ! $role->isGlobal() && $this->input('branches') === []) {
                    $validator->errors()->add('branches', 'Seleccione pelo menos uma delegação para este papel.');
                }

            },
        ];
    }

    public function role(): Role
    {
        return Role::from($this->validated('role'));
    }

    /**
     * @return list<int>
     */
    public function branchIds(): array
    {
        return array_values(array_map('intval', $this->validated('branches', [])));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nome', 'email' => 'email', 'role' => 'papel', 'branches' => 'delegações'];
    }
}
