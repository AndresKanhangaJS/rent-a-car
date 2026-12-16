<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** RF-05: nova devolução prevista (hora de Luanda). */
class ExtendRentalRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $contract = $this->route('contract');

        return $contract instanceof RentalContract && ($user?->can('extend', $contract) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['expected_return_at' => ['required', 'date_format:'.self::LOCAL]];
    }

    public function newReturn(): CarbonImmutable
    {
        return self::localToUtc($this->validated('expected_return_at')) ?? CarbonImmutable::now();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return self::sharedAttributes();
    }
}
