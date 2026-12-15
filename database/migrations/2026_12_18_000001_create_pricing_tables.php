<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Preços §7. Valores em BIGINT na unidade mínima da moeda (ADR 006); percentagens em pontos base.
 * `rate_plan_items.target_id` não tem FK (alvo polimórfico: categoria, modelo ou viatura) — validado na aplicação (RN-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->string('name', 60);
            $table->string('symbol', 10);
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        // P15: AOA é a moeda padrão (dado de referência, não demonstração).
        DB::table('currencies')->insert([
            'code' => 'AOA', 'name' => 'Kwanza', 'symbol' => 'Kz', 'decimals' => 2,
            'is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->unsignedSmallInteger('rate_bp');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes();

            $table->unique(['code', 'valid_from']);
        });

        Schema::create('branch_pricing_settings', function (Blueprint $table) {
            $table->foreignId('branch_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->datetimes();
        });

        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('recurs_yearly')->default(false);
            $table->unsignedSmallInteger('priority')->default(0);
            $table->string('mode', 20); // percent | own_prices
            $table->integer('adjustment_bp')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes();

            $table->unique(['branch_id', 'name']);
            $table->index(['branch_id', 'is_active', 'starts_on']);
        });

        Schema::create('rate_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->char('currency', 3);
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->boolean('prices_include_tax')->default(true);
            $table->string('tax_code', 20);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->unsignedInteger('min_hours')->nullable();
            $table->unsignedInteger('max_hours')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('notes', 1000)->nullable();
            $table->datetimes();

            $table->unique(['branch_id', 'code']);
            $table->index(['branch_id', 'is_active', 'valid_from']);
        });

        Schema::create('rate_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('target_type', 20); // category | model | vehicle
            $table->unsignedBigInteger('target_id');
            $table->foreignId('season_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('km_included_per_day')->nullable(); // null = ilimitada (RN-07)
            $table->unsignedBigInteger('extra_km_amount')->default(0);
            $table->unsignedBigInteger('deposit_amount')->default(0);
            $table->datetimes();

            // Gerada: NULL de season_id não participa em índices únicos no MySQL.
            $table->unsignedBigInteger('season_key')->storedAs('coalesce(`season_id`, 0)');
            $table->unique(['rate_plan_id', 'target_type', 'target_id', 'season_key'], 'rate_plan_items_target_unique');
            $table->index(['branch_id', 'target_type', 'target_id']);
        });

        Schema::create('rate_plan_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_plan_item_id')->constrained()->cascadeOnDelete();
            $table->string('unit', 10); // hour | day | week | month
            $table->unsignedInteger('from_hours');
            $table->unsignedInteger('to_hours')->nullable();
            $table->unsignedBigInteger('amount');

            $table->unique(['rate_plan_item_id', 'from_hours']);
        });

        Schema::create('extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 120);
            $table->string('charge_unit', 10); // rental | day | hour
            $table->char('currency', 3);
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('max_amount')->nullable();
            $table->unsignedSmallInteger('max_quantity')->default(1);
            $table->string('tax_code', 20)->nullable(); // null = taxa do tarifário
            $table->boolean('is_active')->default(true);
            $table->datetimes();

            $table->unique(['branch_id', 'code']);
        });

        Schema::create('corporate_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->string('mode', 20); // discount | rate_plan
            $table->unsignedSmallInteger('discount_bp')->nullable();
            $table->foreignId('rate_plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('deposit_amount')->nullable();
            $table->unsignedInteger('km_included_per_day')->nullable();
            $table->boolean('unlimited_km')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 1000)->nullable();
            $table->datetimes();

            $table->unique(['branch_id', 'code']);
            $table->index(['customer_id', 'is_active', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('corporate_agreements');
        Schema::dropIfExists('extras');
        Schema::dropIfExists('rate_plan_bands');
        Schema::dropIfExists('rate_plan_items');
        Schema::dropIfExists('rate_plans');
        Schema::dropIfExists('seasons');
        Schema::dropIfExists('branch_pricing_settings');
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('currencies');
    }
};
