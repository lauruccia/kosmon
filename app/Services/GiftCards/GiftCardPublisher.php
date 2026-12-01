<?php

namespace App\Services\GiftCards;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\ImageResizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Porta una card del catalogo nello shop (e la toglie).
 *
 * Il catalogo del fornitore entra SEMPRE in bozza (GiftCardCatalogSync): una
 * card compare nello shop solo quando un admin la approva qui. Approvare crea
 * (o riattiva) un prodotto normale dello shop, intestato a Knm srl, 100% KY,
 * senza spedizione, con `external_source = giftcard` — il segno con cui il
 * resto del sistema lo riconosce e impedisce di comprarlo da strade diverse
 * da quella delle card (guardia in OrderService, fase 3).
 *
 * Questo servizio NON muove denaro e NON compra niente dal fornitore.
 */
class GiftCardPublisher
{
    public const EXTERNAL_SOURCE = 'giftcard';

    public function __construct(private readonly GiftCardDrivers $drivers)
    {
    }

    /**
     * @throws RuntimeException con un messaggio gia' pronto per l'admin
     */
    public function publish(GiftCardProduct $product, User $admin, ?string $categorySlug = null): Listing
    {
        $product->loadMissing('provider');
        $provider = $product->provider;

        if (! $provider->is_active) {
            throw new RuntimeException('Il fornitore "' . $provider->name . '" è spento: riaccendilo prima di pubblicare le sue card.');
        }

        // Il prodotto deve venire dallo STESSO ambiente con cui il server sta
        // girando adesso. Una card importata con le chiavi di prova e
        // pubblicata dopo il passaggio alla produzione sarebbe una card che
        // il fornitore non conosce: il cliente pagherebbe e l'ordine fallirebbe.
        $ambienteAttuale = $this->drivers->driver($provider->key)->environment();
        if ($ambienteAttuale !== $provider->environment) {
            throw new RuntimeException(
                'Questa card è stata importata in ambiente "' . $provider->environment
                . '" ma il server gira in "' . $ambienteAttuale . '": rilancia la sincronizzazione del catalogo.'
            );
        }

        if ($product->status === GiftCardProduct::STATUS_UNAVAILABLE) {
            throw new RuntimeException('Questa card non è più nel catalogo del fornitore.');
        }

        // Una card a importo variabile non ha un prezzo: la scheda mostra "da"
        // il prezzo dell'importo minimo, e il cliente sceglie l'importo.
        if ($product->value_is_variable) {
            if ((int) $product->variable_min_cents <= 0
                || (int) $product->variable_max_cents < GiftCardPricing::effectiveMinCents((int) $product->variable_min_cents)) {
                throw new RuntimeException('Il fornitore ha indicato un intervallo di importi non valido per questa card.');
            }
        }

        $prezzo = $this->prezzoScheda($product);
        if ($prezzo < (int) config('kmoney.shop.min_price_ky', 100)) {
            throw new RuntimeException('Il prezzo in KY di questa card è troppo basso per lo shop: controlla il rapporto KY/EUR in config/giftcards.php.');
        }

        $azienda = $this->venditore();
        $categoria = $this->categoria($categorySlug);
        $pct = $product->kyPercentage();

        // Una card con quota in euro si vende solo se quella quota si puo'
        // incassare: meglio dirlo qui, a chi pubblica, che al cliente in cassa.
        if ($pct < 100) {
            $this->assertQuotaIncassabile($azienda, $prezzo, $pct);
        }

        return DB::transaction(function () use ($product, $admin, $azienda, $categoria, $prezzo, $pct) {
            $descrizione = trim((string) $product->description()) !== ''
                ? (string) $product->description()
                : $product->name();

            if ($condizioni = $product->terms()) {
                $descrizione .= "\n\nCondizioni d'uso: " . $condizioni;
            }

            $campi = [
                'company_id'            => $azienda->id,
                'title'                 => $product->name(),
                'description'           => $descrizione,
                'category'              => $categoria,
                'subcategory'           => null,
                'price_ky'              => $prezzo,
                'ky_percentage'         => $pct,
                'desired_ky_percentage' => $pct,
                'stock_quantity'        => null,
                'has_variants'          => false,
                'status'                => 'active',
                'delivery_type'         => Listing::DELIVERY_TYPE_SERVIZIO,
                'delivery_note'         => 'Il codice compare nel tuo ordine appena pagato.',
                'external_source'       => self::EXTERNAL_SOURCE,
                'external_ref'          => $product->uuid,
            ];

            $listing = $product->listing_id ? Listing::query()->lockForUpdate()->find($product->listing_id) : null;

            if ($listing) {
                $listing->forceFill($campi)->save();
            } else {
                $listing = Listing::create($campi + ['created_by_user_id' => $admin->id]);
            }

            if (empty($listing->images)) {
                $immagine = $this->importaImmagine($product, $listing);
                if ($immagine) {
                    $listing->forceFill(['images' => [$immagine]])->save();
                }
            }

            $product->forceFill([
                'status'     => GiftCardProduct::STATUS_PUBLISHED,
                'listing_id' => $listing->id,
            ])->save();

            AuditLog::create([
                'actor_user_id'  => $admin->id,
                'event'          => 'giftcard.product_published',
                'auditable_type' => GiftCardProduct::class,
                'auditable_id'   => $product->id,
                'context'        => [
                    'external_code' => $product->external_code,
                    'listing_id'    => $listing->id,
                    'ky_price'      => $prezzo,
                    'environment'   => $product->provider->environment,
                ],
            ]);

            return $listing;
        });
    }

