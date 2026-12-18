<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Pagamentos §7. `payment_accounts` é a conta de cada documento (contrato, reserva ou penalização): o valor devido
 * vem dos eventos de Rentals e Reservations; `paid`, `applied`, `deposit_held` e `balance` são recalculados a partir dos
 * movimentos sempre que um muda, com a linha da conta bloqueada (ADR 003). `payment_entries` são imutáveis (Y9).
 * Em `payment_entries` a ligação ao documento é sempre `account_id`; `contract_id` e `reservation_id` são cópias para
 * consulta, sem chave estrangeira: a FK poria um bloqueio partilhado no contrato ou na reserva depois do bloqueio da
 * conta, ao contrário da ordem do ADR 003, e daria deadlock com o check-in ou o fecho.
 * Também alarga as formas de caução do contrato (Y2, Y6).
 */
return new class extends Migration
{
    private const string METHODS = "'cash','card','card_preauth','transfer','multicaixa_express','cheque'";

    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('return_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->foreignId('contract_id')->nullable()->unique()->constrained('rental_contracts')->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->char('currency', 3);
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->bigInteger('amount')->default(0);
            $table->boolean('final')->default(false);
            $table->bigInteger('paid')->default(0);
            $table->bigInteger('applied')->default(0);
            $table->bigInteger('deposit_held')->default(0);
            $table->bigInteger('balance')->default(0);
            $table->timestamps();

            $table->unique(['kind', 'reservation_id']);
            $table->index(['customer_id', 'final']);
            $table->index(['branch_id', 'final', 'balance']);
            $table->index(['return_branch_id', 'final', 'balance']);
            $table->index(['final', 'balance', 'updated_at']);
        });

        Schema::create('payment_sequences', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number');
            $table->primary(['branch_id', 'year']);
        });

        Schema::create('payment_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->string('type', 20);
            $table->string('status', 10)->default('valid');
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->string('method', 20)->nullable();
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('received_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['account_id', 'status', 'type', 'amount']);
            $table->index(['account_id', 'received_at']);
            $table->index(['contract_id', 'status']);
            $table->index(['reservation_id', 'status']);
            $table->index(['customer_id', 'status']);
            $table->index(['branch_id', 'received_at']);
            $table->index(['branch_id', 'method', 'received_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            foreach ([
                'payment_accounts_kind_chk' => "kind in ('contract','reservation','penalty')",
                'payment_accounts_document_chk' => "(kind = 'contract' and contract_id is not null) or (kind <> 'contract' and reservation_id is not null and contract_id is null)",
                'payment_accounts_amount_chk' => 'amount >= 0 and deposit_held >= 0 and applied >= 0 and paid >= 0',
                'payment_accounts_balance_chk' => 'balance = amount - paid - applied',
            ] as $name => $expr) {
                DB::statement("alter table payment_accounts add constraint {$name} check ({$expr})");
            }
            foreach ([
                'payment_entries_type_chk' => "type in ('payment','refund','deposit_in','deposit_out','deposit_applied')",
                'payment_entries_status_chk' => "status in ('valid','voided') and (status = 'valid') = (voided_at is null) and (status = 'valid' or (voided_by is not null and void_reason is not null))",
                'payment_entries_amount_chk' => 'amount > 0',
                'payment_entries_document_chk' => 'contract_id is not null or reservation_id is not null',
                'payment_entries_deposit_chk' => "type not in ('deposit_in','deposit_out','deposit_applied') or contract_id is not null",
                'payment_entries_method_chk' => "(type = 'deposit_applied') = (method is null) and (method is null or method in (".self::METHODS.'))',
                'payment_entries_reference_chk' => "method is null or method = 'cash' or reference is not null",
            ] as $name => $expr) {
                DB::statement("alter table payment_entries add constraint {$name} check ({$expr})");
            }
            // Um só ALTER: sem intervalo sem a regra entre retirar e voltar a pôr.
            DB::statement('alter table rental_contracts drop check rental_contracts_deposit_chk, '
                .'add constraint rental_contracts_deposit_chk check (deposit_method is null or deposit_method in ('.self::METHODS.'))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('rental_contracts')->where('deposit_method', 'card_preauth')->update(['deposit_method' => 'card']);
            DB::table('rental_contracts')->where('deposit_method', 'multicaixa_express')->update(['deposit_method' => 'transfer']);
            DB::statement('alter table rental_contracts drop check rental_contracts_deposit_chk, '
                ."add constraint rental_contracts_deposit_chk check (deposit_method is null or deposit_method in ('cash','card','transfer','cheque'))");
        }
        Schema::dropIfExists('payment_entries');
        Schema::dropIfExists('payment_sequences');
        Schema::dropIfExists('payment_accounts');
    }
};
