<?php

namespace App\Modules\Reservations\Application;

use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\DB;

/** RN-19: `<código da delegação>-<ano>-<sequência>`, sequência por delegação e ano. Chamar dentro de transacção. */
class ReservationNumber
{
    public function next(int $branchId): string
    {
        $year = (int) now('Africa/Luanda')->format('Y');

        DB::statement(
            'insert into reservation_sequences (branch_id, year, last_number) values (?, ?, 0) on duplicate key update last_number = last_number',
            [$branchId, $year],
        );
        $last = (int) DB::table('reservation_sequences')->where('branch_id', $branchId)->where('year', $year)->lockForUpdate()->value('last_number');
        DB::table('reservation_sequences')->where('branch_id', $branchId)->where('year', $year)->update(['last_number' => $last + 1]);

        $code = (string) Branch::query()->whereKey($branchId)->value('code');

        return sprintf('%s-%d-%06d', $code, $year, $last + 1);
    }
}
