<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Facturação §7 (incremento A). Documentos emitidos e linhas são imutáveis (RN-01): só mudam os campos de anulação,
 * de impressão e de estado AGT, pelo modelo. A numeração bloqueia a linha da série, último recurso da ordem do ADR 003.
 * `source_id` e `payment_entry_id` não têm chave estrangeira: apontam para tabelas de outros módulos de tipos diferentes
 * e uma FK poria bloqueios partilhados fora da ordem do ADR 003.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_issuer', function (Blueprint $table) {
            $table->id();
            $table->string('nif', 20);
            $table->string('name', 200);
            $table->string('address', 255);
            $table->string('city', 100);
            $table->string('province', 40)->nullable();
            $table->char('country', 2)->default('AO');
            $table->string('vat_regime', 40);
            $table->string('software_name', 100);
            $table->string('software_version', 20);
            $table->string('certificate_number', 40)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('billing_tax_exemptions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10);
            $table->string('tax_code', 20);
            $table->string('description', 255);
            $table->string('legal_basis', 255);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tax_code', 'valid_from']);
        });

        Schema::create('billing_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->char('document_type', 2);
            $table->string('code', 20);
            $table->unsignedSmallInteger('year');
            $table->string('environment', 20);
            $table->string('status', 20);
            $table->unsignedInteger('last_number')->default(0);
            $table->text('last_hash')->nullable();
            $table->dateTime('last_issued_at', 6)->nullable();
            $table->string('agt_reference', 60)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['document_type', 'code', 'year', 'environment']);
            $table->index(['branch_id', 'document_type', 'year', 'environment', 'status'], 'billing_series_lookup');
        });

        Schema::create('billing_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('series_id')->constrained('billing_series')->restrictOnDelete();
            $table->char('document_type', 2);
            $table->unsignedInteger('number');
            $table->string('document_no', 60)->unique();
            $table->string('environment', 20);
            $table->date('document_date');
            $table->dateTime('issued_at', 6);
            $table->string('status', 20);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('customer_type', 20);
            $table->string('customer_nif', 20)->nullable();
            $table->string('customer_name', 200);
            $table->string('customer_address', 500)->nullable();
            $table->json('issuer');
            $table->char('currency', 3);
            $table->bigInteger('net_total');
            $table->bigInteger('tax_total');
            $table->bigInteger('gross_total');
            $table->text('hash');
            $table->text('previous_hash')->nullable();
            $table->string('hash_control', 10);
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->string('source_reference', 60)->nullable();
            $table->foreignId('related_document_id')->nullable()->constrained('billing_documents')->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            $table->string('agt_status', 20);
            $table->string('agt_request_id', 100)->nullable();
            $table->dateTime('agt_checked_at')->nullable();
            $table->dateTime('printed_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['series_id', 'number']);
            $table->index(['branch_id', 'issued_at']);
            $table->index(['branch_id', 'document_type', 'issued_at']);
            $table->index(['customer_id', 'issued_at']);
            $table->index(['source_type', 'source_id']);
            $table->index(['agt_status', 'issued_at']);
        });

        Schema::create('billing_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('billing_documents')->restrictOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('description', 255);
            $table->integer('quantity');
            $table->bigInteger('unit_price');
            $table->bigInteger('net');
            $table->string('tax_code', 20)->nullable();
            $table->unsignedInteger('tax_rate_bp');
            $table->bigInteger('tax_amount');
            $table->bigInteger('gross');
            $table->string('exemption_code', 10)->nullable();
            $table->string('exemption_reason', 255)->nullable();
            $table->foreignId('origin_line_id')->nullable()->constrained('billing_document_lines')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['document_id', 'line_no']);
        });

        Schema::create('billing_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('billing_documents')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('billing_documents')->restrictOnDelete();
            $table->unsignedBigInteger('payment_entry_id');
            $table->bigInteger('amount');
            $table->timestamps();

            $table->index('payment_entry_id');
        });

        Schema::create('billing_pending_documents', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('reference', 60);
            $table->string('reason', 255);
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_id']);
            $table->index(['branch_id', 'resolved_at', 'created_at']);
        });

        DB::statement('alter table billing_documents add constraint billing_documents_totals check (net_total >= 0 and tax_total >= 0 and gross_total = net_total + tax_total)');
        DB::statement("alter table billing_documents add constraint billing_documents_credit_note check (document_type <> 'NC' or related_document_id is not null)");
        DB::statement('alter table billing_document_lines add constraint billing_document_lines_totals check (net >= 0 and tax_amount >= 0 and gross = net + tax_amount)');
        DB::statement('alter table billing_receipt_items add constraint billing_receipt_items_amount check (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_pending_documents');
        Schema::dropIfExists('billing_receipt_items');
        Schema::dropIfExists('billing_document_lines');
        Schema::dropIfExists('billing_documents');
        Schema::dropIfExists('billing_series');
        Schema::dropIfExists('billing_tax_exemptions');
        Schema::dropIfExists('billing_issuer');
    }
};
