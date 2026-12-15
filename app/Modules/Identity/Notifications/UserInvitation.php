<?php

namespace App\Modules\Identity\Notifications;

use App\Models\User;
use App\Modules\Identity\Application\Actions\SendInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * O token é gerado no momento do envio (dentro do job), para nunca ficar serializado
 * no payload da fila (visível no Horizon).
 */
class UserInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    /** Token gerado no último envio (útil apenas em testes). */
    public ?string $token = null;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker(SendInvitation::BROKER);
        $this->token = $broker->createToken($notifiable);

        $url = route('invitation.show', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
        $hours = (int) round((int) config('auth.passwords.invitations.expire') / 60);

        return (new MailMessage)
            ->subject('Convite de acesso ao '.config('app.name'))
            ->greeting("Olá {$notifiable->name},")
            ->line('Foi criada uma conta para si no sistema de gestão '.config('app.name').'.')
            ->line('Para activar o acesso, defina a sua password:')
            ->action('Definir password', $url)
            ->line("Este link é válido durante {$hours} horas. Se não esperava este convite, ignore este email.")
            ->salutation('Cumprimentos');
    }
}
