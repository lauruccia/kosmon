<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * L'ultima "fotografia" di un prodotto uscito in un file CSV (export) o
 * entrato da un file (import). Vedi ListingChangeTracker.
 *
 * @property int $id
 * @property int $listing_id
 * @property \Illuminate\Support\Carbon $exported_at
 * @property int $price_ky
 * @property int $ky_percentage
 * @property int|null $stock_quantity
 * @property string|null $variants_hash
 */
class ListingExportMark extends Model
{
    protected $fillable = [
        'listing_id', 'exported_at', 'price_ky', 'ky_percentage', 'stock_quantity', 'variants_hash',
    ];

    protected $casts = [
        'exported_at'    => 'datetime',
        'price_ky'       => 'integer',
        'ky_percentage'  => 'integer',
        'stock_quantity' => 'integer',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
