<?php

namespace App\Modules\Shared\Domain\Enums\Concerns;

/**
 * @phpstan-require-implements \BackedEnum
 */
trait HasOptions
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => (string) $case->value, 'label' => $case->label()], self::cases());
    }
}
