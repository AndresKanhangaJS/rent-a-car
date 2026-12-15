<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\Extra;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** RF-05: extras da delegação. Delegação e código imutáveis. */
class SaveExtra
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?Extra $extra = null): Extra
    {
        try {
            $extra ??= new Extra(['branch_id' => (int) $data['branch_id'], 'code' => $data['code']]);
            unset($data['branch_id'], $data['code']);
            $extra->fill($data)->save();

            return $extra;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Já existe um extra com este código nesta delegação.']);
        }
    }
}
