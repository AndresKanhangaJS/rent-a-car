<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec Clientes §7. Unicidade de documento/NIF por delegação (D3a). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_block_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->datetimes();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('active');
            $table->string('name', 150);
            $table->string('nif', 20)->nullable();
            $table->string('nif_normalized', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 25);
            $table->string('phone_normalized', 20);
            $table->string('address', 255);
            $table->string('city', 80)->nullable();
            $table->string('province', 40)->nullable();
            $table->char('country', 2)->default('AO');
            $table->boolean('marketing_consent')->default(false);
            $table->dateTime('marketing_consent_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->datetimes();

            $table->unique(['branch_id', 'nif_normalized']);
            $table->index(['branch_id', 'name']);
            $table->index(['branch_id', 'phone_normalized']);
            $table->index(['branch_id', 'status', 'type']);
            $table->index('nif_normalized'); // aviso de bloqueio noutra delegação (RN-13)
        });

        Schema::create('customer_individuals', function (Blueprint $table) {
            $table->foreignId('customer_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('birth_date');
            $table->char('nationality', 2);
            $table->string('id_document_type', 20);
            $table->string('id_document_number', 30);
            $table->string('id_document_number_normalized', 30);
            $table->char('id_document_country', 2);
            $table->date('id_document_expires_on')->nullable();

            $table->unique(['branch_id', 'id_document_type', 'id_document_country', 'id_document_number_normalized'], 'customer_individuals_document_unique');
            $table->index('id_document_number_normalized'); // RN-13
        });

        Schema::create('customer_companies', function (Blueprint $table) {
            $table->foreignId('customer_id')->primary()->constrained()->restrictOnDelete();
            $table->string('trade_name', 150)->nullable();
            $table->string('contact_name', 150);
            $table->string('contact_phone', 25)->nullable();
            $table->string('contact_email', 150)->nullable();
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('full_name', 150);
            $table->date('birth_date');
            $table->string('licence_number', 30);
            $table->char('licence_country', 2);
            $table->date('licence_issued_on');
            $table->date('licence_expires_on');
            $table->string('licence_categories', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->datetimes();

            $table->unique(['customer_id', 'licence_country', 'licence_number']);
        });

        Schema::create('customer_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('action', 10); // block | unblock
            $table->foreignId('reason_id')->constrained('customer_block_reasons')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('created_at');

            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_blocks');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('customer_companies');
        Schema::dropIfExists('customer_individuals');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('customer_block_reasons');
    }
};
