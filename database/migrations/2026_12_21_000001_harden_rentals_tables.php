<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisões de segurança e de BD da Fase 5 e decisões C25 a C28 (spec Contratos v1.2).
 *
 * - Garantias na BD além dos bloqueios: uma reserva com no máximo um contrato aberto ou em curso; uma viatura em no
 *   máximo um contrato em curso (o walk-in «aberto» já grava a viatura, por isso só conta «active»).
 * - Índices para a listagem filtrada pelo RentalBranchScope e para o histórico do cliente.
 * - C25 motivo da hora de devolução; C27 valor de referência dos itens e avaliação dos itens em falta; C28 moeda de cada
 *   valor de combustível (preenchida com a moeda da configuração da delegação, AOA por defeito).
 */
return new class extends Migration
{
    private const array CHECKS = [
        'rental_contracts' => [
            'rental_contracts_dates_chk' => 'checked_out_at is null or expected_return_at > checked_out_at',
            'rental_contracts_return_branch_chk' => "status not in ('returned','closed') or actual_return_branch_id is not null",
        ],
        'rental_checklists' => [
            'rental_checklists_status_chk' => "status is null or (status in ('accepted','pending','assessed') and amount is not null)",
        ],
        'rental_checklist_items' => [
            'rental_checklist_items_reference_chk' => '(reference_amount is null) = (currency is null)',
        ],
    ];

    public function up(): void
    {
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->string('return_time_reason', 500)->nullable()->after('checked_in_by');
            // O novo índice cobre a FK de customer_id antes de se retirar o antigo.
            $table->index(['customer_id', 'created_at']);
            $table->index(['branch_id', 'created_at']);
            $table->index(['return_branch_id', 'created_at']);
            $table->index(['actual_return_branch_id', 'created_at']);
        });
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'checked_out_at']);
        });

        Schema::table('rental_checklist_items', function (Blueprint $table) {
            $table->unsignedBigInteger('reference_amount')->nullable()->after('is_active');
            $table->char('currency', 3)->nullable()->after('reference_amount');
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::table('rental_checklists', function (Blueprint $table) {
            $table->string('status', 10)->nullable()->after('amount');
            $table->foreignId('assessed_by')->nullable()->after('status')->constrained('users')->restrictOnDelete();
            $table->dateTime('assessed_at')->nullable()->after('assessed_by');
        });
        // Itens em falta já cobrados antes desta versão ficam aceites com o valor que tinham.
        DB::table('rental_checklists')->where('present', false)->whereNotNull('amount')->update(['status' => 'accepted']);

        Schema::table('branch_rental_fuel_rates', function (Blueprint $table) {
            $table->char('currency', 3)->nullable()->after('quarter_amount');
        });
        DB::table('branch_rental_fuel_rates')->update([
            'currency' => DB::raw("coalesce((select s.fuel_currency from branch_rental_settings s where s.branch_id = branch_rental_fuel_rates.branch_id), 'AOA')"),
        ]);
        Schema::table('branch_rental_fuel_rates', function (Blueprint $table) {
            $table->char('currency', 3)->nullable(false)->change();
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("create unique index rental_contracts_open_reservation_uq on rental_contracts ((case when status in ('open','active') then reservation_id end))");
            DB::statement("create unique index rental_contracts_active_vehicle_uq on rental_contracts ((case when status = 'active' then vehicle_id end))");
            foreach (self::CHECKS as $table => $checks) {
                foreach ($checks as $name => $expr) {
                    DB::statement("alter table {$table} add constraint {$name} check ({$expr})");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (self::CHECKS as $table => $checks) {
                foreach (array_keys($checks) as $name) {
                    DB::statement("alter table {$table} drop check {$name}");
                }
            }
            DB::statement('drop index rental_contracts_active_vehicle_uq on rental_contracts');
            DB::statement('drop index rental_contracts_open_reservation_uq on rental_contracts');
        }

        Schema::table('branch_rental_fuel_rates', function (Blueprint $table) {
            $table->dropForeign(['currency']);
            $table->dropColumn('currency');
        });
        Schema::table('rental_checklists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assessed_by');
            $table->dropColumn(['status', 'assessed_at']);
        });
        Schema::table('rental_checklist_items', function (Blueprint $table) {
            $table->dropForeign(['currency']);
            $table->dropColumn(['reference_amount', 'currency']);
        });
        // O MySQL pode ter reutilizado o índice composto para a FK; repõe-se o índice simples se faltar.
        $simple = ! Schema::hasIndex('rental_contracts', ['actual_return_branch_id']);
        Schema::table('rental_contracts', function (Blueprint $table) use ($simple) {
            $table->index(['customer_id', 'checked_out_at']);
            if ($simple) {
                $table->index('actual_return_branch_id', 'rental_contracts_actual_return_branch_id_foreign');
            }
        });
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'created_at']);
            $table->dropIndex(['branch_id', 'created_at']);
            $table->dropIndex(['return_branch_id', 'created_at']);
            $table->dropIndex(['actual_return_branch_id', 'created_at']);
            $table->dropColumn('return_time_reason');
        });
    }
};
