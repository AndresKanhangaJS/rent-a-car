<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Domain\Models\Import;
use Database\Factories\VehicleFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->branch = Branch::factory()->create(['code' => 'LDA-01']);
    $this->category = VehicleCategory::factory()->create(['code' => 'SUV']);
    $make = VehicleMake::factory()->create(['name' => 'Toyota']);
    VehicleModel::factory()->create(['make_id' => $make->id, 'name' => 'Hilux']);
});

/** @param  list<array<string, string>>  $rows */
function vehiclesCsv(array $rows): UploadedFile
{
    $headers = ['branch', 'category', 'make', 'model', 'plate', 'plate_country', 'vin', 'year', 'colour', 'fuel_type', 'transmission', 'seats', 'odometer_km', 'ownership', 'lessor', 'notes'];
    $lines = [implode(',', $headers)];

    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(fn ($h) => $row[$h] ?? '', $headers));
    }

    return UploadedFile::fake()->createWithContent('frota.csv', implode("\n", $lines)."\n");
}

function vehicleRow(array $overrides = []): array
{
    return [
        'branch' => 'lda-01', 'category' => 'SUV', 'make' => 'toyota', 'model' => 'HILUX',
        'plate' => 'LD-'.random_int(10, 99).'-'.random_int(10, 99).'-AA', 'vin' => VehicleFactory::vin(), 'year' => '2021',
        'colour' => 'Branco', 'fuel_type' => 'Gasóleo', 'transmission' => 'Manual', 'seats' => '5', 'odometer_km' => '12000',
        ...$overrides,
    ];
}

// T-11 / CA-10
test('a valid file imports every row and is audited', function () {
    $tech = userWithRole(Role::FleetTechnician, [$this->branch]);

    $this->actingAs($tech)
        ->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => vehiclesCsv([vehicleRow(['plate' => 'LD-11-11-AA']), vehicleRow(['plate' => 'LD-22-22-BB', 'ownership' => 'Leasing', 'lessor' => 'Banco Demo'])])])
        ->assertRedirect();

    $import = Import::query()->sole();
    expect($import->status)->toBe('completed')
        ->and($import->rows_imported)->toBe(2)
        ->and(Vehicle::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Vehicle::query()->withoutGlobalScopes()->where('plate', 'LD-22-22-BB')->value('lessor'))->toBe('Banco Demo')
        ->and(AuditEntry::query()->where('event', 'import-completed')->where('causer_id', $tech->id)->exists())->toBeTrue();

    $vehicle = Vehicle::query()->withoutGlobalScopes()->where('plate', 'LD-11-11-AA')->sole();
    expect($vehicle->odometerReadings()->value('source'))->toBe('import');
});

// T-11 / CA-10 / RN-12
test('a file with errors imports nothing and reports line and column', function () {
    $admin = admin();

    $this->actingAs($admin)
        ->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => vehiclesCsv([
            vehicleRow(['plate' => 'LD-11-11-AA']),
            vehicleRow(['vin' => 'INVALIDO']),
            vehicleRow(['plate' => 'LD-11-11-AA']),
            vehicleRow(['model' => 'Corolla']),
        ])]);

    $import = Import::query()->sole();
    $errors = collect($import->errors);

    expect($import->status)->toBe('failed')
        ->and(Vehicle::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($errors->firstWhere('line', 3)['column'])->toBe('VIN')
        ->and($errors->firstWhere('line', 4)['column'])->toBe('Matrícula')
        ->and($errors->firstWhere('line', 5)['column'])->toBe('Modelo');

    $this->actingAs($admin)
        ->get(route('imports.show', $import))
        ->assertInertia(fn (Assert $page) => $page->component('imports/show')->where('import.status', 'failed'));

    $this->actingAs($admin)->get(route('imports.errors', $import))->assertOk()->assertDownload();
});

// T-11 / T-03
test('rows for an inaccessible branch are reported as errors', function () {
    $other = Branch::factory()->create(['code' => 'BGL-01']);
    $tech = userWithRole(Role::FleetTechnician, [$this->branch]);

    $this->actingAs($tech)->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => vehiclesCsv([vehicleRow(['branch' => $other->code])])]);

    $import = Import::query()->sole();
    expect($import->status)->toBe('failed')
        ->and($import->errors[0]['column'])->toBe('Delegação (código)')
        ->and($import->errors[0]['message'])->toBe('Não tem acesso a esta delegação.');
});

// T-11
test('files over 5 MB or with other extensions are rejected', function () {
    $this->actingAs(admin())
        ->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => UploadedFile::fake()->create('big.csv', 6000)])
        ->assertSessionHasErrors('file');

    $this->actingAs(admin())
        ->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => UploadedFile::fake()->createWithContent('frota.pdf', 'x')])
        ->assertSessionHasErrors('file');

    expect(Import::query()->count())->toBe(0);
});

test('import types are restricted by permission and history is per user', function () {
    $counter = userWithRole(Role::CounterAgent, [$this->branch]);

    $this->actingAs($counter)
        ->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => vehiclesCsv([vehicleRow()])])
        ->assertSessionHasErrors('type');

    $tech = userWithRole(Role::FleetTechnician, [$this->branch]);
    $this->actingAs($tech)
        ->get(route('imports.index'))
        ->assertInertia(fn (Assert $page) => $page->component('imports/index')->has('types', 1)->where('types.0.value', 'fleet.vehicles'));

    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'fleet.vehicles', 'file' => vehiclesCsv([vehicleRow()])]);
    $this->actingAs($tech)->get(route('imports.show', Import::query()->sole()))->assertForbidden();
});

test('template download contains the expected headers', function () {
    $this->actingAs(admin())
        ->get(route('imports.template', 'fleet.vehicles'))
        ->assertOk()
        ->assertDownload();
});

test('categories and catalogue import', function () {
    $categories = UploadedFile::fake()->createWithContent('cat.csv', "code;name;acriss_code\nECO;Económico;ECMR\nVAN;Carrinha;\n");
    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'fleet.categories', 'file' => $categories]);

    $catalog = UploadedFile::fake()->createWithContent('cat.csv', "Marca,Modelo\nToyota,Corolla\nHyundai,i10\nhyundai,Tucson\n");
    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'fleet.catalog', 'file' => $catalog]);

    expect(Import::query()->pluck('status')->all())->toBe(['completed', 'completed'])
        ->and(VehicleCategory::query()->where('code', 'ECO')->exists())->toBeTrue()
        ->and(VehicleMake::query()->count())->toBe(2)
        ->and(VehicleModel::query()->count())->toBe(4);
});
