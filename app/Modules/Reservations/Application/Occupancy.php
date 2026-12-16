<?php

namespace App\Modules\Reservations\Application;

/**
 * Ocupação máxima simultânea dentro de uma janela (RN-05), por varrimento de intervalos semiabertos [início, fim).
 * Puro, sem BD: facilita testes unitários.
 */
final class Occupancy
{
    /**
     * @param  iterable<array{0: int, 1: int}>  $intervals  [início, fim) em timestamps
     */
    public static function peak(iterable $intervals, int $windowStart, int $windowEnd): int
    {
        $events = [];
        foreach ($intervals as [$start, $end]) {
            $start = max($start, $windowStart);
            $end = min($end, $windowEnd);
            if ($start < $end) {
                $events[] = [$start, 1];
                $events[] = [$end, -1];
            }
        }

        // No mesmo instante, as saídas contam antes das entradas (intervalos semiabertos).
        usort($events, fn (array $a, array $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $current = 0;
        $peak = 0;
        foreach ($events as [, $delta]) {
            $current += $delta;
            $peak = max($peak, $current);
        }

        return $peak;
    }
}
