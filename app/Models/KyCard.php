<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string|null $description
 * @property int $price_eur_cents
 * @property string $bonus_type
 * @property int $ky_base_amount
 * @property numeric $bonus_value
 * @property float $mlm_points
 * @property int $mlm_points_duration_days
 * @property bool $is_active
 * @property string|null $stripe_price_id
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read string $bonus_label
 * @property-read int $ky_bonus
 * @property-read int $ky_total
 * @property-read float $price_eur
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\KyCardPurchase> $purchases
 * @property-read int|null $purchases_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard active()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereBonusType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereBonusValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereKyBaseAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard wherePriceEurCents($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereStripePriceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|KyCard whereUuid($value)
 * @mixin \Eloquent
 */
class KyCard extends Model
{
    /** Modalita' d'acquisto: ognuna puo' avere un bonus diverso (26/10/2026). */
    public const MODE_SINGLE       = 'single';
    public const MODE_RECURRING    = 'recurring';
    public const MODE_INSTALLMENTS = 'installments';

    protected $fillable = [
        'uuid', 'name', 'description',
        'price_eur_cents', 'bonus_type', 'ky_base_amount', 'bonus_value',
        'mlm_points', 'mlm_points_duration_days',
        'is_active', 'stripe_price_id', 'sort_order',
        'installments_enabled', 'installment_options', 'recurring_enabled',
        'single_bonus_value',
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        // 22/10/2026: la card si puo' pagare a rate e/o a rinnovo mensile.
        'installments_enabled' => 'boolean',
        'installment_options'  => 'array',
        'recurring_enabled'    => 'boolean',
        'bonus_value' => 'decimal:2',
        // 26/10/2026: % di KY in piu' per l'acquisto SINGOLO (NULL = vale `bonus_value`).
        'single_bonus_value' => 'decimal:2',
        // Punti MLM maturati dall'agente diretto all'acquisto della card
        // (2026-07-22): i tagli di ricarica sono le card reali.
        'mlm_points'  => 'float',
        'mlm_points_duration_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (KyCard $card) {
            if (empty($card->uuid)) {
                $card->uuid = (string) Str::uuid();
            }
        });
    }

    // ── Relazioni ──────────────────────────────────────────────────────────

    public function purchases(): HasMany
    {
        return $this->hasMany(KyCardPurchase::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(KyCardSubscription::class);
    }

    /**
     * Numeri di rate realmente offribili: quelli configurati che dividono
     * ESATTAMENTE sia il prezzo sia i KY (Stripe addebita sempre lo stesso
     * importo a ogni rata, quindi niente resti). Vuoto se le rate sono spente.
     *
     * @return list<int>
     */
    public function availableInstallmentOptions(): array
    {
        if (! $this->installments_enabled) {
            return [];
        }

        $options = [];
        foreach ((array) ($this->installment_options ?: [3, 6, 12]) as $n) {
            $n = (int) $n;
            if ($n >= 2 && $n <= 36
                && $this->price_eur_cents % $n === 0
                && $this->ky_total % $n === 0) {
                $options[] = $n;
            }
        }

        $options = array_values(array_unique($options));
        sort($options);

        return $options;
    }

    // ── Accessor calcolati ─────────────────────────────────────────────────

    /** Prezzo in euro (float) */
    public function getPriceEurAttribute(): float
    {
        return $this->price_eur_cents / 100;
    }

    /**
     * KY totali che il cliente riceve.
     * - fixed:      ky_base_amount + bonus_value (KY extra fissi)
     * - percentage: ky_base_amount + ky_base_amount * bonus_value / 100
     */
    public function getKyTotalAttribute(): int
    {
        if ($this->bonus_type === 'fixed') {
            return (int) ($this->ky_base_amount + $this->bonus_value);
        }
        // percentage
        return (int) round($this->ky_base_amount * (1 + $this->bonus_value / 100));
    }

    /**
     * KY che il cliente riceve PER MODALITA' D'ACQUISTO (26/10/2026).
     *
     * - singolo:            base + `single_bonus_value` % (se l'admin l'ha
     *                       impostato; altrimenti vale il bonus di sempre);
     * - rinnovo mensile e rate: il bonus di sempre (`bonus_value`), cioe'
     *                       `ky_total`. Invariato: gli abbonamenti partiti
     *                       prima di oggi non cambiano di una virgola.
     *
     * Il prezzo in euro NON dipende dalla modalita': la card da 120 € costa
     * sempre 120 €, cambiano solo i KY che arrivano.
     */
    public function kyTotalFor(string $mode): int
    {
        if ($mode === self::MODE_SINGLE && $this->single_bonus_value !== null) {
            return (int) round($this->ky_base_amount * (1 + (float) $this->single_bonus_value / 100));
        }

        return $this->ky_total;
    }

    /** KY di bonus (totale - base) per modalita'. */
    public function kyBonusFor(string $mode): int
    {
        return $this->kyTotalFor($mode) - (int) $this->ky_base_amount;
    }

    /** Percentuale di bonus effettiva per modalita' (es. 10.0), 0 se la card ha un bonus fisso a 0. */
    public function bonusPercentFor(string $mode): float
    {
        if ($this->ky_base_amount <= 0) {
            return 0.0;
        }

        return round($this->kyBonusFor($mode) / $this->ky_base_amount * 100, 2);
    }

    /** Etichetta del bonus per modalita', es. "+10%". */
    public function bonusLabelFor(string $mode): string
    {
        $pct = $this->bonusPercentFor($mode);

        return '+' . rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',') . '%';
    }

    /** KY bonus (differenza tra totale e base) */
    public function getKyBonusAttribute(): int
    {
        return $this->ky_total - (int) $this->ky_base_amount;
    }

    /**
     * Etichetta bonus leggibile, es. "+30,00 KY" o "+25%".
     *
     * 09/09/2026: il ramo "fixed" faceva number_format($this->ky_bonus, 0) su
     * un valore che e' in CENTESIMI di KY, come tutti gli importi del
     * circuito: un bonus di 30,00 KY finiva sull'etichetta come "+3.000 KY".
     * Latente finche' tutte le card sono a percentuale, ma appena se ne crea
     * una a bonus fisso dal backoffice il cliente legge un numero cento volte
     * piu' grande di quello che riceve. Adesso passa da ky_format(), come
     * ovunque nel resto del portale.
     */
    public function getBonusLabelAttribute(): string
    {
        if ($this->bonus_type === 'percentage') {
            return '+' . rtrim(rtrim(number_format((float)$this->bonus_value, 2), '0'), '.') . '%';
        }
        return '+' . ky_format($this->ky_bonus) . ' KY';
    }

    /**
     * Scope card attive, ordinate DAL TAGLIO PIU' PICCOLO AL PIU' GRANDE.
     *
     * 09/09/2026: prima l'ordine era `sort_order` e poi il prezzo. Con tutte
     * le card a sort_order 0 tranne KyCard50 — aggiunta dopo, e finita con un
     * sort_order piu' alto — il taglio da 50 € compariva ULTIMO, dopo quello
     * da 7.200 €: un listino che parte dal prezzo piu' alto e finisce col piu'
     * basso. In un catalogo di ricariche l'ordine per importo e' l'unico che
     * il cliente si aspetta, quindi qui comanda il prezzo.
     *
     * NB: `sort_order` resta e continua a governare l'elenco del backoffice
     * (AdminKyCardController). Se un giorno serve un ordine scelto a mano
     * anche lato cliente, si rimette `orderBy('sort_order')` davanti.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('price_eur_cents');
    }
}
