<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisão de BD da Fase 4: coerência entre o estado e os campos que o acompanham,
 * e índices para a listagem com acesso global e o filtro de estado por delegação.
 */
return new class extends Migration
{
    private const array CHECKS = [
        'reservations_penalty_currency_chk' => '(penalty_amount is null) = (penalty_currency is null)',
        'reservations_penalty_status_chk' => "penalty_amount is null or status in ('cancelled','no_show')",
        'reservations_cancelled_chk' => "status <> 'cancelled' or cancelled_at is not null",
        'reservations_no_show_chk' => "status <> 'no_show' or (no_show_at is not null and no_show_by is not null)",
        'reservations_confirmed_chk' => "status not in ('confirmed','no_show','converted') or confirmed_at is not null",
        'reservations_expired_chk' => "expired = 0 or status = 'cancelled'",
        'reservations_hold_chk' => "hold_expires_at is null or status in ('pending','cancelled')",
    ];

    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->index(['pickup_at']);
            $table->index(['branch_id', 'status', 'pickup_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (self::CHECKS as $name => $expr) {
                DB::statement("alter table reservations add constraint {$name} check ({$expr})");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (array_keys(self::CHECKS) as $name) {
                DB::statement("alter table reservations drop check {$name}");
            }
        }

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['pickup_at']);
            $table->dropIndex(['branch_id', 'status', 'pickup_at']);
        });
    }
};
