<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120)->unique();
            $table->string('acriss_code', 4)->nullable();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes();

            $table->index(['is_active', 'name']);
        });

        Schema::create('vehicle_makes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('make_id')->constrained('vehicle_makes')->restrictOnDelete();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->datetimes();

            $table->unique(['make_id', 'name']);
        });

        Schema::create('vehicle_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 80)->unique();
            $table->string('kind', 20); // system | unavailable
            $table->string('colour', 20)->default('neutral');
            $table->boolean('requires_reason')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->datetimes();
        });

        // Estados de sistema (códigos fixos) + estados de indisponibilidade iniciais (D2).
        $now = now();
        $rows = [
            ['available', 'Disponível', 'system', 'success', false, 10],
            ['rented', 'Alugada', 'system', 'info', false, 20],
            ['in_transfer', 'Em transferência', 'system', 'info', false, 30],
            ['maintenance', 'Em manutenção', 'unavailable', 'warning', false, 40],
            ['preparation', 'Em preparação/limpeza', 'unavailable', 'warning', false, 50],
            ['immobilised', 'Imobilizada', 'unavailable', 'danger', true, 60],
            ['damaged', 'Sinistrada', 'unavailable', 'danger', true, 70],
            ['retired', 'Abatida', 'system', 'neutral', true, 90],
        ];

        DB::table('vehicle_statuses')->insert(array_map(fn (array $r) => [
            'code' => $r[0], 'name' => $r[1], 'kind' => $r[2], 'colour' => $r[3],
            'requires_reason' => $r[4], 'sort_order' => $r[5], 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_statuses');
        Schema::dropIfExists('vehicle_models');
        Schema::dropIfExists('vehicle_makes');
        Schema::dropIfExists('vehicle_categories');
    }
};
