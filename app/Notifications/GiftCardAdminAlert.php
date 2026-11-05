<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avviso agli admin su un problema delle gift card che richiede una mano:
 * acquisto fermo, rimborso non riuscito, fornitore inutilizzabile, euro in
 * esaurimento presso il fornitore. Mai codici o dati del cliente: solo numeri
 * d'ordine e cause.
 */
class GiftCardAdminAlert extends Notification
{
    /** @param list<string> $lines */
    public function __construct(
        private readonly string $title,
        private readonly array $lines = [],
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('[KMONEY] Gift card: ' . $this->title)
            ->greeting('Gift card — serve una mano');

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Apri il pannello gift card', url('/admin/gift-card'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'    => 'giftcard_admin_alert',
            'title'   => 'Gift card: ' . $this->title,
            'message' => implode(' — ', $this->lines),
            'url'     => '/admin/gift-card',
        ];
    }
}
