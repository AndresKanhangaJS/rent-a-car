<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Shared\Domain\Money\Amount;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Base dos pedidos de Preços: delegação acessível, dinheiro e percentagens humanas → inteiros. */
abstract class PricingRequest extends FormRequest
{
    public const string CODE = '/^[A-Z0-9][A-Z0-9-]{0,19}$/';

    /** @return list<mixed> */
    protected function branchRules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
            function (string $attribute, mixed $value, Closure $fail) use ($user) {
                if (! app(BranchAccess::class)->canAccess($user, (int) $value)) {
                    $fail('Não tem acesso a esta delegação.');
                }
            }];
    }

    /** @return list<mixed> */
    protected function activeCurrencyRules(): array
    {
        return ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)];
    }

    protected function decimalsOf(?string $currency): int
    {
        return $currency === null ? 2 : (int) (Currency::query()->whereKey($currency)->value('decimals') ?? 2);
    }

    /** «12 500,00» → unidades mínimas; vazio → null; inválido mantém-se para falhar a validação. */
    protected static function money(mixed $value, int $decimals): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Amount::parse($value, $decimals) ?? $value;
    }

    /** «20», «-10,5», «14.25» (%) → pontos base; vazio → null; inválido mantém-se. */
    protected static function percent(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) && ! is_int($value)) {
            return $value;
        }

        $v = str_replace([' ', ','], ['', '.'], trim((string) $value));
        if (preg_match('/^(-?)(\d{1,6})(?:\.(\d{1,2}))?$/', $v, $m) !== 1) {
            return $value;
        }

        $bp = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return $m[1] === '-' ? -$bp : $bp;
    }

    /** Normaliza só os campos enviados (campos imutáveis ausentes na edição não passam a null). */
    protected function upperIfPresent(string ...$keys): void
    {
        foreach ($keys as $key) {
            if ($this->has($key)) {
                $this->merge([$key => self::upper($this->input($key))]);
            }
        }
    }

    protected static function upper(mixed $value): mixed
    {
        return is_string($value) ? mb_strtoupper(trim($value)) : $value;
    }

    protected static function nullable(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
