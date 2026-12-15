<?php

namespace App\Modules\Shared\Domain\Money;

/**
 * Aritmética de dinheiro em inteiros (unidade mínima da moeda — ADR 006). Sem float.
 * Arredondamento half-up (provisório até a especificação de Billing — ADR 006/007).
 */
final class Amount
{
    /** Maior valor unitário aceite (10^11 unidades mínimas = 1.000.000.000,00): evita overflow nos cálculos. */
    public const int MAX = 100_000_000_000;

    /**
     * round(a × b / d), half-up, exacto para a ≤ ~10^15 e b, d ≤ ~10^6.
     * Sinal de `a` preservado (linhas de desconto negativas).
     */
    public static function mulDiv(int $a, int $b, int $d): int
    {
        if ($a < 0) {
            return -self::mulDiv(-$a, $b, $d);
        }

        $q = intdiv($a, $d);
        $r = $a % $d;

        return $q * $b + intdiv(2 * $r * $b + $d, 2 * $d);
    }

    /**
     * Produto de inteiros com verificação de overflow (sem passar a float em silêncio).
     *
     * @throws \OverflowException
     */
    public static function mul(int ...$factors): int
    {
        $result = 1;
        foreach ($factors as $factor) {
            if ($factor !== 0 && abs($result) > intdiv(PHP_INT_MAX, abs($factor))) {
                throw new \OverflowException('Valor demasiado grande.');
            }
            $result *= $factor;
        }

        return $result;
    }

    /** Valor × (1 + bp/10000). */
    public static function adjust(int $amount, int $basisPoints): int
    {
        return self::mulDiv($amount, 10_000 + $basisPoints, 10_000);
    }

    /** Percentagem (bp) de um valor. */
    public static function percent(int $amount, int $basisPoints): int
    {
        return self::mulDiv($amount, $basisPoints, 10_000);
    }

    /**
     * Converte input humano («12 500,50», «12500.5», «12.500,50») em unidades mínimas; null se inválido.
     */
    public static function parse(mixed $value, int $decimals = 2): ?int
    {
        if (is_int($value)) {
            return $value * 10 ** $decimals;
        }
        if (! is_string($value)) {
            return null;
        }

        $v = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', trim($value)) ?? '';
        if ($v === '' || preg_match('/^\d[\d.,]*$/', $v) !== 1) {
            return null;
        }

        $lastSep = max(strrpos($v, ',') ?: -1, strrpos($v, '.') ?: -1);
        $fraction = '';
        if ($lastSep >= 0 && strlen($v) - $lastSep - 1 <= $decimals && strlen($v) - $lastSep - 1 > 0
            && ! (substr_count($v, $v[$lastSep]) > 1)) {
            $fraction = substr($v, $lastSep + 1);
            $v = substr($v, 0, $lastSep);
        }

        $integer = str_replace([',', '.'], '', $v);
        if ($integer === '' || strlen($integer) > 15) {
            return $integer === '' && $fraction !== '' ? (int) str_pad($fraction, $decimals, '0') : null;
        }

        return (int) $integer * 10 ** $decimals + (int) str_pad($fraction, $decimals, '0');
    }

    /** Unidades mínimas → texto de formulário («12500,50»). */
    public static function toInput(?int $minor, int $decimals = 2): string
    {
        if ($minor === null) {
            return '';
        }

        $base = 10 ** $decimals;

        return $decimals === 0 ? (string) $minor : intdiv($minor, $base).','.str_pad((string) ($minor % $base), $decimals, '0', STR_PAD_LEFT);
    }
}
