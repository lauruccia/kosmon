<?php

namespace App\Services\ListingCsv;

use App\Models\Listing;
use App\Models\ListingExportMark;

/**
 * Quali prodotti sono cambiati dopo l'ultimo export/import.
 *
 * Non sincronizza niente: confronta prezzo, giacenza e percentuale KY di
 * adesso con la "fotografia" salvata l'ultima volta che il prodotto e' uscito
 * in un file. Anche una vendita che scala la giacenza conta come modifica,
 * ed e' giusto: e' esattamente il numero che sugli altri portali va aggiornato.
 */
final class ListingChangeTracker
{
    /** I valori di adesso, nella stessa forma della riga salvata. */
    public static function snapshot(Listing $listing): array
    {
        $listing->loadMissing('variants');

        $attive = $listing->variants->where('is_active', true)->sortBy('id')->values();
        $variabile = $listing->has_variants && $attive->isNotEmpty();

        $stock = $variabile
            ? ($attive->contains(fn ($v) => $v->stock_quantity === null) ? null : (int) $attive->sum('stock_quantity'))
            : $listing->stock_quantity;

        return [
            'price_ky'       => (int) $listing->price_ky,
            'ky_percentage'  => (int) $listing->ky_percentage,
            'stock_quantity' => $stock === null ? null : (int) $stock,
            'variants_hash'  => $variabile
                ? sha1(json_encode($attive->map(fn ($v) => [$v->uuid, (int) $v->price_delta_ky, $v->stock_quantity])->all()))
                : null,
        ];
    }

    /** Registra che il prodotto, cosi' com'e' adesso, e' uscito (o entrato) in un file. */
    public static function mark(Listing $listing): void
    {
        ListingExportMark::updateOrCreate(
            ['listing_id' => $listing->id],
            self::snapshot($listing) + ['exported_at' => now()],
        );
    }

    /**
     * Cosa e' cambiato rispetto all'ultima volta. Array vuoto = niente da
     * riallineare. Senza fotografia il prodotto non e' mai uscito in un file.
     *
     * @return list<string>
     */
    public static function changes(Listing $listing, ?ListingExportMark $mark): array
    {
        if ($mark === null) {
            return ['Mai esportato'];
        }

        $now = self::snapshot($listing);
        $out = [];

        if ($now['price_ky'] !== (int) $mark->price_ky) {
            $out[] = 'Prezzo ' . self::ky($mark->price_ky) . ' → ' . self::ky($now['price_ky']);
        }

        if ($now['stock_quantity'] !== ($mark->stock_quantity === null ? null : (int) $mark->stock_quantity)) {
            $out[] = 'Giacenza ' . self::stock($mark->stock_quantity) . ' → ' . self::stock($now['stock_quantity']);
        }

        if ($now['ky_percentage'] !== (int) $mark->ky_percentage) {
            $out[] = 'Percentuale KY ' . $mark->ky_percentage . '% → ' . $now['ky_percentage'] . '%';
        }

        if ($now['variants_hash'] !== $mark->variants_hash) {
            $out[] = 'Varianti: prezzi o giacenze cambiati';
        }

        return $out;
    }

    private static function ky(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' KY';
    }

    private static function stock(?int $qty): string
    {
        return $qty === null ? 'illimitata' : (string) $qty;
    }
}
