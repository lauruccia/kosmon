<?php

namespace App\Services\ListingCsv;

use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingCategory;

/**
 * Esporta i prodotti di un'azienda nel formato CSV di WooCommerce.
 *
 * Lo stesso file si importa in WooCommerce (Prodotti > Importa) e in ksm. La
 * percentuale pagabile in KY esce nella colonna `Meta: _kmoney_ky_percentage`:
 * e' la meta che il plugin KMoney di WooCommerce legge gia' sul prodotto, e che
 * l'importer di WooCommerce salva da sola.
 *
 * Il prezzo e' il prezzo BASE (1 KY = 1 EUR): le offerte della settimana sono
 * temporanee e non escono. Un prodotto variabile esce come in WooCommerce: una
 * riga `variable` e una riga `variation` per ogni combinazione, col prezzo
 * pieno (base + differenza).
 */
final class WooCommerceExporter
{
    public const META_PERCENT  = 'Meta: _kmoney_ky_percentage';
    public const META_UUID     = 'Meta: _kmoney_uuid';
    public const META_DELIVERY = 'Meta: _kmoney_delivery_type';
    public const META_SHIPPING = 'Meta: _kmoney_shipping_cost';

    /** Quanti attributi (colonne "Attribute N ...") al massimo per prodotto. */
    private const MAX_ATTRIBUTES = 3;

    /** @var array<string, string>|null */
    private ?array $categoryNames = null;

    /**
     * @param  ?Company  $company  null = tutte le aziende (solo backoffice)
     * @param  bool  $onlyChanged  solo i prodotti mai esportati o cambiati dall'ultima volta
     * @param  ?string  $category  slug della categoria (di primo livello) a cui limitare il file
     * @param  ?list<int>  $ids  solo questi prodotti (selezione manuale dall'elenco)
     * @return array{rows: list<array<string,string>>, listings: list<Listing>}
     */
    public function build(?Company $company, bool $onlyChanged = false, ?string $category = null, ?array $ids = null): array
    {
        $listings = Listing::query()
            ->when($company, fn ($q) => $q->where('company_id', $company->id))
            ->when(filled($category), fn ($q) => $q->where('category', $category))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->where(fn ($q) => $q->whereNull('external_source')->orWhere('external_source', '!=', 'giftcard'))
            ->with(['variants.values.attribute', 'exportMark'])
            ->orderBy('id')
            ->get();

        if ($onlyChanged) {
            $listings = $listings->filter(fn (Listing $l) => ListingChangeTracker::changes($l, $l->exportMark) !== []);
        }

        $rows = [];
        foreach ($listings as $listing) {
            foreach ($this->rowsFor($listing) as $row) {
                $rows[] = $row;
            }
        }

        return ['rows' => $rows, 'listings' => $listings->values()->all()];
    }

    /** @return list<string> */
    public function headers(): array
    {
        $h = [
            'ID', 'Type', 'SKU', 'Name', 'Published', 'Is featured?', 'Visibility in catalog',
            'Short description', 'Description', 'Tax status', 'In stock?', 'Stock',
            'Backorders allowed?', 'Sold individually?', 'Allow customer reviews?',
            'Regular price', 'Categories', 'Images', 'Parent',
        ];

        for ($i = 1; $i <= self::MAX_ATTRIBUTES; $i++) {
            array_push($h, "Attribute {$i} name", "Attribute {$i} value(s)", "Attribute {$i} visible", "Attribute {$i} global");
        }

        return array_merge($h, [self::META_PERCENT, self::META_UUID, self::META_DELIVERY, self::META_SHIPPING]);
    }

