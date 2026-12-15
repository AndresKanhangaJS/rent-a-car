<?php

use App\Modules\Reservations\Application\Occupancy;

// T-01: ocupação máxima por varrimento, intervalos semiabertos.
test('peak counts simultaneous intervals inside the window', function () {
    expect(Occupancy::peak([], 0, 100))->toBe(0)
        ->and(Occupancy::peak([[0, 10], [5, 15], [8, 9]], 0, 100))->toBe(3)
        ->and(Occupancy::peak([[0, 10], [10, 20]], 0, 100))->toBe(1)      // fim = início seguinte: não se sobrepõem
        ->and(Occupancy::peak([[0, 10], [20, 30]], 12, 18))->toBe(0)      // fora da janela
        ->and(Occupancy::peak([[0, 50], [40, 60], [55, 70]], 45, 100))->toBe(2)
        ->and(Occupancy::peak([[0, 50], [40, 60]], 50, 100))->toBe(1);    // recortado à janela
});
