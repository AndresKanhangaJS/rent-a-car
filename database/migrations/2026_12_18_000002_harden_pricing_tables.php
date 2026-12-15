<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisão de segurança/BD do módulo Pricing: moeda e âmbito do desconto nos acordos (P19),
 * coerência de delegação ao nível da BD, CHECKs, índice da cotação e uma só moeda padrão.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> */
    private const array CHECKS = [
        'tax_rates' => [
            'tax_rates_validity_chk' => 'valid_to is null or valid_to >= valid_from',
            'tax_rates_rate_chk' => 'rate_bp <= 10000',
        ],
        'seasons' => [
            'seasons_dates_chk' => 'ends_on >= starts_on',
            'seasons_mode_chk' => "(mode = 'percent' and adjustment_bp is not null and adjustment_bp >= -10000) or (mode = 'own_prices' and adjustment_bp is null)",
        ],
        'rate_plans' => [
            'rate_plans_validity_chk' => 'valid_to is null or valid_to >= valid_from',
            'rate_plans_hours_chk' => 'min_hours is null or max_hours is null or min_hours <= max_hours',
        ],
        'rate_plan_items' => [
            'rate_plan_items_target_type_chk' => "target_type in ('category', 'model', 'vehicle')",
        ],
        'rate_plan_bands' => [
            'rate_plan_bands_unit_chk' => "unit in ('hour', 'day', 'week', 'month')",
            'rate_plan_bands_range_chk' => 'to_hours is null or to_hours > from_hours',
        ],
        'extras' => [
            'extras_charge_unit_chk' => "charge_unit in ('rental', 'day', 'hour')",
            'extras_quantity_chk' => 'max_quantity >= 1',
        ],
        'corporate_agreements' => [
            'corporate_agreements_validity_chk' => 'valid_to is null or valid_to >= valid_from',
            'corporate_agreements_mode_chk' => "(mode = 'discount' and discount_bp is not null and discount_bp <= 10000 and rate_plan_id is null) or (mode = 'rate_plan' and rate_plan_id is not null and discount_bp is null)",
        ],
    ];

    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table) {
            // NULL não conta para o único: só uma linha pode ter 1.
            $table->unsignedTinyInteger('default_key')->nullable()->storedAs('if(`is_default`, 1, null)');
            $table->unique('default_key');
        });

        Schema::table('rate_plans', fn (Blueprint $table) => $table->unique(['id', 'branch_id']));
        Schema::table('seasons', fn (Blueprint $table) => $table->unique(['id', 'branch_id']));

        Schema::table('rate_plan_items', function (Blueprint $table) {
            $table->foreign(['rate_plan_id', 'branch_id'], 'rate_plan_items_plan_branch_fk')
                ->references(['id', 'branch_id'])->on('rate_plans')->restrictOnDelete();
            $table->foreign(['season_id', 'branch_id'], 'rate_plan_items_season_branch_fk')
                ->references(['id', 'branch_id'])->on('seasons')->restrictOnDelete();
            // Resolve a cotação e o guard RN-05 só com o índice.
            $table->index(['branch_id', 'target_type', 'target_id', 'season_key'], 'rate_plan_items_lookup_index');
            $table->dropIndex('rate_plan_items_branch_id_target_type_target_id_index');
        });

        Schema::table('corporate_agreements', function (Blueprint $table) {
            $table->char('currency', 3)->default('AOA')->after('mode');
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->boolean('discount_includes_extras')->default(false)->after('discount_bp');
            $table->foreign(['rate_plan_id', 'branch_id'], 'corporate_agreements_plan_branch_fk')
                ->references(['id', 'branch_id'])->on('rate_plans')->restrictOnDelete();
        });

        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $expression) {
                DB::statement("alter table `{$table}` add constraint `{$name}` check ({$expression})");
            }
        }
    }

    public function down(): void
    {
        foreach (self::CHECKS as $table => $checks) {
            foreach (array_keys($checks) as $name) {
                DB::statement("alter table `{$table}` drop check `{$name}`");
            }
        }

        Schema::table('corporate_agreements', function (Blueprint $table) {
            $table->dropForeign('corporate_agreements_plan_branch_fk');
            $table->dropForeign(['currency']);
            $table->dropColumn(['currency', 'discount_includes_extras']);
        });

        Schema::table('rate_plan_items', function (Blueprint $table) {
            $table->index(['branch_id', 'target_type', 'target_id']);
            $table->dropIndex('rate_plan_items_lookup_index');
            $table->dropForeign('rate_plan_items_plan_branch_fk');
            $table->dropForeign('rate_plan_items_season_branch_fk');
        });

        Schema::table('seasons', fn (Blueprint $table) => $table->dropUnique(['id', 'branch_id']));
        Schema::table('rate_plans', fn (Blueprint $table) => $table->dropUnique(['id', 'branch_id']));

        Schema::table('currencies', function (Blueprint $table) {
            $table->dropUnique(['default_key']);
            $table->dropColumn('default_key');
        });
    }
};