    /**
     * Stripe attivo e configurato per l'azienda venditrice, e quota in euro
     * non sotto il minimo accettato dal gateway.
     *
     * @throws RuntimeException
     */
    public function assertQuotaIncassabile(Company $azienda, int $prezzoKy, int $pct): void
    {
        $stripe = PaymentGateway::query()
            ->where('company_id', $azienda->id)
            ->where('provider', PaymentGateway::PROVIDER_STRIPE)
            ->active()
            ->get()
            ->first(fn ($g) => $g->is_configured);

        if (! $stripe) {
            throw new RuntimeException('Per vendere una card con una parte in euro serve Stripe attivo e configurato sull\'azienda venditrice (/azienda/pagamenti).');
        }

        $quota = $prezzoKy - (int) round($prezzoKy * $pct / 100);
        $minimo = (int) config('kmoney.shop.min_euro_quota', 50);

        if ($quota > 0 && $minimo > 0 && $quota < $minimo) {
            throw new RuntimeException('Con questa percentuale la quota in euro è troppo bassa per essere incassata con la carta (minimo '.number_format($minimo / 100, 2, ',', '.').' €).');
        }
    }

    /** Toglie la card dalla vetrina: la scheda resta (sospesa), il prodotto torna bozza. */
    public function unpublish(GiftCardProduct $product, ?User $admin = null): void
    {
        DB::transaction(function () use ($product, $admin) {
            if ($product->listing_id) {
                Listing::query()->whereKey($product->listing_id)->update(['status' => 'suspended']);
            }

            if ($product->status === GiftCardProduct::STATUS_PUBLISHED) {
                $product->forceFill(['status' => GiftCardProduct::STATUS_DRAFT])->save();
            }

            AuditLog::create([
                'actor_user_id'  => $admin?->id,
                'event'          => 'giftcard.product_unpublished',
                'auditable_type' => GiftCardProduct::class,
                'auditable_id'   => $product->id,
                'context'        => ['external_code' => $product->external_code, 'listing_id' => $product->listing_id],
            ]);
        });
    }

