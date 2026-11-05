<?php

namespace App\Notifications;

use App\Models\GiftCardOrder;
use App\Models\GiftCardVoucher;
use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * La mail con il codice della gift card appena consegnata.
 *
 * IL CODICE VIAGGIA SOLO NELLA MAIL. Il canale `database` (la campanella) non
 * lo contiene mai: quella tabella non e' cifrata e viene letta da molti punti
 * del portale. La mail e' esattamente quello che il cliente ha chiesto, e dalla
 * mail si arriva comunque alla pagina dell'ordine, che resta la copia di
 * riferimento.
 */
class GiftCardDeliveredNotification extends Notification
{
    public function __construct(
        private readonly GiftCardOrder $gc,
        private readonly GiftCardVoucher $voucher,
        private readonly Order $order,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nome = $this->gc->product?->name() ?? 'Gift card';
        $url  = route('portal.giftcards.voucher', $this->order);

        $mail = (new MailMessage)
            ->subject('La tua gift card è pronta — ' . $nome)
            ->greeting('Ciao ' . ($notifiable->name ?? '') . '!')
            ->line('Hai acquistato **' . $nome . '** per ' . ky_format((int) $this->gc->ky_charged_cents) . ' KY. Ecco il tuo codice:')
            ->line('**Codice: ' . $this->voucher->code . '**');

        if (filled($this->voucher->pin)) {
            $mail->line('**PIN: ' . $this->voucher->pin . '**');
        }

        if (filled($this->voucher->url)) {
            $mail->line('Dove usarla: ' . $this->voucher->url);
        }

        if ($this->voucher->expires_on) {
            $mail->line('Scade il ' . $this->voucher->expires_on->format('d/m/Y') . '.');
        }

        if ($condizioni = $this->gc->product?->terms()) {
            $mail->line('Condizioni d\'uso: ' . $condizioni);
        }

        return $mail
            ->action('Apri la tua card', $url)
            ->line('Conserva questa mail: il codice è come contanti. Le gift card non si possono annullare né rimborsare dopo la consegna.');
    }

    /** Nessun codice qui: vedi la nota in cima alla classe. */
    public function toArray(object $notifiable): array
    {
        return [
            'type'    => 'giftcard_delivered',
            'title'   => 'La tua gift card è pronta',
            'message' => ($this->gc->product?->name() ?? 'Gift card') . ': apri l\'ordine per vedere il codice.',
            'url'     => route('portal.giftcards.voucher', $this->order, false),
        ];
    }
}
