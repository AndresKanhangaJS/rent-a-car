<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Spec Contratos §7. Dinheiro em unidades mínimas + moeda (ADR 006); datas em UTC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            // C27: valor de referência de um item em falta (opcional), com a sua moeda.
            $table->unsignedBigInteger('reference_amount')->nullable();
            $table->char('currency', 3)->nullable();
            $table->datetimes();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('rental_settings', function (Blueprint $table) {
            $table->id();
            $table->text('terms_text')->nullable();
            $table->datetimes();
        });

        Schema::create('branch_rental_settings', function (Blueprint $table) {
            $table->foreignId('branch_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('default_return_status_id')->nullable()->constrained('vehicle_statuses')->restrictOnDelete();
            $table->char('fuel_currency', 3)->default('AOA');
            $table->datetimes();

            $table->foreign('fuel_currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        // C1: valor por ¼ de depósito em falta, por delegação e categoria.
        Schema::create('branch_rental_fuel_rates', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('vehicle_categories')->restrictOnDelete();
            $table->unsignedBigInteger('quarter_amount');
            $table->char('currency', 3); // C28: a moeda fica com o valor
            $table->datetimes();

            $table->primary(['branch_id', 'category_id']);
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('rental_sequences', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);

            $table->primary(['branch_id', 'year']);
        });

        Schema::create('rental_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->string('status', 12);
            // Um contrato cancelado não impede outro da mesma reserva; no máximo um aberto ou em curso (índice funcional abaixo).
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('return_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('reserved_category_id')->constrained('vehicle_categories')->restrictOnDelete();
            // Categoria e modelo da viatura em uso (da reserva enquanto o contrato está aberto).
            $table->foreignId('category_id')->constrained('vehicle_categories')->restrictOnDelete();
            $table->foreignId('model_id')->nullable()->constrained('vehicle_models')->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('upgrade_reason', 500)->nullable();
            $table->json('extras');
            $table->unsignedSmallInteger('manual_discount_bp')->default(0); // copiado da reserva (recalcula-se no prolongamento)
            $table->dateTime('expected_return_at');
            $table->dateTime('original_return_at');
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->dateTime('checked_out_at')->nullable();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('out_km')->nullable();
            $table->unsignedTinyInteger('out_fuel')->nullable();
            $table->unsignedInteger('previous_legs_km')->default(0); // km de viaturas anteriores (troca, C6)
            $table->dateTime('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('return_time_reason', 500)->nullable(); // C25: hora de devolução recuada além da tolerância
            $table->foreignId('actual_return_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->unsignedInteger('in_km')->nullable();
            $table->unsignedTinyInteger('in_fuel')->nullable();
            $table->char('currency', 3)->nullable();
            $table->json('quote')->nullable();
            $table->unsignedBigInteger('deposit_amount')->default(0);
            $table->string('deposit_method', 20)->nullable();
            $table->string('deposit_reference', 100)->nullable();
            $table->json('settlement')->nullable();
            $table->bigInteger('subtotal')->nullable();
            $table->bigInteger('tax_total')->nullable();
            $table->bigInteger('total')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->datetimes();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();

            $table->index(['branch_id', 'category_id', 'status']);
            $table->index(['branch_id', 'status', 'expected_return_at']);
            $table->index(['return_branch_id', 'status']);
            $table->index(['vehicle_id', 'status']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['status', 'expected_return_at']);
            // Listagem (mais recentes primeiro) filtrada pelo RentalBranchScope: levantamento OU devolução prevista OU real.
            $table->index(['created_at']);
            $table->index(['branch_id', 'created_at']);
            $table->index(['return_branch_id', 'created_at']);
            $table->index(['actual_return_branch_id', 'created_at']);
        });

        Schema::create('rental_additional_drivers', function (Blueprint $table) {
            $table->foreignId('contract_id')->constrained('rental_contracts')->restrictOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();

            $table->primary(['contract_id', 'driver_id']);
        });

        Schema::create('rental_damages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('rental_contracts')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->string('stage', 3); // out | in
            $table->string('zone', 20);
            $table->string('type', 20);
            $table->string('severity', 10);
            $table->string('description', 500)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('status', 10); // recorded | pending | assessed
            $table->foreignId('assessed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('assessed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->datetimes();

            $table->index(['contract_id', 'stage']);
            $table->index(['vehicle_id', 'created_at']);
        });

        Schema::create('rental_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('rental_contracts')->restrictOnDelete();
            $table->dateTime('previous_return_at');
            $table->dateTime('new_return_at');
            $table->bigInteger('previous_total');
            $table->bigInteger('new_total');
            $table->boolean('kept_previous_price')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at');

            $table->index('contract_id');
        });

        Schema::create('rental_vehicle_swaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('rental_contracts')->restrictOnDelete();
            $table->foreignId('from_vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('to_vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->unsignedInteger('from_km');
            $table->unsignedTinyInteger('from_fuel');
            $table->unsignedInteger('to_km');
            $table->unsignedTinyInteger('to_fuel');
            $table->foreignId('from_status_id')->constrained('vehicle_statuses')->restrictOnDelete();
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at');

            $table->index('contract_id');
        });

        Schema::create('rental_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('rental_contracts')->restrictOnDelete();
            $table->string('kind', 20);
            $table->bigInteger('amount');
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at');

            $table->index('contract_id');
        });

        Schema::create('rental_checklists', function (Blueprint $table) {
            $table->foreignId('contract_id')->constrained('rental_contracts')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('rental_checklist_items')->restrictOnDelete();
            $table->string('stage', 3);
            $table->boolean('present');
            $table->string('note', 200)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('status', 10)->nullable(); // C27: accepted | pending | assessed (só itens em falta cobrados)
            $table->foreignId('assessed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('assessed_at')->nullable();

            $table->primary(['contract_id', 'item_id', 'stage']);
        });

        foreach (['Pneu sobresselente', 'Macaco e chave de rodas', 'Triângulo', 'Colete reflector', 'Documentos da viatura', 'Viatura limpa'] as $i => $name) {
            DB::table('rental_checklist_items')->insert(['name' => $name, 'sort_order' => $i + 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (DB::getDriverName() === 'mysql') {
            foreach ([
                'rental_contracts_status_chk' => "status in ('open','active','returned','closed','cancelled')",
                'rental_contracts_fuel_chk' => '(out_fuel is null or out_fuel <= 4) and (in_fuel is null or in_fuel <= 4)',
                'rental_contracts_km_chk' => 'in_km is null or in_km >= out_km',
                'rental_contracts_active_chk' => "status in ('open','cancelled') or (vehicle_id is not null and checked_out_at is not null and out_km is not null and out_fuel is not null and quote is not null and currency is not null)",
                'rental_contracts_returned_chk' => "status not in ('returned','closed') or (checked_in_at is not null and in_km is not null and in_fuel is not null and total is not null and actual_return_branch_id is not null)",
                'rental_contracts_dates_chk' => 'checked_out_at is null or expected_return_at > checked_out_at',
                'rental_contracts_closed_chk' => "status <> 'closed' or closed_at is not null",
                'rental_contracts_cancelled_chk' => "status <> 'cancelled' or (cancelled_at is not null and checked_out_at is null)",
                'rental_contracts_deposit_chk' => "deposit_method is null or deposit_method in ('cash','card','transfer','cheque')",
            ] as $name => $expr) {
                DB::statement("alter table rental_contracts add constraint {$name} check ({$expr})");
            }
            foreach ([
                'rental_damages_stage_chk' => "stage in ('out','in')",
                'rental_damages_status_chk' => "status in ('recorded','pending','assessed') and (status <> 'assessed' or amount is not null)",
                'rental_damages_severity_chk' => "severity in ('minor','medium','severe')",
            ] as $name => $expr) {
                DB::statement("alter table rental_damages add constraint {$name} check ({$expr})");
            }
            // Garantias na BD, além dos bloqueios: uma reserva com no máximo um contrato aberto ou em curso e uma viatura
            // em no máximo um contrato em curso (o walk-in «aberto» já grava a viatura, por isso só conta «active»).
            DB::statement("create unique index rental_contracts_open_reservation_uq on rental_contracts ((case when status in ('open','active') then reservation_id end))");
            DB::statement("create unique index rental_contracts_active_vehicle_uq on rental_contracts ((case when status = 'active' then vehicle_id end))");
            DB::statement("alter table rental_checklists add constraint rental_checklists_stage_chk check (stage in ('out','in'))");
            DB::statement("alter table rental_checklists add constraint rental_checklists_status_chk check (status is null or (status in ('accepted','pending','assessed') and amount is not null))");
            DB::statement('alter table rental_checklist_items add constraint rental_checklist_items_reference_chk check ((reference_amount is null) = (currency is null))');
            DB::statement('alter table rental_vehicle_swaps add constraint rental_swaps_fuel_chk check (from_fuel <= 4 and to_fuel <= 4 and from_vehicle_id <> to_vehicle_id)');
            DB::statement("alter table rental_adjustments add constraint rental_adjustments_kind_chk check (kind in ('fuel_waiver','early_return','commercial','other'))");
        }
    }

    public function down(): void
    {
        foreach ([
            'rental_checklists', 'rental_adjustments', 'rental_vehicle_swaps', 'rental_extensions', 'rental_damages',
            'rental_additional_drivers', 'rental_contracts', 'rental_sequences', 'branch_rental_fuel_rates',
            'branch_rental_settings', 'rental_settings', 'rental_checklist_items',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
