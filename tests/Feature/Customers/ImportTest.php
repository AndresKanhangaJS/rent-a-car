<?php

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Domain\Models\Import;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** @param  list<array<string, string>>  $rows */
function customersCsv(array $rows): UploadedFile
{
    $headers = ['branch', 'type', 'name', 'nif', 'email', 'phone', 'address', 'city', 'province', 'country', 'birth_date', 'nationality', 'id_document_type', 'id_document_number', 'id_document_country', 'id_document_expires_on', 'contact_name', 'trade_name', 'marketing_consent'];
    $lines = [implode(',', $headers)];
    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(fn ($h) => $row[$h] ?? '', $headers));
    }

    return UploadedFile::fake()->createWithContent('clientes.csv', implode("\n", $lines)."\n");
}

function customerRow(array $overrides = []): array
{
    return [
        'branch' => 'lda-01', 'type' => 'Particular', 'name' => 'Cliente Importado', 'phone' => '923 000 001',
        'address' => 'Rua 1', 'country' => 'AO', 'birth_date' => '20/05/1990', 'nationality' => 'AO',
        'id_document_type' => 'Bilhete de Identidade', 'id_document_number' => '001234567LA001', 'id_document_country' => 'AO',
        'marketing_consent' => 'Sim', ...$overrides,
    ];
}

beforeEach(function () {
    Storage::fake('local');
    $this->branch = Branch::factory()->create(['code' => 'LDA-01']);
});

// T-08 / CA-08
test('a valid customers file imports individuals and companies', function () {
    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'customers.customers', 'file' => customersCsv([
        customerRow(),
        customerRow(['type' => 'Empresa', 'name' => 'Empresa Importada', 'nif' => '5000000001', 'email' => 'e@example.com', 'contact_name' => 'Contacto', 'birth_date' => '', 'id_document_number' => '', 'id_document_type' => '']),
    ])])->assertRedirect();

    expect(Import::query()->sole()->status)->toBe('completed')
        ->and(Customer::query()->count())->toBe(2)
        ->and(Customer::query()->where('type', 'individual')->sole()->individual->birth_date->toDateString())->toBe('1990-05-20')
        ->and(Customer::query()->where('type', 'company')->sole()->company->contact_name)->toBe('Contacto');
});

test('a file with errors or duplicates imports nothing', function () {
    customerIn($this->branch)->individual->update(['id_document_number' => 'X', 'id_document_number_normalized' => '009999999LA009']);

    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'customers.customers', 'file' => customersCsv([
        customerRow(),
        customerRow(['name' => 'Repetido']),
        customerRow(['id_document_number' => '009999999LA009']),
        customerRow(['branch' => 'XPTO', 'id_document_number' => '1111111']),
    ])])->assertRedirect();

    $errors = collect(Import::query()->sole()->errors);
    expect(Import::query()->sole()->status)->toBe('failed')
        ->and(Customer::query()->count())->toBe(1)
        ->and($errors->firstWhere('line', 3)['message'])->toBe('Valor repetido no ficheiro.')
        ->and($errors->firstWhere('line', 4)['message'])->toBe('Já existe um cliente com este documento.')
        ->and($errors->firstWhere('line', 5)['message'])->toBe('Delegação inexistente ou inactiva.');
});

test('counter agents cannot import customers', function () {
    $this->actingAs(userWithRole(Role::CounterAgent, [$this->branch]))
        ->post(route('imports.store'), ['type' => 'customers.customers', 'file' => customersCsv([customerRow()])])
        ->assertSessionHasErrors('type');

    expect(Import::query()->count())->toBe(0);
});
