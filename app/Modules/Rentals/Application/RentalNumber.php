<?php

namespace App\Modules\Rentals\Application;

use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\DB;

/** C14: `<código da delegação>-CT-<ano>-<sequência>` (CT distingue dos números de reserva). Chamar dentro de transacção, no fim. */
class RentalNumber
{
    public function next(int $branchId): string
    {
        $year = (int) now('Africa/Luanda')->format('Y');

        // Um só statement: reserva o número e bloqueia a linha até ao fim da transacção (sem buracos em rollback).
        DB::statement(
            'insert into rental_sequences (branch_id, year, last_number) values (?, ?, last_insert_id(1)) '
            .'on duplicate key update last_number = last_insert_id(last_number + 1)',
            [$branchId, $year],
        );
        $next = (int) DB::selectOne('select last_insert_id() as n')->n;

        $code = (string) Branch::query()->whereKey($branchId)->value('code');

        return sprintf('%s-CT-%d-%06d', $code, $year, $next);
    }
}
