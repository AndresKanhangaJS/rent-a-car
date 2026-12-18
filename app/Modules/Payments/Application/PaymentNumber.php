<?php

namespace App\Modules\Payments\Application;

use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\DB;

/** Y13: `<código da delegação>-PG-<ano>-<sequência>`, interna e não fiscal. Chamar dentro de transacção, no fim (ADR 003). */
class PaymentNumber
{
    public function next(int $branchId): string
    {
        $year = (int) now('Africa/Luanda')->format('Y');

        DB::statement(
            'insert into payment_sequences (branch_id, year, last_number) values (?, ?, last_insert_id(1)) '
            .'on duplicate key update last_number = last_insert_id(last_number + 1)',
            [$branchId, $year],
        );
        $next = (int) DB::selectOne('select last_insert_id() as n')->n;

        $code = (string) Branch::query()->whereKey($branchId)->value('code');

        return sprintf('%s-PG-%d-%06d', $code, $year, $next);
    }
}
