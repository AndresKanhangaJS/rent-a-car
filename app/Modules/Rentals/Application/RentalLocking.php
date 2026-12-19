<?php

namespace App\Modules\Rentals\Application;

use App\Modules\Reservations\Application\Actions\RentalCapacity;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Ordem de bloqueios dos contratos (ADR 003): (delegação, categoria) → contrato → reserva → viatura → numeração.
 *
 * As categorias a bloquear são lidas sem bloqueio antes da transacção. Depois de bloquear o contrato (e a reserva),
 * `$work` confirma que continuam as mesmas; se outra gravação as mudou entretanto devolve null e tenta-se de novo.
 */
class RentalLocking
{
    private const int ATTEMPTS = 3;

    public function __construct(private readonly RentalCapacity $capacity) {}

    /**
     * @template T
     *
     * @param  Closure(): list<int>  $categories
     * @param  Closure(list<int>): (T|null)  $work  null = categorias desactualizadas
     * @return T
     */
    public function run(int $branchId, Closure $categories, Closure $work, string $field): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            $categoryIds = $categories();

            $result = DB::transaction(function () use ($branchId, $categoryIds, $work) {
                $this->capacity->lock($branchId, $categoryIds);

                return $work($categoryIds);
            }, 3);

            if ($result !== null) {
                return $result;
            }
            if ($attempt >= self::ATTEMPTS) {
                RentalRules::fail($field, 'O contrato está a ser alterado por outro utilizador. Tente novamente.');
            }
        }
    }
}
