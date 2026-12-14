<?php

namespace App\Modules\Audit;

use App\Modules\Audit\Application\RecordAuthenticationEvents;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AuditServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::subscribe(RecordAuthenticationEvents::class);

        Route::middleware(['web', 'auth', 'verified', 'mfa'])->group(function () {
            Route::get('admin/audit', [AuditLogController::class, 'index'])->name('admin.audit.index');
        });
    }
}
