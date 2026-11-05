<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una opzione delle gift card modificata dall'admin. Vedi App\Services\GiftCards\GiftCardSettings. */
class GiftCardSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];
}