    /** Scrive il CSV (UTF-8 con BOM, virgola) e ritorna il numero di righe. */
    public function write($stream, array $rows): int
    {
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $this->headers());

        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn (string $h) => $row[$h] ?? '', $this->headers()));
        }

        return count($rows);
    }

    /** SKU stabile: quello importato, altrimenti uno ricavato dall'UUID. */
    public static function skuFor(Listing $listing): string
    {
        if ($listing->external_source === 'woocommerce' && filled($listing->external_ref)) {
            return (string) $listing->external_ref;
        }

        return 'KM-' . strtoupper(substr(str_replace('-', '', $listing->uuid), 0, 8));
    }

    /** @return list<array<string,string>> */
    private function rowsFor(Listing $listing): array
    {
        $sku = self::skuFor($listing);
        $attive = $listing->variants->where('is_active', true)->sortBy('id')->values();
        $variabile = $listing->has_variants && $attive->isNotEmpty();

        $base = [
            'ID'                      => '',
            'Type'                    => $variabile ? 'variable' : 'simple',
            'SKU'                     => $sku,
            'Name'                    => $listing->title,
            'Published'               => match ($listing->status) { 'active' => '1', default => '0' },
            'Is featured?'            => $listing->featured ? '1' : '0',
            'Visibility in catalog'   => 'visible',
            'Short description'       => '',
            'Description'             => (string) $listing->description,
            'Tax status'              => 'taxable',
            'Backorders allowed?'     => '0',
            'Sold individually?'      => '0',
            'Allow customer reviews?' => '1',
            'Categories'              => $this->categoryPath($listing),
            'Images'                  => implode(', ', array_map([$this, 'absoluteUrl'], $listing->image_urls)),
            self::META_PERCENT        => (string) $listing->ky_percentage,
            self::META_UUID           => $listing->uuid,
            self::META_DELIVERY       => (string) $listing->delivery_type,
            self::META_SHIPPING       => $listing->shipping_cost !== null ? $this->decimal((int) $listing->shipping_cost) : '',
        ];

        if (! $variabile) {
            $qty = $listing->stock_quantity;

            return [$base + [
                'In stock?'     => ($qty === null || $qty > 0) ? '1' : '0',
                'Stock'         => $qty === null ? '' : (string) $qty,
                'Regular price' => $this->decimal((int) $listing->price_ky),
            ]];
        }

        // Attributi del prodotto: nome => valori nell'ordine in cui compaiono.
        $attributi = [];
        foreach ($attive as $variante) {
            foreach ($variante->values->sortBy(fn ($v) => [$v->attribute?->sort_order ?? 0, $v->attribute?->id ?? 0]) as $valore) {
                $nome = $valore->attribute?->name ?? '';
                $attributi[$nome][$valore->value] = true;
            }
        }
        $attributi = array_slice($attributi, 0, self::MAX_ATTRIBUTES, true);

        $totale = $attive->contains(fn ($v) => $v->stock_quantity === null) ? null : (int) $attive->sum('stock_quantity');

        $parent = $base + [
            'In stock?'     => ($totale === null || $totale > 0) ? '1' : '0',
            'Stock'         => '',
            'Regular price' => '',
        ];
        $i = 1;
        foreach ($attributi as $nome => $valori) {
            $parent["Attribute {$i} name"] = $nome;
            $parent["Attribute {$i} value(s)"] = implode(', ', array_keys($valori));
            $parent["Attribute {$i} visible"] = '1';
            $parent["Attribute {$i} global"] = '0';
            $i++;
        }

        $rows = [$parent];

        foreach ($attive as $n => $variante) {
            $row = [
                'ID'                  => '',
                'Type'                => 'variation',
                'SKU'                 => filled($variante->sku) ? (string) $variante->sku : $sku . '-' . ($n + 1),
                'Name'                => $listing->title,
                'Published'           => '1',
                'Tax status'          => 'taxable',
                'In stock?'           => ($variante->stock_quantity === null || $variante->stock_quantity > 0) ? '1' : '0',
                'Stock'               => $variante->stock_quantity === null ? '' : (string) $variante->stock_quantity,
                'Backorders allowed?' => '0',
                'Regular price'       => $this->decimal(max(0, (int) $listing->price_ky + (int) $variante->price_delta_ky)),
                'Parent'              => $sku,
                self::META_UUID       => $variante->uuid,
            ];
            $j = 1;
            foreach ($variante->values->sortBy(fn ($v) => [$v->attribute?->sort_order ?? 0, $v->attribute?->id ?? 0]) as $valore) {
                if ($j > self::MAX_ATTRIBUTES) {
                    break;
                }
                $row["Attribute {$j} name"] = $valore->attribute?->name ?? '';
                $row["Attribute {$j} value(s)"] = $valore->value;
                $row["Attribute {$j} global"] = '0';
                $j++;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** "Abbigliamento > Uomo", o solo "Abbigliamento". */
    private function categoryPath(Listing $listing): string
    {
        $names = $this->categoryNames ??= ListingCategory::query()->pluck('name', 'slug')->all();
        $cat = $names[$listing->category] ?? $listing->category;
        $sub = $listing->subcategory ? ($names[$listing->subcategory] ?? $listing->subcategory) : null;

        return $sub ? "{$cat} > {$sub}" : (string) $cat;
    }

    /** Centesimi di KY -> "12.34" (punto decimale, come vuole WooCommerce). */
    private function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function absoluteUrl(string $url): string
    {
        return preg_match('#^https?://#i', $url) ? $url : url($url);
    }
}
