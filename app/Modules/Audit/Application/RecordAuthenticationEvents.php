<?php

namespace App\Modules\Audit\Application;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

/**
 * Regista eventos de segurança/autenticação na auditoria (log "security"). Nunca regista passwords.
 */
class RecordAuthenticationEvents
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $e) => $this->record('login', 'Sessão iniciada', $e->user));
        $events->listen(Logout::class, fn (Logout $e) => $this->record('logout', 'Sessão terminada', $e->user));
        $events->listen(Failed::class, fn (Failed $e) => $this->record('login-failed', 'Tentativa de login falhada', $e->user, [
            'email' => mb_substr((string) ($e->credentials['email'] ?? ''), 0, 255),
        ]));
        $events->listen(Lockout::class, fn (Lockout $e) => $this->record('lockout', 'Login bloqueado por excesso de tentativas', null, [
            'email' => mb_substr((string) $e->request->input('email', ''), 0, 255),
        ]));
        $events->listen(PasswordReset::class, fn (PasswordReset $e) => $this->record('password-reset', 'Password definida/redefinida', $e->user));
        $events->listen(PasswordUpdatedViaController::class, fn (PasswordUpdatedViaController $e) => $this->record('password-changed', 'Password alterada', $e->user));
        $events->listen(TwoFactorAuthenticationConfirmed::class, fn (TwoFactorAuthenticationConfirmed $e) => $this->record('mfa-enabled', 'Autenticação em dois passos activada', $e->user));
        $events->listen(TwoFactorAuthenticationDisabled::class, fn (TwoFactorAuthenticationDisabled $e) => $this->record('mfa-disabled', 'Autenticação em dois passos desactivada', $e->user));
        $events->listen(RecoveryCodesGenerated::class, fn (RecoveryCodesGenerated $e) => $this->record('mfa-recovery-codes', 'Códigos de recuperação gerados', $e->user));
        $events->listen(PasskeyRegistered::class, fn (PasskeyRegistered $e) => $this->record('passkey-registered', 'Passkey registada', $e->user));
        $events->listen(PasskeyDeleted::class, fn (PasskeyDeleted $e) => $this->record('passkey-deleted', 'Passkey removida', $e->user));
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(string $event, string $description, ?Authenticatable $user, array $properties = []): void
    {
        $logger = activity('security')->event($event)->withProperties($properties);

        if ($user instanceof Model) {
            $logger->causedBy($user)->performedOn($user);
        }

        $logger->log($description);
    }
}
