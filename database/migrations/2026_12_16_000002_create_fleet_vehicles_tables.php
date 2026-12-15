<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('vehicle_categories')->restrictOnDelete();
            $table->foreignId('model_id')->constrained('vehicle_models')->restrictOnDelete();
            $table->foreignId('status_id')->constrained('vehicle_statuses')->restrictOnDelete();
            $table->string('plate', 15);
            $table->char('plate_country', 2)->default('AO');
            $table->string('plate_normalized', 15);
            $table->char('vin', 17)->unique();
            $table->unsignedSmallInteger('year');
            $table->string('colour', 40);
            $table->string('fuel_type', 20);
            $table->string('transmission', 20);
            $table->unsignedTinyInteger('seats');
            $table->unsignedInteger('odometer_km');
            $table->string('ownership', 20)->default('owned');
            $table->string('lessor', 120)->nullable();
            $table->date('retired_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->datetimes();

            $table->unique(['plate_country', 'plate_normalized']);
            $table->index(['branch_id', 'status_id']);
            $table->index(['category_id', 'status_id']);
            $table->index(['status_id']);
        });

        Schema::create('vehicle_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            // Delegação da viatura no momento do evento (ADR 004; relatórios por delegação após transferências).
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_status_id')->nullable()->constrained('vehicle_statuses')->restrictOnDelete();
            $table->foreignId('to_status_id')->constrained('vehicle_statuses')->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index(['vehicle_id', 'created_at']);
            $table->index(['branch_id', 'created_at']);
        });

        Schema::create('vehicle_odometer_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('km');
            $table->string('source', 20); // manual | transfer | import | rental
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index(['vehicle_id', 'created_at']);
            $table->index(['branch_id', 'created_at']);
        });

        Schema::create('vehicle_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('status', 20);
            $table->date('expected_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('requested_at');
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dispatched_at')->nullable();
            $table->unsignedInteger('dispatch_km')->nullable();
            $table->unsignedTinyInteger('dispatch_fuel')->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at')->nullable();
            $table->unsignedInteger('receive_km')->nullable();
            $table->unsignedTinyInteger('receive_fuel')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->datetimes();

            // RN-06 garantida pela BD: no máximo uma transferência activa por viatura (NULL não colide).
            $table->unsignedBigInteger('active_vehicle_id')->nullable()
                ->virtualAs("case when status in ('requested', 'in_transit') then vehicle_id end");
            $table->unique('active_vehicle_id');

            $table->index(['vehicle_id', 'status']);
            // Servem o TransferBranchScope (origem OU destino) ordenado por data (index merge).
            $table->index(['from_branch_id', 'requested_at']);
            $table->index(['to_branch_id', 'requested_at']);
            $table->index(['status', 'requested_at']);
        });

        DB::statement('alter table vehicle_transfers add constraint vehicle_transfers_branches_differ check (from_branch_id <> to_branch_id)');
        DB::statement("alter table vehicle_transfers add constraint vehicle_transfers_status_valid check (status in ('requested', 'in_transit', 'completed', 'cancelled'))");
        DB::statement('alter table vehicle_transfers add constraint vehicle_transfers_fuel_valid check (dispatch_fuel <= 4 and receive_fuel <= 4)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_transfers');
        Schema::dropIfExists('vehicle_odometer_readings');
        Schema::dropIfExists('vehicle_status_changes');
        Schema::dropIfExists('vehicles');
    }
};
