<?php

use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\StatusTransitions;

// T-04
function st(string $code): VehicleStatus
{
    return VehicleStatus::query()->where('code', $code)->firstOrFail();
}

dataset('allowed', [
    ['available', 'maintenance'],
    ['maintenance', 'available'],
    ['maintenance', 'damaged'],
    ['preparation', 'immobilised'],
    ['available', 'retired'],
    ['damaged', 'retired'],
]);

dataset('forbidden', [
    ['available', 'available'],
    ['available', 'rented'],
    ['available', 'in_transfer'],
    ['rented', 'available'],
    ['rented', 'maintenance'],
    ['in_transfer', 'available'],
    ['in_transfer', 'maintenance'],
    ['retired', 'available'],
    ['retired', 'maintenance'],
    ['maintenance', 'rented'],
]);

test('manual transitions allowed by the state machine', function (string $from, string $to) {
    expect(StatusTransitions::allowsManual(st($from), st($to)))->toBeTrue();
})->with('allowed');

test('manual transitions forbidden by the state machine', function (string $from, string $to) {
    expect(StatusTransitions::allowsManual(st($from), st($to)))->toBeFalse();
})->with('forbidden');

test('inactive target statuses are not allowed', function () {
    $inactive = VehicleStatus::query()->create([
        'code' => 'custom_x', 'name' => 'Inactivo', 'kind' => 'unavailable', 'colour' => 'neutral',
        'requires_reason' => false, 'is_active' => false, 'sort_order' => 99,
    ]);

    expect(StatusTransitions::allowsManual(st('available'), $inactive))->toBeFalse();
});

test('reason is required for retired and configured statuses', function () {
    expect(StatusTransitions::requiresReason(VehicleStatus::system(SystemStatus::Retired)))->toBeTrue()
        ->and(StatusTransitions::requiresReason(st('damaged')))->toBeTrue()
        ->and(StatusTransitions::requiresReason(st('maintenance')))->toBeFalse();
});
