<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Application\Actions\CancelEntryReceipts;
use App\Modules\Billing\Application\Actions\FlagPenalty;
use App\Modules\Billing\Application\Actions\IssueContractInvoice;
use App\Modules\Billing\Application\Actions\IssueReceipt;
use App\Modules\Billing\Console\GenerateSigningKey;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\PendingDocument;
use App\Modules\Billing\Domain\Models\Series;
use App\Modules\Billing\Domain\Models\TaxExemption;
use App\Modules\Billing\Policies\DocumentPolicy;
use App\Modules\Payments\Application\Events\PaymentEntryRecorded;
use App\Modules\Payments\Application\Events\PaymentEntryVoided;
use App\Modules\Rentals\Application\Events\RentalAmountDue;
use App\Modules\Reservations\Application\Events\ReservationEnded;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Facturação (ADR 007). Registado depois de Payments: no fecho do contrato a conta já está actualizada quando a
 * factura e os recibos dos adiantamentos são emitidos. Listeners síncronos, dentro da transacção de quem despacha.
 */
class BillingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Document::class, DocumentPolicy::class);

        Event::listen(RentalAmountDue::class, fn (RentalAmountDue $e) => app(IssueContractInvoice::class)->handle($e));
        Event::listen(PaymentEntryRecorded::class, fn (PaymentEntryRecorded $e) => app(IssueReceipt::class)->handle($e));
        Event::listen(PaymentEntryVoided::class, fn (PaymentEntryVoided $e) => app(CancelEntryReceipts::class)->handle($e));
        Event::listen(ReservationEnded::class, fn (ReservationEnded $e) => app(FlagPenalty::class)->handle($e));

        RateLimiter::for('billing-write', fn (Request $request) => Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Documentos e pendentes pelo BranchScope (404 fora das delegações do utilizador, CA-12).
        Route::bind('document', fn (string $value) => Document::query()->whereKey((int) $value)->firstOrFail());
        Route::bind('pending', fn (string $value) => PendingDocument::query()->whereKey((int) $value)->firstOrFail());
        Route::bind('series', fn (string $value) => Series::query()->withoutGlobalScopes()->whereKey((int) $value)->firstOrFail());
        Route::bind('exemption', fn (string $value) => TaxExemption::query()->whereKey((int) $value)->firstOrFail());

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateSigningKey::class]);
        }

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
