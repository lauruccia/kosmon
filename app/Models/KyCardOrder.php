<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Un pagamento per N KYCard (acquisto singolo, dal carrello).
 *
 * Le card dell'ordine sono righe di ky_card_purchases (una per card, anche
 * quando la quantita' e' 2: ognuna ha il suo accredito idempotente e i suoi
 * punti MLM). Il pagamento — sessione Stripe, ordine PayPal, bonifico — sta
 * QUI, sul totale. L'accredito invece e' sempre per singola card.
 *
 * @property int $id
 * @property string $uuid
 * @property int $account_id
 * @property int $user_id
 * @property string $payment_method
 * @property string $status
 * @property int $total_eur_cents
 * @property int $total_ky
 * @property int $items_count
 * @property string|null $stripe_checkout_session_id
 * @property string|null $stripe_payment_intent_id
 * @property string|null $paypal_order_id
 * @property string|null $admin_notes
 * @property int|null $confirmed_by
 * @property \Illuminate\Support\Carbon|null $completed_at
 */
class KyCardOrder extends Model
{
    protected $fillable = [
        'uuid', 'account_id', 'user_id', 'payment_method', 'status',
        'total_eur_cents', 'total_ky', 'items_count',
        'stripe_checkout_session_id', 'stripe_payment_intent_id', 'paypal_order_id',
        'admin_notes', 'confirmed_by', 'completed_at',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (KyCardOrder $o): void {
            if (empty($o->uuid)) {
                $o->uuid = (string) Str::uuid();
            }
        });
    }

    public function account(): BelongsTo   { return $this->belongsTo(Account::class); }
    public function user(): BelongsTo      { return $this->belongsTo(User::class); }
    public function purchases(): HasMany   { return $this->hasMany(KyCardPurchase::class, 'ky_card_order_id'); }

    public function isCompleted(): bool { return $this->status === 'completed'; }
    public function isRefunded(): bool  { return $this->status === 'refunded'; }
    public function isFailed(): bool    { return $this->status === 'failed'; }

    /** Bonifico che aspetta una decisione dell'admin. */
    public function isAwaitingBankTransfer(): bool
    {
        return $this->payment_method === 'bank_transfer'
            && in_array($this->status, ['pending_bank_transfer', 'pending'], true);
    }

    public function getTotalEurAttribute(): float
    {
        return $this->total_eur_cents / 100;
    }

    /** Causale del bonifico. */
    public function getBankTransferReferenceAttribute(): string
    {
        return 'KYO-' . strtoupper(substr($this->uuid, 0, 8));
    }
}
