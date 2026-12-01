<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $ky_card_id
 * @property int $account_id
 * @property int $user_id
 * @property int $price_eur_cents
 * @property int $ky_amount
 * @property string $status
 * @property string|null $stripe_checkout_session_id
 * @property string|null $stripe_payment_intent_id
 * @property int|null $transfer_id
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $payment_method
 * @property string|null $paypal_order_id
 * @property string|null $admin_notes
 * @property int|null $confirmed_by
 * @property-read \App\Models\Account $account
 * @property-read string $bank_transfer_reference
 * @property-read float $price_eur
 * @property-read \App\Models\KyCard $kyCard
 * @property-read \App\Models\Transfer|null $transfer
 * @property-read \App\Models\User $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereAccountId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereAdminNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereConfirmedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereKyAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereKyCardId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase wherePaymentMethod($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase wherePaypalOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase wherePriceEurCents($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereStripeCheckoutSessionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereStripePaymentIntentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereTransferId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCardPurchase whereUuid($value)
 * @mixin \Eloquent
 */
class KyCardPurchase extends Model
{
    use \App\Models\Concerns\RecordsFailedPayment;

    protected $fillable = [
        'uuid', 'ky_card_id', 'account_id', 'user_id',
        'price_eur_cents', 'ky_amount', 'status', 'payment_method',
        'stripe_checkout_session_id', 'stripe_payment_intent_id',
        'paypal_order_id', 'admin_notes', 'confirmed_by',
        'transfer_id', 'completed_at',
        'ky_card_subscription_id', 'installment_no', 'stripe_invoice_id',
        'ky_card_order_id',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (KyCardPurchase $p) {
            if (empty($p->uuid)) {
                $p->uuid = (string) Str::uuid();
            }
        });
    }

    // ── Relazioni ──────────────────────────────────────────────────────────

    public function kyCard(): BelongsTo   { return $this->belongsTo(KyCard::class); }
    public function account(): BelongsTo  { return $this->belongsTo(Account::class); }
    public function user(): BelongsTo     { return $this->belongsTo(User::class); }
    public function transfer(): BelongsTo { return $this->belongsTo(Transfer::class); }
    public function subscription(): BelongsTo { return $this->belongsTo(KyCardSubscription::class, 'ky_card_subscription_id'); }
    public function order(): BelongsTo        { return $this->belongsTo(KyCardOrder::class, 'ky_card_order_id'); }

    // ── Scope ──────────────────────────────────────────────────────────────

    /**
     * I bonifici che aspettano una risposta dell'admin.
     *
     * UNA sola definizione, usata sia dalla pagina «Bonifici in attesa» sia
     * dal contatore rosso sul pulsante che ci porta: il 09/09/2026 il
     * pulsante diceva 8 e la pagina «Nessun bonifico in attesa», perche' il
     * contatore faceva whereIn('status', ['pending','pending_bank_transfer'])
     * — quindi contava anche i checkout con carta aperti e mai pagati — e la
     * pagina filtrava solo `pending_bank_transfer`. Due query diverse per la
     * stessa domanda: prima o poi divergono.
     *
     * Comprende anche i bonifici rimasti in `pending`: righe vecchie, nate
     * prima che esistesse `pending_bank_transfer`. Non comparivano in nessun
     * elenco e sulla riga non c'era nessun pulsante — un cliente che aveva
     * bonificato restava senza KY e senza che l'admin potesse farci niente.
     */
    public function scopeAwaitingBankTransfer($query)
    {
        return $query->where('payment_method', 'bank_transfer')
                     ->whereIn('status', ['pending_bank_transfer', 'pending'])
                     // 26/10/2026: un ordine con piu' card e' UN bonifico, quindi
                     // compare UNA volta (la sua prima card): confermarla o
                     // rifiutarla vale per tutto l'ordine (KyCardController).
                     ->where(function ($q) {
                         $q->whereNull('ky_card_order_id')
                           ->orWhereRaw('ky_card_purchases.id = (select min(p2.id) from ky_card_purchases as p2 where p2.ky_card_order_id = ky_card_purchases.ky_card_order_id)');
                     });
    }

    // ── Helper ─────────────────────────────────────────────────────────────

    public function isPending(): bool            { return $this->status === 'pending'; }
    public function isPendingBankTransfer(): bool { return $this->status === 'pending_bank_transfer'; }
    public function isCompleted(): bool          { return $this->status === 'completed'; }
    public function isFailed(): bool             { return $this->status === 'failed'; }
    /** Gia' rimborsata: non si riaccredita, qualunque cosa dica Stripe. */
    public function isRefunded(): bool           { return $this->status === 'refunded'; }

    /** Bonifico che aspetta una decisione dell'admin (vedi scopeAwaitingBankTransfer). */
    public function isAwaitingBankTransfer(): bool
    {
        return $this->payment_method === 'bank_transfer'
            && in_array($this->status, ['pending_bank_transfer', 'pending'], true);
    }
    public function isAwaitingPayment(): bool    { return in_array($this->status, ['pending', 'pending_bank_transfer']); }

    /** Causale univoca per il bonifico */
    public function getBankTransferReferenceAttribute(): string
    {
        return 'KYC-' . strtoupper(substr($this->uuid, 0, 8));
    }

    public function getPriceEurAttribute(): float
    {
        return $this->price_eur_cents / 100;
    }

    /** Un acquisto di KYCard in euro (carta, PayPal, bonifico) non concluso. */
    public function failedPaymentPayload(): ?array
    {
        if (! in_array($this->status, ['failed', 'cancelled', 'expired'], true)) {
            return null;
        }

        return [
            'outcome'         => $this->status === 'cancelled' ? \App\Models\FailedPaymentAttempt::OUTCOME_CANCELLED : \App\Models\FailedPaymentAttempt::OUTCOME_FAILED,
            'reason_code'     => 'checkout_non_concluso',
            'reason'          => $this->admin_notes,
            'channel'         => 'eur_kycard',
            'currency'        => 'EUR',
            'amount'          => $this->price_eur_cents,
            'from_account_id' => $this->account_id,
            'user_id'         => $this->user_id,
            'description'     => 'Acquisto KYCard',
            'context'         => ['payment_method' => $this->payment_method],
        ];
    }
}
