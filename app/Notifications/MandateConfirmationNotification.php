<?php

namespace App\Notifications;

use App\Models\MandatePaymentRequest;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Serve il tuo OK": un'applicazione del circuito (es. Kosmoshop) vuole
 * addebitarti un acquisto che non puo' passare in automatico.
 *
 * Fino a oggi l'utente lo scopriva solo se l'applicazione lo portava sulla
 * pagina di conferma: chi chiudeva la scheda non ne sapeva piu' niente e la
 * richiesta scadeva in silenzio. Questa notifica arriva subito (campanella,
 * push se attiva, email) e di nuovo poco prima della scadenza.
 *
 * `$kind`: 'requested' (appena creata) | 'expiring' (mancano pochi minuti).
 */
class MandateConfirmationNotification extends Notification
{
    use RespectsNotificationPreferences;

    public function __construct(
        public readonly MandatePaymentRequest $riga,
        public readonly string $kind = 'requested',
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resolveChannels($notifiable, 'mandate_confirmation', ['mail', 'database'], ['mail', 'database']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->context();

        return (new MailMessage)
            ->subject(($this->kind === 'expiring' ? '⏰ ' : '🔔 ') . $c['headline'])
            ->greeting('Serve la tua conferma')
            ->line("{$c['app']} vuole addebitarti **{$c['amount']} KY** a favore di **{$c['seller']}**.")
            ->line('**Il pagamento non è ancora stato fatto**: finché non confermi, non ti viene addebitato niente.')
            ->line("La richiesta scade alle **{$c['expires']}**.")
            ->action('Conferma il pagamento', $c['url'])
            ->line('Se non hai chiesto tu questo acquisto, ignora questo messaggio: scadrà da solo senza addebiti.');
    }

    public function toArray(object $notifiable): array
    {
        $c = $this->context();

        return [
            'icon'  => $this->kind === 'expiring' ? '⏰' : '🔔',
            'title' => $c['headline'],
            'body'  => "{$c['app']} vuole addebitarti {$c['amount']} KY a favore di {$c['seller']}. Conferma entro le {$c['expires']}: finché non confermi non ti viene addebitato niente.",
            'link'  => $c['url'],
        ];
    }

    /**
     * @return array{app: string, amount: string, seller: string, expires: string, url: string, headline: string}
     */
    private function context(): array
    {
        $pr     = $this->riga->paymentRequest;
        $seller = $pr?->toAccount?->company?->name ?? $pr?->toAccount?->display_name ?? 'il venditore';
        $amount = ky_format($pr?->amount ?? $this->riga->amount);

        return [
            'app'      => $this->riga->appName(),
            'amount'   => $amount,
            'seller'   => $seller,
            'expires'  => $pr?->expires_at?->timezone(config('app.timezone'))->format('H:i') ?? '—',
            'url'      => $pr !== null ? $pr->payUrl() : route('portal.dashboard'),
            'headline' => $this->kind === 'expiring'
                ? "Conferma il pagamento di {$amount} KY: sta per scadere"
                : "Conferma il pagamento di {$amount} KY a {$seller}",
        ];
    }
}
