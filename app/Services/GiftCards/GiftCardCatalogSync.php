<?php

namespace App\Services\GiftCards;

use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\Listing;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Allinea la copia locale del catalogo con quella del fornitore.
 *
 * Le regole, in ordine di importanza:
 *
 *  1. Un prodotto NUOVO entra sempre in BOZZA. Niente compare nello shop senza
 *     l'approvazione di un admin (GiftCardPublisher).
 *  2. Un prodotto che esiste gia' aggiorna i dati commerciali (valore, costo,
 *     testi, IVA, prezzo in KY) ma MAI lo stato deciso dall'admin: una card
 *     pubblicata resta pubblicata, una in bozza resta in bozza.
 *  3. Un prodotto che sparisce dal catalogo diventa "non disponibile" e la sua
 *     scheda nello shop viene sospesa. Se ricompare torna in BOZZA, non
 *     pubblicato: lo riapprova un umano.
 *  4. Un catalogo VUOTO non cancella niente. Una risposta vuota di un
 *     fornitore e' molto piu' probabilmente un guasto che la scomparsa di tutta
 *     l'offerta, e sospendere ogni card per un guasto sarebbe peggio del guasto.
 *  5. Se il prezzo in KY di una card pubblicata cambia, si riallinea il prezzo
 *     della scheda: cliente e fornitore devono sempre vedere lo stesso numero.
 */
class GiftCardCatalogSync
{
    public function __construct(private readonly GiftCardPublisher $publisher)
    {
    }

    /**
     * @return array{created: int, updated: int, price_changed: int, unavailable: int, reactivated: int, repriced: int, total: int}
     *
     * @throws GiftCardDriverException  se il fornitore non risponde o non e' configurato
     * @throws RuntimeException         se il catalogo ricevuto e' vuoto ma ne avevamo uno
     */
    public function run(GiftCardDriver $driver): array
    {
        // L'ambiente si legge PRIMA di chiamare la rete: se chiavi e indirizzo
        // si contraddicono, si ferma qui.
        $ambiente = $driver->environment();
        $remoto   = $driver->catalog();

        $provider = GiftCardProvider::firstOrCreate(
            ['key' => $driver->key(), 'environment' => $ambiente],
            ['name' => $driver->label(), 'is_active' => true],
        );

        $esistenti = $provider->products()->get()->keyBy('external_code');

        if ($remoto === [] && $esistenti->isNotEmpty()) {
            throw new RuntimeException('Il fornitore ha restituito un catalogo vuoto: sincronizzazione annullata per non sospendere tutte le card per un probabile guasto.');
        }

        $esito = ['created' => 0, 'updated' => 0, 'price_changed' => 0, 'unavailable' => 0, 'reactivated' => 0, 'repriced' => 0, 'total' => count($remoto)];

        DB::transaction(function () use ($provider, $remoto, $esistenti, &$esito) {
            $visti = [];

            foreach ($remoto as $p) {
                $visti[$p->code] = true;

                $dati = [
                    'texts'              => $p->texts,
                    'country_language'   => $p->countryLanguage,
                    'value_is_variable'  => $p->isVariable,
                    'face_value_cents'   => $p->faceCents,
                    'cost_cents'         => $p->costCents,
                    'variable_min_cents' => $p->variableMinCents,
                    'variable_max_cents' => $p->variableMaxCents,
                    'margin_type'        => $p->marginType,
                    'reward_bp'          => $p->rewardBp,
                    'discount_bp'        => $p->discountBp,
                    'vat_type'           => $p->vatType,
                    'vat_rate_bp'        => $p->vatRateBp,
                    'barcode_type'       => $p->barcodeType,
                    'ky_price_cents'     => $p->isVariable ? null : GiftCardPricing::kyPriceCents((int) $p->faceCents),
                    'raw'                => $p->raw,
                    'synced_at'          => now(),
                ];

                $prodotto = $esistenti->get($p->code);

                if (! $prodotto) {
                    $prodotto = GiftCardProduct::create($dati + [
                        'provider_id'   => $provider->id,
                        'external_code' => $p->code,
                        'status'        => GiftCardProduct::STATUS_DRAFT,
                    ]);
                    $esito['created']++;

                    continue;
                }

                $cambioPrezzo = $prodotto->face_value_cents !== $dati['face_value_cents']
                    || $prodotto->cost_cents !== $dati['cost_cents']
                    || $prodotto->ky_price_cents !== $dati['ky_price_cents'];

                $prodotto->forceFill($dati);

                if ($prodotto->status === GiftCardProduct::STATUS_UNAVAILABLE) {
                    // Tornata nel catalogo: bozza, non pubblicata (regola 3).
                    $prodotto->status = GiftCardProduct::STATUS_DRAFT;
                    $esito['reactivated']++;
                }

                $prodotto->save();
                $esito['updated']++;

                if ($cambioPrezzo) {
                    $esito['price_changed']++;
                }

                if ($prodotto->status === GiftCardProduct::STATUS_PUBLISHED) {
                    // Taglio fisso: il prezzo segue il valore nominale. Importo
                    // variabile: la scheda segue il minimo del fornitore.
                    if ($this->publisher->repriceListing($prodotto)) {
                        $esito['repriced']++;
                    }
                }
            }

            foreach ($esistenti as $codice => $prodotto) {
                if (isset($visti[$codice]) || $prodotto->status === GiftCardProduct::STATUS_UNAVAILABLE) {
                    continue;
                }

                $prodotto->forceFill(['status' => GiftCardProduct::STATUS_UNAVAILABLE])->save();

                if ($prodotto->listing_id) {
                    Listing::query()->whereKey($prodotto->listing_id)->update(['status' => 'suspended']);
                }

                $esito['unavailable']++;
            }

            $provider->forceFill(['last_synced_at' => now()])->save();
        });

        return $esito;
    }
}
