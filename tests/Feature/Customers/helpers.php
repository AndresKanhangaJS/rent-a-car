<?php

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use App\Modules\Organization\Domain\Models\Branch;

function individualPayload(Branch $branch, array $overrides = []): array
{
    return [
        'type' => 'individual',
        'branch_id' => $branch->id,
        'name' => 'Cliente Teste',
        'phone' => '+244 923 111 222',
        'email' => 'cliente@example.com',
        'address' => 'Rua de Teste, 1',
        'city' => 'Luanda',
        'country' => 'ao',
        'birth_date' => '1990-05-20',
        'nationality' => 'AO',
        'id_document_type' => 'bi',
        'id_document_number' => '004567890la042',
        'id_document_country' => 'AO',
        'id_document_expires_on' => now()->addYears(2)->toDateString(),
        'marketing_consent' => '0',
        ...$overrides,
    ];
}

function companyPayload(Branch $branch, array $overrides = []): array
{
    return [
        'type' => 'company',
        'branch_id' => $branch->id,
        'name' => 'Empresa Teste, Lda',
        'nif' => '5417 000 001',
        'phone' => '222 000 111',
        'email' => 'geral@empresa.example.com',
        'address' => 'Avenida de Teste, 10',
        'country' => 'AO',
        'contact_name' => 'Contacto Teste',
        ...$overrides,
    ];
}

function customerIn(Branch $branch, array $attributes = []): Customer
{
    return Customer::factory()->create(['branch_id' => $branch->id, ...$attributes]);
}

function blockReason(string $name = 'Pagamentos em atraso'): CustomerBlockReason
{
    return CustomerBlockReason::query()->firstOrCreate(['name' => $name]);
}
