<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una riga del carrello KYCard: un taglio e la sua quantita', sul conto.
 *
 * Il prezzo NON e' congelato qui: si legge dalla card al momento dell'ordine,
 * cosi' un prezzo o un bonus cambiati dall'admin valgono subito.
 *
 * @property int $id
 * @property int $account_id
 * @property int $user_id
 * @property int $ky_card_id
 * @property int $quantity
 */
class KyCartItem extends Model
{
    protected $fillable = ['account_id', 'user_id', 'ky_card_id', 'quantity'];

    public function kyCard(): BelongsTo  { return $this->belongsTo(KyCard::class); }
    public function account(): BelongsTo { return $this->belongsTo(Account::class); }
    public function user(): BelongsTo    { return $this->belongsTo(User::class); }
}
