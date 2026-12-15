<?php

namespace App\Modules\Reservations\Notifications;

use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * RF-15 / RN-22: email ao cliente ao confirmar, alterar e cancelar. Na fila só vão IDs (reserva e cliente,
 * ver ReservationRecipient): os dados e o email são lidos no envio, já com o estado final.
 */
class ReservationNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public const string CONFIRMED = 'confirmed';

    public const string CHANGED = 'changed';

    public const string CANCELLED = 'cancelled';

    public function __construct(public readonly int $reservationId, public readonly string $kind)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = Reservation::query()->withoutGlobalScopes()->with(['branch:id,name', 'returnBranch:id,name'])->findOrFail($this->reservationId);
        $tz = 'Africa/Luanda';
        $app = (string) config('app.name');

        $mail = (new MailMessage)->greeting('Olá,')->salutation('Cumprimentos, '.$app);

        if ($this->kind === self::CANCELLED) {
            return $mail->subject("Reserva {$r->number} cancelada")
                ->line("A sua reserva {$r->number} foi cancelada.")
                ->line('Se não pediu este cancelamento, contacte a delegação '.$r->branch->name.'.');
        }

        $total = number_format($r->total / 100, 2, ',', ' ').' '.$r->currency;

        return $mail->subject($this->kind === self::CHANGED ? "Reserva {$r->number} alterada" : "Reserva {$r->number} confirmada")
            ->line($this->kind === self::CHANGED ? "A sua reserva {$r->number} foi alterada. Os dados actuais são:" : "A sua reserva {$r->number} está confirmada.")
            ->line('Levantamento: '.$r->pickup_at->setTimezone($tz)->format('d/m/Y H:i').' em '.$r->branch->name)
            ->line('Devolução: '.$r->return_at->setTimezone($tz)->format('d/m/Y H:i').' em '.$r->returnBranch->name)
            ->line("Total previsto: {$total}");
    }

    /** Falha no envio: fica no histórico da reserva, sem dados pessoais (spec §11). */
    public function failed(Throwable $e): void
    {
        $reservation = Reservation::query()->withoutGlobalScopes()->find($this->reservationId);
        if ($reservation !== null) {
            activity('reservations')->performedOn($reservation)->event('email-failed')
                ->withProperties(['kind' => $this->kind])->log('Falha no envio do email ao cliente');
        }
    }
}
