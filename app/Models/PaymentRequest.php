<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $token
 * @property int $to_account_id
 * @property int $amount
 * @property string|null $description
 * @property string|null $external_reference
 * @property string|null $return_url
 * @property string|null $cancel_url
 * @property string $status
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property int|null $transfer_id
 * @property int|null $from_account_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $kind
 * @property int|null $created_by_user_id
 * @property \Illuminate\Support\Carbon|null $reminder_24h_sent_at
 * @property \Illuminate\Support\Carbon|null $reminder_1h_sent_at
 * @property-read \App\Models\User|null $creator
 * @property-read \App\Models\Account|null $fromAccount
 * @property-read \App\Models\Account $toAccount
 * @property-read \App\Models\Transfer|null $transfer
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereCreatedByUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereFromAccountId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereKind($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest wherePaidAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereReminder1hSentAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereReminder24hSentAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereToAccountId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereTransferId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PaymentRequest whereUuid($value)
 * @mixin \Eloquent
 */
class PaymentRequest extends Model
{
    use \App\Models\Concerns\RecordsFailedPayment;

    protected $fillable = [
        'uuid',
        'token',
        'kind',
        'created_by_user_id',
        'to_account_id',
        'from_account_id',
        'amount',
        'description',
        'external_reference',
        'return_url',
        'cancel_url',
        'status',
        'expires_at',
        'paid_at',
        'transfer_id',
        'reminder_24h_sent_at',
        'reminder_1h_sent_at',
    ];

    protected $casts = [
        'expires_at'           => 'datetime',
        'paid_at'              => 'datetime',
        'reminder_24h_sent_at' => 'datetime',
        'reminder_1h_sent_at'  => 'datetime',
        'amount'               => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (PaymentRequest $model): void {
            $model->uuid  ??= (string) Str::uuid();
            $model->token ??= static::generateUniqueToken();
        });
    }

    // ─── Relazioni ────────────────────────────────────────────────────────────

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Un ordine di un'applicazione del circuito (oggi Kosmoshop) che l'utente
     * deve confermare a mano, perché il mandato non poteva addebitarlo da solo:
     * sopra il tetto, primo acquisto da quel venditore, mandato sospeso, saldo
     * insufficiente. Vedi `MandatePaymentRequest` e §5 del piano.
     *
     * Non è un tipo di pagamento diverso: stessa pagina, stessa scadenza,
     * stesso webhook delle richieste QR. Per questo `kind` cambiano due cose
     * soltanto — il movimento nasce come acquisto shop
     * (`portal_marketplace_order`, così cashback, commissioni e MLM restano
     * quelli di sempre) e a pagare può essere solo il proprietario del mandato.
     */
    public const KIND_KSHOP_ORDER = 'kshop_order';

    // ─── Helper ───────────────────────────────────────────────────────────────

    public function isLink(): bool
    {
        return $this->kind === 'link';
    }

    public function isKshopOrder(): bool
    {
        return $this->kind === self::KIND_KSHOP_ORDER;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && ! $this->isExpired();
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isExpired(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        return $this->status === 'pending' && $this->expires_at->isPast();
    }

    public function isClosed(): bool
    {
        return in_array($this->status, ['paid', 'expired', 'cancelled'], true);
    }

    /**
     * URL assoluto della pagina di conferma pagamento (hosted checkout).
     * Il cliente si autentica su questo dominio (2FA/passkey inclusi) e conferma l'importo.
     */
    public function payUrl(): string
    {
        return route('portal.pay-request.show', $this->token);
    }

    /**
     * Indirizzo di ritorno al negozio dopo il pagamento, con l'esito in coda
     * (kmoney_status, kmoney_pr_uuid, kmoney_transfer_uuid). Null se la
     * richiesta non ha un return_url o non e' pagata.
     */
    public function returnUrlAfterPayment(): ?string
    {
        if (! $this->return_url || ! $this->isPaid()) {
            return null;
        }

        $separator = str_contains($this->return_url, '?') ? '&' : '?';

        return $this->return_url . $separator . http_build_query(array_filter([
            'kmoney_status'        => 'paid',
            'kmoney_pr_uuid'       => $this->uuid,
            'kmoney_transfer_uuid' => $this->transfer?->uuid,
        ]));
    }

    public static function generateUniqueToken(): string
    {
        do {
            $token = Str::random(48);
        } while (static::query()->where('token', $token)->exists());

        return $token;
    }

    /**
     * Una richiesta (QR, link, codice, NFC, sonora) scaduta senza essere
     * saldata, o ritirata da chi l'aveva creata. `to_account_id` e' chi
     * doveva incassare; il pagatore c'e' solo se la richiesta era nominativa.
     */
    public function failedPaymentPayload(): ?array
    {
        $outcome = match ($this->status) {
            'expired'   => \App\Models\FailedPaymentAttempt::OUTCOME_EXPIRED,
            'cancelled' => \App\Models\FailedPaymentAttempt::OUTCOME_CANCELLED,
            default     => null,
        };

        if ($outcome === null) {
            return null;
        }

        return [
            'outcome'         => $outcome,
            'reason_code'     => $outcome === \App\Models\FailedPaymentAttempt::OUTCOME_EXPIRED ? 'non_saldata' : 'annullata',
            'channel'         => 'request_' . ($this->kind ?: 'qr_dynamic'),
            'amount'          => $this->amount,
            'from_account_id' => $this->from_account_id,
            'to_account_id'   => $this->to_account_id,
            'user_id'         => $this->created_by_user_id,
            'description'     => $this->description,
        ];
    }
}
