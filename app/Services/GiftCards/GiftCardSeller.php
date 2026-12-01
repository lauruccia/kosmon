<?php

namespace App\Services\GiftCards;

use App\Models\Account;
use App\Models\Company;

/**
 * Il conto su cui incassa l'azienda che vende le gift card.
 *
 * Di norma e' il conto business principale. Un'eccezione sola, voluta: se
 * l'azienda e' quella delle gift card (GIFTCARD_SELLER_COMPANY_ID) e il suo
 * unico conto e' il conto di sistema (la cassa che emette i KY), incassa li':
 * i KY pagati dai clienti tornano a chi li ha emessi. Per qualsiasi altra
 * azienda il conto di sistema non vende mai.
 */
final class GiftCardSeller
{
    public static function contoIncasso(Company $azienda): ?Account
    {
        $principale = $azienda->primaryBusinessAccount();

        if ($principale) {
            return $principale;
        }

        $id = config('giftcards.seller_company_id');

        if (! $id || (int) $id !== (int) $azienda->id) {
            return null;
        }

        return $azienda->accounts()
            ->where('is_system_account', true)
            ->where('owner_type', 'company')
            ->whereNull('parent_account_id')
            ->first();
    }
}
