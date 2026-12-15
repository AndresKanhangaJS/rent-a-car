<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\Currency;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** P15: moedas registáveis; a padrão (AOA) não se desactiva. Código imutável. */
class SaveCurrency
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?Currency $currency = null): Currency
    {
        if ($currency?->is_default && ! ($data['is_active'] ?? true)) {
            throw ValidationException::withMessages(['is_active' => 'A moeda padrão não pode ser desactivada.']);
        }

        try {
            $currency ??= new Currency(['code' => $data['code']]);
            unset($data['code']);
            $currency->fill($data);
            $changes = $currency->getDirty();
            $currency->save();

            activity('pricing')->event($currency->wasRecentlyCreated ? 'currency-created' : 'currency-updated')
                ->withProperties(['currency' => $currency->code, 'attributes' => $changes])
                ->log("Moeda {$currency->code}");

            return $currency;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Esta moeda já está registada.']);
        }
    }
}
