<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Un pagamento che non e' andato a buon fine: rifiutato dal circuito, scaduto
 * senza essere saldato, annullato, o fallito al checkout in euro.
 *
 * Si scrive solo da FailedPaymentRecorder. Non e' un movimento contabile e non
 * tocca nessun saldo: e' memoria di cio' che NON e' successo.
 *
 * `from_account_id` e' sempre chi avrebbe dovuto PAGARE, `to_account_id` chi
 * avrebbe dovuto incassare — anche quando la tabella d'origine usa i due nomi
 * al contrario (le richieste testuali).
 */
class FailedPaymentAttempt extends Model
{
    /** Rifiutato dal circuito: limite, saldo, PIN, conto non attivo. */
    public const OUTCOME_REJECTED = 'rejected';

    /** Fermato perche' il conto era in blocco temporaneo. */
    public const OUTCOME_BLOCKED = 'blocked';

    /** Richiesta mai saldata e scaduta. */
    public const OUTCOME_EXPIRED = 'expired';

    /** Richiesta ritirata da chi l'aveva creata. */
    public const OUTCOME_CANCELLED = 'cancelled';

    /** Richiesta rifiutata da chi avrebbe dovuto pagarla. */
    public const OUTCOME_DECLINED = 'declined';

    /** Pagamento partito e non concluso: carta, PayPal, programmato, rata. */
    public const OUTCOME_FAILED = 'failed';

    public const OUTCOME_LABELS = [
        self::OUTCOME_REJECTED  => 'Rifiutato',
        self::OUTCOME_BLOCKED   => 'Conto bloccato',
        self::OUTCOME_EXPIRED   => 'Scaduto',
        self::OUTCOME_CANCELLED => 'Annullato',
        self::OUTCOME_DECLINED  => 'Rifiutato dal debitore',
        self::OUTCOME_FAILED    => 'Fallito',
    ];

    public const REASON_CODE_LABELS = [
        'limite_per_movimento' => 'Limite per singolo movimento superato',
        'limite_giornaliero'   => 'Limite giornaliero superato',
        'limite_mensile'       => 'Limite mensile superato',
        'saldo_insufficiente'  => 'Saldo o fido insufficiente',
        'capienza_circuito'    => 'Capienza del circuito superata',
        'pin_not_set'          => 'PIN di pagamento non ancora impostato',
        'pin_missing'          => 'PIN di pagamento non inserito',
        'pin_wrong'            => 'PIN di pagamento errato',
        'account_locked'       => 'Conto temporaneamente bloccato',
        'non_saldata'          => 'Richiesta non saldata entro la scadenza',
        'annullata'            => 'Richiesta annullata',
        'rifiutata_debitore'   => 'Richiesta rifiutata dal debitore',
        'checkout_non_concluso' => 'Pagamento in euro non concluso',
        'rifiutato'            => 'Pagamento rifiutato',
    ];

    /**
     * Da dove arrivava il pagamento. Le chiavi senza prefisso sono i `kind`
     * dei movimenti (quelli che il motore avrebbe scritto in `transfers`).
     */
    public const CHANNEL_LABELS = [
        'portal_payment'            => 'Invio KY dal portale',
        'trade_payment'             => 'Pagamento commerciale',
        'portal_qr_payment'         => 'Pagamento QR',
        'portal_payment_request'    => 'Pagamento di una richiesta',
        'portal_collection_request' => 'Richiesta di incasso',
        'portal_text_request'       => 'Richiesta di pagamento formale',
        'portal_marketplace_order'  => 'Ordine shop',
        'portal_scheduled'          => 'Pagamento programmato',
        'portal_installment'        => 'Rata di un piano',
        'portal_plan_upgrade'       => 'Cambio piano',
        'portal_netting'            => 'Compensazione',
        'portal_refund'             => 'Rimborso',
        'portal_credit_note'        => 'Nota di credito',
        'api_payment'               => 'Pagamento via API',
        'broker_payment'            => 'Pagamento da broker',
        'subaccount_funding'        => 'Ricarica sottoconto',
        'nfc_card'                  => 'Carta NFC',
        'nfc'                       => 'Pagamento NFC',
        'sonic'                     => 'Pagamento sonoro',
        'code'                      => 'Pagamento con codice',
        'link'                      => 'Link di pagamento',
        'ecommerce'                 => 'E-commerce collegato',
        'kshop_order'               => 'Ordine da app collegata',
        'request_qr_dynamic'        => 'Richiesta QR',
        'request_qr_static'         => 'Richiesta QR',
        'request_link'              => 'Link di pagamento',
        'request_code'              => 'Richiesta con codice',
        'request_nfc'               => 'Richiesta NFC',
        'request_sonic'             => 'Richiesta sonora',
        'request_ecommerce'         => 'Richiesta e-commerce',
        'request_kshop_order'       => 'Richiesta da app collegata',
        'text_request'              => 'Richiesta di pagamento formale',
        'scheduled'                 => 'Pagamento programmato',
        'installment'               => 'Rata di un piano',
        'nfc_card_session'          => 'Carta NFC al POS',
        'eur_kycard'                => 'Acquisto KYCard',
        'eur_registration_fee'      => 'Quota di iscrizione',
        'eur_agent_code_fee'        => 'Quota codice agente',
        'eur_company_account_fee'   => 'Quota apertura conto',
        'eur_shop'                  => 'Quota in euro di un ordine shop',
        'eur_plan'                  => 'Cambio piano',
    ];

