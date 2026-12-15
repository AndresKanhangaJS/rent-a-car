<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Reservas §7. Valores em BIGINT na unidade mínima da moeda (ADR 006); percentagens em pontos base.
 * A sobreposição é controlada na aplicação com bloqueio em `reservation_locks` (ADR 003).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_reservation_settings', function (Blueprint $table) {
            $table->foreignId('branch_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('buffer_minutes')->default(120);
            $table->unsignedSmallInteger('pending_hold_minutes')->default(1440);
            $table->unsignedInteger('min_advance_minutes')->default(0);
            $table->unsignedSmallInteger('max_advance_days')->default(365);
            $table->unsignedSmallInteger('no_show_after_minutes')->default(120);
            $table->unsignedSmallInteger('free_cancellation_hours')->default(24);
            $table->string('cancellation_fee_type', 10)->default('none');
            $table->unsignedSmallInteger('cancellation_fee_bp')->nullable();
            $table->unsignedBigInteger('cancellation_fee_amount')->nullable();
            $table->string('no_show_fee_type', 10)->default('none');
            $table->unsignedSmallInteger('no_show_fee_bp')->nullable();
            $table->unsignedBigInteger('no_show_fee_amount')->nullable();
            $table->char('fee_currency', 3)->default('AOA');
            $table->boolean('requires_prepayment_default')->default(false);
            $table->foreignId('one_way_extra_id')->nullable()->constrained('extras')->nullOnDelete();
            $table->datetimes();

            $table->foreign('fee_currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('reservation_discount_limits', function (Blueprint $table) {
            $table->string('role', 50)->primary();
            $table->unsignedSmallInteger('max_bp');
            $table->datetimes();
        });

        // R8: limites iniciais (editáveis pela sede).
        $now = now();
        DB::table('reservation_discount_limits')->insert(array_map(
            fn (array $row) => [...$row, 'created_at' => $now, 'updated_at' => $now],
            [
                ['role' => 'system-administrator', 'max_bp' => 10000],
                ['role' => 'management', 'max_bp' => 10000],
                ['role' => 'branch-manager', 'max_bp' => 1500],
                ['role' => 'counter-agent', 'max_bp' => 500],
                ['role' => 'reservations-agent', 'max_bp' => 500],
            ],
        ));

        Schema::create('reservation_locks', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('vehicle_categories')->restrictOnDelete();
            $table->primary(['branch_id', 'category_id']);
        });

        Schema::create('reservation_sequences', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['branch_id', 'year']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('number', 30)->unique();
            $table->string('status', 15);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('return_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('vehicle_categories')->restrictOnDelete();
            $table->foreignId('model_id')->nullable()->constrained('vehicle_models')->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->unsignedSmallInteger('buffer_minutes');
            $table->dateTime('blocks_until');
            $table->dateTime('hold_expires_at')->nullable();
            $table->json('extras');
            $table->unsignedSmallInteger('manual_discount_bp')->default(0);
            $table->string('discount_reason', 500)->nullable();
            $table->boolean('requires_prepayment')->default(false);
            $table->char('currency', 3);
            $table->bigInteger('subtotal');
            $table->bigInteger('tax_total');
            $table->bigInteger('total');
            $table->unsignedBigInteger('deposit_amount');
            $table->json('quote');
            $table->foreignId('rate_plan_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('quoted_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->boolean('expired')->default(false);
            $table->dateTime('no_show_at')->nullable();
            $table->foreignId('no_show_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('penalty_amount')->nullable();
            $table->char('penalty_currency', 3)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->datetimes();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('penalty_currency')->references('code')->on('currencies')->restrictOnDelete();

            $table->index(['branch_id', 'category_id', 'status', 'pickup_at', 'blocks_until'], 'reservations_availability_index');
            $table->index(['vehicle_id', 'status', 'pickup_at']);
            $table->index(['status', 'hold_expires_at']);
            $table->index(['customer_id', 'pickup_at']);
            $table->index(['branch_id', 'pickup_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            foreach ([
                'reservations_period_chk' => 'return_at > pickup_at and blocks_until >= return_at',
                'reservations_status_chk' => "status in ('pending','confirmed','cancelled','no_show','converted')",
                'reservations_discount_chk' => 'manual_discount_bp <= 10000',
                'reservations_pending_chk' => "status <> 'pending' or hold_expires_at is not null",
            ] as $name => $expr) {
                DB::statement("alter table reservations add constraint {$name} check ({$expr})");
            }
            foreach ([
                'reservation_settings_cancel_fee_chk' => "(cancellation_fee_type = 'none') or (cancellation_fee_type = 'percent' and cancellation_fee_bp between 1 and 10000) or (cancellation_fee_type = 'fixed' and cancellation_fee_amount > 0)",
                'reservation_settings_no_show_fee_chk' => "(no_show_fee_type = 'none') or (no_show_fee_type = 'percent' and no_show_fee_bp between 1 and 10000) or (no_show_fee_type = 'fixed' and no_show_fee_amount > 0)",
            ] as $name => $expr) {
                DB::statement("alter table branch_reservation_settings add constraint {$name} check ({$expr})");
            }
            DB::statement('alter table reservation_discount_limits add constraint reservation_discount_limits_chk check (max_bp <= 10000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('reservation_sequences');
        Schema::dropIfExists('reservation_locks');
        Schema::dropIfExists('reservation_discount_limits');
        Schema::dropIfExists('branch_reservation_settings');
    }
};
