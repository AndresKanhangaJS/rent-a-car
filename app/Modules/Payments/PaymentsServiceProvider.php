<?php

namespace App\Modules\Payments;

use App\Modules\Payments\Application\Actions\EndReservationAccount;
use App\Modules\Payments\Application\Actions\ReceiveContractDeposit;
use App\Modules\Payments\Application\Actions\SyncContractAccount;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use App\Modules\Payments\Policies\PaymentAccountPolicy;
use App\Modules\Rentals\Application\Events\RentalAmountDue;
use App\Modules\Rentals\Application\Events\RentalCheckedOut;
use App\Modules\Reservations\Application\Events\ReservationEnded;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(PaymentAccount::class, PaymentAccountPolicy::class);

        // Síncronos, dentro da transacção de quem despacha: um erro desfaz a operação de origem.
        Event::listen(RentalAmountDue::class, fn (RentalAmountDue $e) => app(SyncContractAccount::class)->handle($e));
        Event::listen(RentalCheckedOut::class, fn (RentalCheckedOut $e) => app(ReceiveContractDeposit::class)->handle($e));
        Event::listen(ReservationEnded::class, fn (ReservationEnded $e) => app(EndReservationAccount::class)->handle($e));

        RateLimiter::for('payments-write', fn (Request $request) => Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Contas visíveis pelo PaymentAccountScope; um movimento é visível se a conta dele o for (não pela delegação do
        // registo), por isso um movimento de outra delegação dá 404 (CA-10).
        Route::bind('account', fn (string $value) => PaymentAccount::query()->whereKey((int) $value)->firstOrFail());
        Route::bind('entry', fn (string $value) => PaymentEntry::query()->withoutGlobalScopes()->whereKey((int) $value)
            ->whereIn('account_id', PaymentAccount::query()->select('id'))->firstOrFail());

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
