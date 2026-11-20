<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un fornitore di gift card IN UN AMBIENTE (sandbox o live).
 *
 * Sandbox e produzione sono due righe diverse: un prodotto importato con le
 * chiavi di prova appartiene alla riga "sandbox" e non puo' mai essere venduto
 * quando il server gira con le chiavi vere (lo controlla GiftCardPublisher).
 *
 * @property int $id
 * @property string $key
 * @property string $environment
 * @property string $name
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $last_synced_at
 * @property int|null $last_balance_cents
 * @property \Illuminate\Support\Carbon|null $last_balance_checked_at
 */
class GiftCardProvider extends Model
{
    public const ENV_SANDBOX = 'sandbox';
    public const ENV_LIVE    = 'live';

    protected $fillable = [
        'key', 'environment', 'name', 'is_active',
        'last_synced_at', 'last_balance_cents', 'last_balance_checked_at',
        'last_reward_balance_cents', 'last_euro_reserved_cents', 'plan', 'last_reconciled_at',
    ];

    protected $casts = [
        'is_active'               => 'boolean',
        'last_synced_at'          => 'datetime',
        'last_balance_cents'      => 'integer',
        'last_balance_checked_at' => 'datetime',
        'last_reward_balance_cents' => 'integer',
        'last_euro_reserved_cents'  => 'integer',
        'last_reconciled_at'        => 'datetime',
    ];

    /** Ricorda l'ultima lettura del saldo (euro, premi, riservato, piano). */
    public function rememberBalance(\App\Services\GiftCards\ProviderBalance $b): void
    {
        $this->forceFill([
            'last_balance_cents'        => $b->euroAvailableCents,
            'last_euro_reserved_cents'  => $b->euroReservedCents,
            'last_reward_balance_cents' => $b->rewardAvailableCents,
            'plan'                      => $b->plan !== null ? mb_substr($b->plan, 0, 30) : $this->plan,
            'last_balance_checked_at'   => now(),
        ])->save();
    }

    /**
     * L'ultimo saldo in euro noto, ma solo se e' abbastanza recente. Serve a
     * non chiamare `GET /balance` del fornitore a ogni acquisto e a ogni
     * apertura del pannello (richiesta di Shoppy Code: chiamate al minimo).
     * Se e' troppo vecchio o non c'e' mai stato, torna null e chi chiama
     * legge dal vivo.
     */
    public function freshBalanceCents(int $maxAgeMinutes = 200): ?int
    {
        if ($this->last_balance_cents === null || ! $this->last_balance_checked_at) {
            return null;
        }

        return $this->last_balance_checked_at->gte(now()->subMinutes($maxAgeMinutes))
            ? (int) $this->last_balance_cents
            : null;
    }

    public function products(): HasMany
    {
        return $this->hasMany(GiftCardProduct::class, 'provider_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(GiftCardOrder::class, 'provider_id');
    }
}
