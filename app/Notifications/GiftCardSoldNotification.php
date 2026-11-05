<?php

namespace App\Notifications;

use App\Models\GiftCardOrder;
use App\Models\Order;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avviso al venditore (Knm srl): una gift card e' stata venduta e consegnata.
 * NON contiene mai il codice della card: al venditore serve sapere cosa e'
 * successo e quanto e' stato incassato, non il segreto del cliente.
 */
class GiftCardSoldNotification extends Notification
{
    use RespectsNotificationPreferences;

    public function __construct(
        private readonly GiftCardOrder $gc,
        private readonly Order $order,
        private readonly string $compratore,
    ) {
    }

    public function via(object $notifiable): array
    {
        return $this->resolveChannels($notifiable, 'giftcard_sold', ['database', 'mail'], ['database', 'mail']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nome = $this->gc->product?->name() ?? 'Gift card';

        return (new MailMessage)
            ->subject('Gift card venduta — ' . $nome)
            ->greeting('Ciao ' . ($notifiable->name ?? '') . ',')
            ->line('Hai venduto **' . $nome . '** a ' . $this->compratore . '.')
            ->line('Valore della card: **' . ky_format((int) $this->gc->amount_cents) . ' €**.')
            ->line('Incassati: **' . ky_format((int) $this->gc->ky_charged_cents) . ' KY**.')
            ->line('La card è già stata consegnata al cliente. Le gift card non si annullano né si rimborsano dopo la consegna.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'    => 'giftcard_sold',
            'title'   => 'Gift card venduta',
            'message' => ($this->gc->product?->name() ?? 'Gift card') . ': ' . ky_format((int) $this->gc->ky_charged_cents) . ' KY incassati.',
        ];
    }
}
