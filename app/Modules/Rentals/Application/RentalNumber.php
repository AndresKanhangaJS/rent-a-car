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

        DB::statement(
            'insert into rental_sequences (branch_id, year, last_number) values (?, ?, 0) on duplicate key update last_number = last_number',
            [$branchId, $year],
        );
        $last = (int) DB::table('rental_sequences')->where('branch_id', $branchId)->where('year', $year)->lockForUpdate()->value('last_number');
        DB::table('rental_sequences')->where('branch_id', $branchId)->where('year', $year)->update(['last_number' => $last + 1]);

        $code = (string) Branch::query()->whereKey($branchId)->value('code');

        return sprintf('%s-CT-%d-%06d', $code, $year, $last + 1);
    }
}
