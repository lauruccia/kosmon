<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Un acquisto presso il fornitore, legato all'ordine dello shop.
 *
 * `idempotency_key` e' la chiave mandata al fornitore: e' unica, quindi un
 * tentativo ripetuto non puo' creare un secondo acquisto ne' qui ne' li'.
 *
 * Gli stati e le regole che li muovono arrivano con il servizio d'acquisto
 * (fase 3): qui c'e' solo la struttura.
 *
 * @property int $id
 * @property string $uuid
 * @property string $status
 * @property string $idempotency_key
 */
class GiftCardOrder extends Model
{
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment'; // KY incassati, manca la quota in euro: il fornitore NON e' ancora stato chiamato

    public const STATUS_PENDING   = 'pending';    // creato, il fornitore non ha ancora risposto
    public const STATUS_RESERVED  = 'reserved';   // il fornitore lo ha preso in carico, voucher non pronto
    public const STATUS_COMPLETED = 'completed';  // voucher consegnato
    public const STATUS_FAILED    = 'failed';     // rifiutato, nessun voucher
    public const STATUS_REFUNDED  = 'refunded';   // KY restituiti al cliente

    protected $fillable = [
        'uuid', 'provider_id', 'product_id', 'order_id', 'idempotency_key', 'external_order_number',
        'status', 'amount_cents', 'cost_cents', 'ky_charged_cents',
        'attempts', 'last_attempt_at', 'last_error', 'completed_at', 'refunded_at', 'refund_transfer_id',
        'reward_earned_cents', 'reward_used_cents', 'margin_type', 'vat_type', 'vat_rate_bp',
        'eur_charged_cents', 'payment_expires_at',
    ];

    protected $casts = [
        'amount_cents'     => 'integer',
        'cost_cents'       => 'integer',
        'ky_charged_cents' => 'integer',
        'reward_earned_cents' => 'integer',
        'reward_used_cents'   => 'integer',
        'vat_rate_bp'         => 'integer',
        'attempts'         => 'integer',
        'last_attempt_at'  => 'datetime',
        'completed_at'     => 'datetime',
        'refunded_at'      => 'datetime',
        'eur_charged_cents' => 'integer',
        'payment_expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (GiftCardOrder $o): void {
            $o->uuid ??= (string) Str::uuid();
            $o->idempotency_key ??= (string) Str::uuid();
        });
    }

    /**
     * Quanto ci rende questa card, in centesimi di euro: lo sconto sul
     * valore nominale (nominale - costo) piu' i premi guadagnati. Con un
     * margine "sconto" i premi sono zero, con uno "premio" il costo e' pari
     * al nominale: la stessa formula vale per entrambi. Null finche' la card
     * non e' consegnata (costo non noto).
     */
    public function marginCents(): ?int
    {
        if ($this->status !== self::STATUS_COMPLETED || $this->cost_cents === null) {
            return null;
        }

        return ((int) $this->amount_cents - (int) $this->cost_cents) + (int) $this->reward_earned_cents;
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === self::STATUS_AWAITING_PAYMENT;
    }

    /** La quota in euro e' scaduta (e quindi l'ordine va chiuso)? */
    public function paymentIsDue(): bool
    {
        return $this->isAwaitingPayment() && $this->payment_expires_at !== null && $this->payment_expires_at->lte(now());
    }

    /** "ORD-000109-2" -> "ORD-000109": il gruppo di transazione del fornitore. */
    public function providerGroup(): ?string
    {
        $n = (string) $this->external_order_number;

        return preg_match('/^(.+)-\d+$/', $n, $m) === 1 ? $m[1] : ($n !== '' ? $n : null);
    }

    /** L'IVA contenuta nel valore nominale, se la card e' monouso (SPV); 0 altrimenti. */
    public function vatIncludedCents(): int
    {
        $bp = (int) $this->vat_rate_bp;

        return $bp > 0 ? (int) round((int) $this->amount_cents * $bp / (10000 + $bp)) : 0;
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(GiftCardProvider::class, 'provider_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(GiftCardProduct::class, 'product_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function voucher(): HasOne
    {
        return $this->hasOne(GiftCardVoucher::class, 'gift_card_order_id');
    }
}
