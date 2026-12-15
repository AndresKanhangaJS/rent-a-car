<?php

namespace App\Modules\Identity\Notifications;

use App\Models\User;
use App\Modules\Identity\Application\MfaEnrolment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** O URL assinado é gerado no envio, para não ficar no payload da fila. */
class MfaEnrolmentLink extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('mfa-enrolment.verify', now()->addMinutes(MfaEnrolment::MINUTES), ['user' => $notifiable->id]);

        return (new MailMessage)
            ->subject('Configure a autenticação em dois passos no '.config('app.name'))
            ->greeting("Olá {$notifiable->name},")
            ->line('O seu perfil exige autenticação em dois passos (MFA). Para a configurar, abra o link abaixo no mesmo browser onde iniciou sessão:')
            ->action('Configurar MFA', $url)
            ->line('O link é válido durante '.MfaEnrolment::MINUTES.' minutos. Se não foi você a iniciar sessão, altere a sua password e contacte o administrador.')
            ->salutation('Cumprimentos');
    }
}