    protected $fillable = [
        'uuid', 'outcome', 'reason_class', 'reason_code', 'reason', 'channel',
        'currency', 'amount', 'from_account_id', 'to_account_id', 'user_id',
        'source_type', 'source_id', 'description', 'idempotency_key',
        'ip_address', 'context', 'occurred_at',
    ];

    protected $casts = [
        'amount'      => 'integer',
        'context'     => 'array',
        'occurred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (FailedPaymentAttempt $attempt): void {
            $attempt->uuid ??= (string) Str::uuid();
            $attempt->occurred_at ??= now();
        });
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outcomeLabel(): string
    {
        return self::OUTCOME_LABELS[$this->outcome] ?? ucfirst((string) $this->outcome);
    }

    public function channelLabel(): string
    {
        if ($this->channel === null || $this->channel === '') {
            return 'Pagamento';
        }

        return self::CHANNEL_LABELS[$this->channel] ?? str_replace('_', ' ', $this->channel);
    }

    /** Il motivo completo: quello che vede l'admin e chi doveva pagare. */
    public function reasonLabel(): string
    {
        $reason = trim((string) $this->reason);

        if ($reason !== '' && ! array_key_exists($reason, self::REASON_CODE_LABELS)) {
            return $reason;
        }

        return self::REASON_CODE_LABELS[$this->reason_code ?? ''] ?? $this->outcomeLabel();
    }

    /**
     * Il motivo come lo puo' leggere il conto indicato. Chi doveva INCASSARE
     * non deve sapere quanto ha in cassa o che limiti ha chi doveva pagare:
     * per un rifiuto del circuito gli basta sapere che non e' passato.
     */
    public function reasonLabelFor(array $accountIds): string
    {
        $isPayer = $this->from_account_id !== null && in_array((int) $this->from_account_id, $accountIds, true);

        if ($isPayer || ! in_array($this->outcome, [self::OUTCOME_REJECTED, self::OUTCOME_FAILED], true)) {
            return $this->reasonLabel();
        }

        return 'Il pagamento di chi doveva pagare non è andato a buon fine.';
    }

    public function isEuro(): bool
    {
        return $this->currency === 'EUR';
    }

    public function amountLabel(): string
    {
        if ($this->amount === null) {
            return '—';
        }

        return $this->isEuro()
            ? number_format($this->amount / 100, 2, ',', '.') . ' €'
            : ky_format($this->amount) . ' KY';
    }

    /**
     * Cio' che un conto puo' vedere: tutto quello che avrebbe dovuto pagare,
     * e — di quello che avrebbe dovuto incassare — solo cio' che non parla di
     * sicurezza altrui (PIN sbagliato, conto bloccato, non autorizzato).
     */
    public function scopeVisibleToAccounts(Builder $query, array $accountIds): Builder
    {
        return $query->where(function (Builder $q) use ($accountIds): void {
            $q->whereIn('from_account_id', $accountIds)
                ->orWhere(function (Builder $q2) use ($accountIds): void {
                    $q2->whereIn('to_account_id', $accountIds)
                        ->where('outcome', '!=', self::OUTCOME_BLOCKED)
                        ->where(function (Builder $q3): void {
                            $q3->whereNull('reason_class')->orWhere('reason_class', '!=', 'sicurezza');
                        });
                });
        });
    }
}
