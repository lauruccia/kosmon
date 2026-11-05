<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Il codice consegnato al cliente. `code` e `pin` sono CIFRATI a riposo (cast
 * `encrypted`, chiave APP_KEY): chi legge il database senza la chiave dell'app
 * non vede nessun codice.
 *
 * Nascosti da toArray()/JSON, cosi' non finiscono per sbaglio in una risposta
 * API o in un log serializzato. Si leggono solo di proposito, come attributo.
 *
 * @property string $code
 * @property string|null $pin
 */
class GiftCardVoucher extends Model
{
    protected $fillable = [
        'gift_card_order_id', 'code', 'pin', 'url', 'expires_on', 'view_count', 'first_viewed_at',
    ];

    protected $hidden = ['code', 'pin', 'url'];

    protected $casts = [
        'code'            => 'encrypted',
        'pin'             => 'encrypted',
        'expires_on'      => 'date',
        'view_count'      => 'integer',
        'first_viewed_at' => 'datetime',
    ];

    public function giftCardOrder(): BelongsTo
    {
        return $this->belongsTo(GiftCardOrder::class, 'gift_card_order_id');
    }
}