    /**
     * Riallinea il prezzo della scheda a quello del prodotto. Torna true se
     * l'ha cambiato. Usato dalla sincronizzazione quando il valore nominale
     * di una card cambia presso il fornitore.
     */
    public function repriceListing(GiftCardProduct $product): bool
    {
        if (! $product->listing_id) {
            return false;
        }

        $prezzo = $this->prezzoScheda($product);

        if ($prezzo <= 0) {
            return false;
        }

        $cambiate = Listing::query()
            ->whereKey($product->listing_id)
            ->where('price_ky', '!=', $prezzo)
            ->update(['price_ky' => $prezzo]);

        return $cambiate > 0;
    }

    /**
     * Il prezzo scritto sulla scheda: quello della card, o per le card a
     * importo variabile quello dell'importo minimo (e' il "da ..." della
     * vetrina; l'addebito vero lo decide l'importo scelto).
     */
    private function prezzoScheda(GiftCardProduct $product): int
    {
        if ($product->value_is_variable) {
            return $product->variable_min_cents ? GiftCardPricing::kyPriceCents(GiftCardPricing::effectiveMinCents((int) $product->variable_min_cents)) : 0;
        }

        return (int) $product->ky_price_cents;
    }

    // ── Pezzi interni ────────────────────────────────────────────────────

    private function venditore(): Company
    {
        $id = config('giftcards.seller_company_id');

        if (! $id) {
            throw new RuntimeException('Manca GIFTCARD_SELLER_COMPANY_ID nel .env: dì al sistema quale azienda (Knm srl) vende le card.');
        }

        $azienda = Company::find($id);

        if (! $azienda) {
            throw new RuntimeException("L'azienda venditrice delle card (id {$id}) non esiste.");
        }

        if (! GiftCardSeller::contoIncasso($azienda)) {
            throw new RuntimeException('L\'azienda venditrice non ha un conto business principale: non potrebbe incassare.');
        }

        return $azienda;
    }

    private function categoria(?string $slug): string
    {
        $slug = $slug ?: config('giftcards.category_slug');

        if (! $slug) {
            throw new RuntimeException('Scegli la categoria dello shop in cui mettere la card.');
        }

        $esiste = ListingCategory::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->exists();

        if (! $esiste) {
            throw new RuntimeException("La categoria \"{$slug}\" non esiste o è spenta.");
        }

        return $slug;
    }

    /**
     * Scarica l'immagine del fornitore una volta sola e la serve dal nostro
     * disco. Mai fatale: senza immagine la card si pubblica lo stesso.
     */
    private function importaImmagine(GiftCardProduct $product, Listing $listing): ?string
    {
        $url = $product->imageUrl();

        if (! $url) {
            return null;
        }

        $parti = parse_url($url);
        $host  = strtolower((string) ($parti['host'] ?? ''));

        if (($parti['scheme'] ?? '') !== 'https' || ! in_array($host, (array) config('giftcards.image_hosts', []), true)) {
            Log::info('Gift card: immagine non scaricata, host non ammesso', ['host' => $host, 'product' => $product->external_code]);

            return null;
        }

        try {
            $risposta = Http::timeout(15)->get($url);
        } catch (\Throwable $e) {
            Log::warning('Gift card: download immagine fallito', ['product' => $product->external_code]);

            return null;
        }

        $corpo = $risposta->successful() ? $risposta->body() : '';
        $max   = (int) config('giftcards.image_max_bytes', 3 * 1024 * 1024);

        if ($corpo === '' || strlen($corpo) > $max) {
            return null;
        }

        $info = @getimagesizefromstring($corpo);
        $estensioni = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

        if (! $info || ! isset($estensioni[$info[2]])) {
            return null;
        }

        $path = "listings/{$listing->uuid}/giftcard." . $estensioni[$info[2]];
        Storage::disk('public')->put($path, $corpo);

        try {
            app(ImageResizer::class)->generaTutte($path);
        } catch (\Throwable $e) {
            // Le miniature sono un di piu': se mancano si mostra l'originale.
        }

        return $path;
    }
}
