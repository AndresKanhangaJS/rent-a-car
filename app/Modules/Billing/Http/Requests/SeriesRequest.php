<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Models\Document;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-02: série do ano corrente ou do seguinte. */
class SeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageSeries', Document::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $year = (int) now('Africa/Luanda')->format('Y');

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'year' => ['required', 'integer', 'between:'.$year.','.($year + 1)],
        ];
    }
}
