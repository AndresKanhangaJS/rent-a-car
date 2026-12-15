<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Gravação em bloco de viaturas já validadas (RF-12, ADR 009). Equivale a RegisterVehicle linha a linha
 * (estado inicial "Disponível", leitura de km inicial, auditoria "created"), mas com INSERTs por blocos
 * para manter curta a transacção tudo-ou-nada da importação.
 */
class ImportVehicles
{
    public const int CHUNK = 500;

    private const array LOGGED = ['plate', 'plate_country', 'vin', 'category_id', 'model_id', 'year', 'colour', 'fuel_type', 'transmission', 'seats', 'ownership', 'lessor', 'notes'];

    /**
     * @param  list<array<string, mixed>>  $rows  dados validados (VehiclesImporter)
     */
    public function handle(array $rows, User $by): int
    {
        $available = VehicleStatus::system(SystemStatus::Available)->id;
        $vehicleMorph = (new Vehicle)->getMorphClass();
        $userMorph = $by->getMorphClass();
        $now = now();

        try {
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                $vehicles = array_map(fn (array $d) => [
                    'branch_id' => (int) $d['branch_id'],
                    'category_id' => (int) $d['category_id'],
                    'model_id' => (int) $d['model_id'],
                    'status_id' => $available,
                    'plate' => mb_strtoupper(trim((string) $d['plate'])),
                    'plate_country' => (string) $d['plate_country'],
                    'plate_normalized' => Vehicle::normalizePlate((string) $d['plate']),
                    'vin' => (string) $d['vin'],
                    'year' => (int) $d['year'],
                    'colour' => (string) $d['colour'],
                    'fuel_type' => (string) $d['fuel_type'],
                    'transmission' => (string) $d['transmission'],
                    'seats' => (int) $d['seats'],
                    'odometer_km' => (int) $d['odometer_km'],
                    'ownership' => (string) $d['ownership'],
                    'lessor' => $d['lessor'] ?? null,
                    'notes' => $d['notes'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);

                DB::table('vehicles')->insert($vehicles);
                $ids = DB::table('vehicles')->whereIn('vin', array_column($vehicles, 'vin'))->pluck('id', 'vin');

                $statusChanges = $readings = $activity = [];
                foreach ($vehicles as $v) {
                    $id = (int) $ids[$v['vin']];
                    $statusChanges[] = ['vehicle_id' => $id, 'branch_id' => $v['branch_id'], 'from_status_id' => null, 'to_status_id' => $available, 'reason' => null, 'changed_by' => $by->id, 'created_at' => $now];
                    $readings[] = ['vehicle_id' => $id, 'branch_id' => $v['branch_id'], 'km' => $v['odometer_km'], 'source' => 'import', 'recorded_by' => $by->id, 'created_at' => $now];
                    $activity[] = [
                        'log_name' => 'fleet', 'description' => 'created', 'event' => 'created',
                        'subject_type' => $vehicleMorph, 'subject_id' => $id, 'causer_type' => $userMorph, 'causer_id' => $by->id,
                        'attribute_changes' => json_encode(['attributes' => array_intersect_key($v, array_flip(self::LOGGED))], JSON_THROW_ON_ERROR),
                        'properties' => json_encode(['source' => 'import'], JSON_THROW_ON_ERROR),
                        'created_at' => $now, 'updated_at' => $now,
                    ];
                }

                DB::table('vehicle_status_changes')->insert($statusChanges);
                DB::table('vehicle_odometer_readings')->insert($readings);
                DB::table('activity_log')->insert($activity);
            }
        } catch (UniqueConstraintViolationException) {
            // Matrícula/VIN registados por outro utilizador entre a validação e a gravação.
            throw new RuntimeException('Uma matrícula ou VIN do ficheiro foi entretanto registado noutra operação. Nada foi importado; volte a carregar o ficheiro.');
        }

        return count($rows);
    }
}
