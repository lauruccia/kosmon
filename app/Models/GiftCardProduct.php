<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Copia locale di un prodotto del catalogo di un fornitore.
 *
 * Importi in CENTESIMI interi, percentuali in punti base. `ky_price_cents` e'
 * il prezzo di vendita in centesimi di KY (vedi GiftCardPricing): e' l'unico
 * prezzo che vede il cliente.
 *
 * @property int $id
 * @property string $uuid
 * @property int $provider_id
 * @property string $external_code
 * @property array<string, array<string, ?string>> $texts
 * @property bool $value_is_variable
 * @property int|null $face_value_cents
 * @property int|null $cost_cents
 * @property int|null $variable_min_cents
 * @property int|null $variable_max_cents
 * @property int|null $ky_price_cents
 * @property string $status
 * @property int|null $listing_id
 */
class GiftCardProduct extends Model
{
    /** Importato, non ancora approvato: NON compare nello shop. */
    public const STATUS_DRAFT = 'draft';
    /** Approvato: ha una scheda nello shop. */
    public const STATUS_PUBLISHED = 'published';
    /** Sparito dal catalogo del fornitore: non si puo' piu' comprare. */
    public const STATUS_UNAVAILABLE = 'unavailable';

    protected $fillable = [
        'uuid', 'provider_id', 'external_code', 'texts', 'country_language',
        'value_is_variable', 'face_value_cents', 'cost_cents',
        'variable_min_cents', 'variable_max_cents',
        'margin_type', 'reward_bp', 'discount_bp', 'vat_type', 'vat_rate_bp', 'barcode_type',
        'ky_price_cents', 'status', 'listing_id', 'raw', 'synced_at',
    ];

    protected $casts = [
        'texts'              => 'array',
        'raw'                => 'array',
        'value_is_variable'  => 'boolean',
        'face_value_cents'   => 'integer',
        'cost_cents'         => 'integer',
        'variable_min_cents' => 'integer',
        'variable_max_cents' => 'integer',
        'reward_bp'          => 'integer',
        'discount_bp'        => 'integer',
        'vat_rate_bp'        => 'integer',
        'ky_price_cents'     => 'integer',
        'synced_at'          => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (GiftCardProduct $p): void {
            $p->uuid ??= (string) Str::uuid();
        });
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(GiftCardProvider::class, 'provider_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /** Il nome nella lingua chiesta, con ricaduta su italiano e poi sulla prima lingua. */
    public function name(string $lang = 'it'): string
    {
        return $this->testo('name', $lang) ?? $this->external_code;
    }

    public function description(string $lang = 'it'): ?string
    {
        return $this->testo('description', $lang);
    }

    public function terms(string $lang = 'it'): ?string
    {
        return $this->testo('terms', $lang);
    }

    public function imageUrl(string $lang = 'it'): ?string
    {
        return $this->testo('image', $lang);
    }

    private function testo(string $campo, string $lang): ?string
    {
        $testi = $this->texts ?? [];

        foreach ([$lang, 'it'] as $l) {
            if (! empty($testi[$l][$campo])) {
                return (string) $testi[$l][$campo];
            }
        }

        foreach ($testi as $t) {
            if (! empty($t[$campo])) {
                return (string) $t[$campo];
            }
        }

        return null;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }
}
