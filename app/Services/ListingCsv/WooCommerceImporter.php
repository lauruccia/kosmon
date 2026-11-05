<?php

namespace App\Services\ListingCsv;

use App\Models\Account;
use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingAttribute;
use App\Models\ListingCategory;
use App\Models\ListingVariant;
use App\Models\User;
use App\Services\ImageResizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Importa in kmoney un CSV di prodotti esportato da WooCommerce (o da kmoney
 * stesso, vedi WooCommerceExporter).
 *
 * Due tempi: plan() legge il file e dice cosa succederebbe (nuovi, aggiornati,
 * errori, differenze di prezzo e giacenza) senza scrivere niente; apply() lo
 * esegue. Le regole sono quelle del form "Nuovo prodotto": percentuali KY
 * ammesse dal conto, prezzo minimo, categorie e attributi dei vocabolari
 * dell'admin (il venditore non ne inventa).
 *
 * Riconosce le intestazioni inglesi e quelle italiane di WooCommerce.
 */
final class WooCommerceImporter
{
    public const MAX_ROWS = 1000;
    public const MAX_IMAGES = 6;
    private const MAX_IMAGE_BYTES = 3 * 1024 * 1024;

    /** intestazione (minuscola) => chiave interna */
    private const ALIASES = [
        'id' => 'id',
        'type' => 'type', 'tipo' => 'type',
        'sku' => 'sku',
        'name' => 'name', 'nome' => 'name',
        'published' => 'published', 'pubblicato' => 'published',
        'is featured?' => 'featured', 'in evidenza?' => 'featured',
        'short description' => 'short', 'breve descrizione' => 'short', 'descrizione breve' => 'short',
        'description' => 'description', 'descrizione' => 'description',
        'in stock?' => 'instock', 'disponibilità?' => 'instock', 'disponibilita?' => 'instock',
        'stock' => 'stock', 'magazzino' => 'stock',
        'regular price' => 'price', 'prezzo di listino' => 'price', 'prezzo regolare' => 'price',
        'categories' => 'categories', 'categorie' => 'categories',
        'images' => 'images', 'immagini' => 'images',
        'parent' => 'parent', 'superiore' => 'parent', 'genitore' => 'parent',
        'meta: _kmoney_ky_percentage' => 'pct',
        'meta: _kmoney_uuid' => 'uuid',
        'meta: _kmoney_delivery_type' => 'delivery',
        'meta: _kmoney_shipping_cost' => 'shipping',
    ];

    /**
     * Legge il file e prepara il piano. Non scrive nulla.
     *
     * @param  array{default_category: string, default_percentage?: int|null, images?: bool} $opts
     * @return array{fatal: ?string, items: list<array>, counts: array<string,int>}
     */
    public function plan(string $path, Company $company, Account $account, array $opts): array
    {
        $empty = ['items' => [], 'counts' => ['create' => 0, 'update' => 0, 'same' => 0, 'error' => 0]];

        if (empty($account->allowedKyPercentages())) {
            return ['fatal' => 'Il conto di questa azienda non puo\' vendere: non si possono importare prodotti.'] + $empty;
        }

        $parsed = $this->readCsv($path);
        if ($parsed['error'] !== null) {
            return ['fatal' => $parsed['error']] + $empty;
        }

        $ctx = $this->context($company, $account, $opts);

        $parents = [];
        $variations = [];
        foreach ($parsed['rows'] as $n => $row) {
            $row['_line'] = $n + 2; // riga 1 = intestazioni
            if (($row['type'] ?? '') === 'variation') {
                $variations[] = $row;
            } else {
                $parents[] = $row;
            }
        }

        // Le variazioni si agganciano al prodotto per SKU o "id:N".
        $perParent = [];
        $orfane = [];
        foreach ($variations as $v) {
            $ref = trim((string) ($v['parent'] ?? ''));
            $key = null;
            foreach ($parents as $i => $p) {
                if ($ref !== '' && (($p['sku'] ?? '') === $ref || ('id:' . ($p['id'] ?? '')) === $ref)) {
                    $key = $i;
                    break;
                }
            }
            $key === null ? $orfane[] = $v : $perParent[$key][] = $v;
        }

        $items = [];
        foreach ($parents as $i => $row) {
            $items[] = $this->buildItem($row, $perParent[$i] ?? [], $ctx);
        }
        foreach ($orfane as $v) {
            $items[] = $this->errorItem($v, 'Variazione senza prodotto "variabile" nel file (colonna Parent: "' . ($v['parent'] ?? '') . '").');
        }

        $counts = ['create' => 0, 'update' => 0, 'same' => 0, 'error' => 0];
        foreach ($items as $it) {
            $counts[$it['action']]++;
        }

        return ['fatal' => null, 'items' => $items, 'counts' => $counts];
    }

    /**
     * Esegue il piano. Un prodotto che fallisce non ferma gli altri.
     *
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public function apply(array $plan, Company $company, User $user, array $opts): array
    {
        $out = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($plan['items'] as $it) {
            if ($it['action'] === 'error') {
                $out['errors'][] = "Riga {$it['line']} ({$it['title']}): " . implode(' ', $it['errors']);
                continue;
            }
            if ($it['action'] === 'same') {
                $out['skipped']++;
                if ($it['existing_id']) {
                    $l = Listing::find($it['existing_id']);
                    $l && ListingChangeTracker::mark($l);
                }
                continue;
            }

            try {
                DB::transaction(function () use ($it, $company, $user, $opts, &$out) {
                    $it['action'] === 'create'
                        ? $this->create($it, $company, $user, $opts)
                        : $this->update($it, $opts);
                    $out[$it['action'] === 'create' ? 'created' : 'updated']++;
                });
            } catch (\Throwable $e) {
                report($e);
                $out['errors'][] = "Riga {$it['line']} ({$it['title']}): salvataggio non riuscito.";
            }
        }

        return $out;
    }

    // ── Lettura del file ─────────────────────────────────────────────────────

    /** @return array{error: ?string, rows: list<array<string,string>>} */
    private function readCsv(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return ['error' => 'Il file e\' vuoto o non si riesce a leggere.', 'rows' => []];
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($raw, "\n") ?: '';
        $delim = ',';
        foreach ([';', "\t"] as $cand) {
            if (substr_count($firstLine, $cand) > substr_count($firstLine, $delim)) {
                $delim = $cand;
            }
        }

        $h = fopen('php://memory', 'r+');
        fwrite($h, $raw);
        rewind($h);

        $headerRow = fgetcsv($h, 0, $delim, '"', '');
        if (! $headerRow) {
            fclose($h);
            return ['error' => 'Non trovo le intestazioni nella prima riga del file.', 'rows' => []];
        }

        $map = [];
        foreach ($headerRow as $idx => $name) {
            $key = $this->headerKey((string) $name);
            if ($key !== null) {
                $map[$idx] = $key;
            }
        }

        if (! in_array('name', $map, true) || ! in_array('type', $map, true)) {
            fclose($h);
            return ['error' => 'Non sembra un export di WooCommerce: mancano le colonne "Type"/"Tipo" e "Name"/"Nome".', 'rows' => []];
        }

        $rows = [];
        while (($cells = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            if ($cells === [null] || count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($map as $idx => $key) {
                $row[$key] = trim((string) ($cells[$idx] ?? ''));
            }
            $rows[] = $row;

            if (count($rows) > self::MAX_ROWS) {
                fclose($h);
                return ['error' => 'Il file ha piu\' di ' . self::MAX_ROWS . ' righe: dividilo in file piu\' piccoli.', 'rows' => []];
            }
        }
        fclose($h);

        if ($rows === []) {
            return ['error' => 'Il file ha solo le intestazioni, nessun prodotto.', 'rows' => []];
        }

        return ['error' => null, 'rows' => $rows];
    }

    private function headerKey(string $name): ?string
    {
        $n = mb_strtolower(trim($name));

        if (isset(self::ALIASES[$n])) {
            return self::ALIASES[$n];
        }
        if (preg_match('/^(?:attribute (\d+) name|nome attributo (\d+))$/u', $n, $m)) {
            return 'attr_name_' . ($m[1] !== '' ? $m[1] : $m[2]);
        }
        if (preg_match('/^(?:attribute (\d+) value\(s\)|valore\/i attributo (\d+))$/u', $n, $m)) {
            return 'attr_value_' . ($m[1] !== '' ? $m[1] : $m[2]);
        }

        return null;
    }

    // ── Contesto (regole del venditore, vocabolari) ──────────────────────────

    private function context(Company $company, Account $account, array $opts): array
    {
        $top = [];
        foreach (ListingCategory::activeTopLevelOptions() as $c) {
            $top[mb_strtolower($c->name)] = $c->slug;
            $top[mb_strtolower($c->slug)] = $c->slug;
        }
        $sub = [];
        foreach (ListingCategory::activeSubcategoriesBySlug() as $slug => $subs) {
            foreach ($subs as $s) {
                $sub[$slug][mb_strtolower($s['name'])] = $s['slug'];
                $sub[$slug][mb_strtolower($s['slug'])] = $s['slug'];
            }
        }

        $attrs = [];
        foreach (ListingAttribute::utilizzabili() as $a) {
            $vals = [];
            foreach ($a->valoriAttivi as $v) {
                $vals[mb_strtolower($v->value)] = $v->id;
                $vals[mb_strtolower($v->slug)] = $v->id;
            }
            $attrs[mb_strtolower($a->name)] = ['id' => $a->id, 'values' => $vals];
            $attrs[mb_strtolower($a->slug)] = ['id' => $a->id, 'values' => $vals];
        }

        return [
            'company'  => $company,
            'allowed'  => $account->allowedKyPercentages(),
            'required' => $account->requiredKyPercentage(),
            'top'      => $top,
            'sub'      => $sub,
            'attrs'    => $attrs,
            'opts'     => $opts,
            'minPrice' => (int) config('kmoney.shop.min_price_ky', 100),
        ];
    }

    // ── Un prodotto ──────────────────────────────────────────────────────────

    private function buildItem(array $row, array $variations, array $ctx): array
    {
        $type = $row['type'] ?? '';
        $title = trim($row['name'] ?? '');
        $errors = [];
        $warnings = [];

        if (! in_array($type, ['simple', 'variable'], true)) {
            return $this->errorItem($row, 'Tipo di prodotto "' . $type . '" non supportato: sono ammessi solo semplici e variabili.');
        }
        if ($title === '') {
            return $this->errorItem($row, 'Manca il nome del prodotto.');
        }
        if (mb_strlen($title) > 160) {
            $title = rtrim(mb_substr($title, 0, 160));
            $warnings[] = 'Titolo accorciato a 160 caratteri.';
        }

        // Descrizione
        $desc = $this->text($row['description'] ?? '') ?: $this->text($row['short'] ?? '');
        if ($desc === '') {
            $desc = $title;
            $warnings[] = 'Manca la descrizione: uso il titolo.';
        }
        if (mb_strlen($desc) > 2000) {
            $desc = rtrim(mb_substr($desc, 0, 1999)) . '…';
            $warnings[] = 'Descrizione accorciata a 2000 caratteri.';
        }

        // Categoria
        [$category, $subcategory] = $this->category($row['categories'] ?? '', $ctx, $warnings);

        // Percentuale KY
        $pct = $this->percentage($row['pct'] ?? '', $ctx, $warnings);

        // Consegna e spedizione
        $delivery = $row['delivery'] ?? '';
        if (! array_key_exists($delivery, Listing::DELIVERY_TYPES)) {
            $delivery = Listing::DELIVERY_TYPE_SPEDIZIONE;
        }
        $shipping = null;
        if ($delivery === Listing::DELIVERY_TYPE_SPEDIZIONE && ($row['shipping'] ?? '') !== '') {
            $shipping = $this->cents($row['shipping']);
        }

        // Prezzo, giacenza, varianti
        $price = null;
        $stock = null;
        $variants = [];

        if ($type === 'simple') {
            $price = $this->cents($row['price'] ?? '');
            if ($price === null) {
                $errors[] = 'Manca il prezzo (Regular price).';
            }
            $stock = $this->stock($row);
        } else {
            [$variants, $errs] = $this->variants($variations, $ctx);
            $errors = array_merge($errors, $errs);
            if ($variants !== []) {
                $price = min(array_column($variants, 'price'));
            }
        }

        if ($price !== null && $price < $ctx['minPrice']) {
            $errors[] = 'Prezzo sotto il minimo di ' . number_format($ctx['minPrice'] / 100, 2, ',', '.') . ' KY.';
        }

        $sku = $row['sku'] ?? '';
        $uuid = $row['uuid'] ?? '';
        $existing = $this->findExisting($ctx['company'], $uuid, $sku);

        if ($existing && $existing->isGiftCard()) {
            $errors[] = 'Corrisponde a una gift card: non si modifica da file.';
        }
        if ($existing && ($existing->has_variants !== ($type === 'variable'))) {
            $errors[] = 'Il prodotto esiste gia\' come ' . ($existing->has_variants ? 'variabile' : 'semplice') . ': modificalo a mano.';
        }

        $data = [
            'title'          => $title,
            'description'    => $desc,
            'category'       => $category,
            'subcategory'    => $subcategory,
            'price_ky'       => $price,
            'ky_percentage'  => $pct,
            'stock_quantity' => $stock,
            'delivery_type'  => $delivery,
            'shipping_cost'  => $shipping,
            'featured'       => ($row['featured'] ?? '') === '1',
            'status'         => ($row['published'] ?? '1') === '1' ? 'active' : 'draft',
        ];

        $diff = [];
        $changed = true;
        if ($existing && $errors === []) {
            [$diff, $changed] = $this->diff($existing, $data, $variants);
        }

        $action = $errors !== [] ? 'error' : ($existing ? ($changed ? 'update' : 'same') : 'create');

        return [
            'line'        => $row['_line'] ?? 0,
            'action'      => $action,
            'title'       => $title,
            'sku'         => $sku,
            'uuid'        => $uuid,
            'errors'      => $errors,
            'warnings'    => $warnings,
            'diff'        => $diff,
            'data'        => $data,
            'variants'    => $variants,
            'images'      => array_slice(array_values(array_filter(array_map('trim', explode(',', $row['images'] ?? '')))), 0, self::MAX_IMAGES),
            'existing_id' => $existing?->id,
            'forced'      => $ctx['required'] !== null,
        ];
    }

    private function errorItem(array $row, string $message): array
    {
        return [
            'line' => $row['_line'] ?? 0, 'action' => 'error', 'title' => $row['name'] ?? '(senza nome)',
            'sku' => $row['sku'] ?? '', 'uuid' => '', 'errors' => [$message], 'warnings' => [], 'diff' => [],
            'data' => [], 'variants' => [], 'images' => [], 'existing_id' => null, 'forced' => false,
        ];
    }

    private function findExisting(Company $company, string $uuid, string $sku): ?Listing
    {
        if ($uuid !== '') {
            $l = Listing::where('company_id', $company->id)->where('uuid', $uuid)->first();
            if ($l) {
                return $l;
            }
        }
        if ($sku !== '') {
            return Listing::where('company_id', $company->id)
                ->where('external_source', 'woocommerce')->where('external_ref', $sku)->first();
        }

        return null;
    }

    // ── Campi ────────────────────────────────────────────────────────────────

    private function category(string $raw, array $ctx, array &$warnings): array
    {
        $default = $ctx['opts']['default_category'];
        $first = trim(explode(',', $raw)[0] ?? '');
        $parts = array_values(array_filter(array_map('trim', explode('>', $first)), 'strlen'));

        if ($parts !== [] && isset($ctx['top'][mb_strtolower($parts[0])])) {
            $cat = $ctx['top'][mb_strtolower($parts[0])];
            $sub = null;
            if (isset($parts[1])) {
                $sub = $ctx['sub'][$cat][mb_strtolower($parts[1])] ?? null;
                if ($sub === null) {
                    $warnings[] = 'Sotto-categoria "' . $parts[1] . '" non trovata: resta solo la categoria.';
                }
            }
            return [$cat, $sub];
        }

        if ($first !== '') {
            $warnings[] = 'Categoria "' . $first . '" non trovata: uso quella predefinita.';
        }

        return [$default, null];
    }

    private function percentage(string $raw, array $ctx, array &$warnings): int
    {
        if ($ctx['required'] !== null) {
            if ($raw !== '' && (int) $raw !== $ctx['required']) {
                $warnings[] = 'Il conto e\' in debito: la percentuale KY e\' forzata al ' . $ctx['required'] . '%.';
            }
            return $ctx['required'];
        }

        $allowed = $ctx['allowed'];
        $want = $raw === '' ? (int) ($ctx['opts']['default_percentage'] ?? 0) : (int) $raw;
        if ($want <= 0) {
            $want = max($allowed);
            $warnings[] = 'Percentuale KY non indicata: uso il ' . $want . '%.';
            return $want;
        }
        if (in_array($want, $allowed, true)) {
            return $want;
        }

        // Non ammessa (es. 0 o 30): la prima ammessa non inferiore, altrimenti la piu' alta.
        $fit = collect($allowed)->sort()->first(fn ($a) => $a >= $want) ?? max($allowed);
        $warnings[] = 'Percentuale KY ' . $want . '% non ammessa: uso il ' . $fit . '%.';

        return $fit;
    }

    private function stock(array $row): ?int
    {
        $s = trim($row['stock'] ?? '');
        if ($s !== '' && is_numeric(str_replace(',', '.', $s))) {
            return max(0, min(999999, (int) round((float) str_replace(',', '.', $s))));
        }

        return ($row['instock'] ?? '1') === '0' ? 0 : null;
    }

    /** @return array{0: list<array>, 1: list<string>} */
    private function variants(array $rows, array $ctx): array
    {
        if ($rows === []) {
            return [[], ['Prodotto variabile senza variazioni nel file.']];
        }

        $out = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $r) {
            $label = 'Variazione riga ' . $r['_line'];
            $ids = [];

            for ($i = 1; $i <= 3; $i++) {
                $name = trim($r["attr_name_{$i}"] ?? '');
                $value = trim($r["attr_value_{$i}"] ?? '');
                if ($name === '' && $value === '') {
                    continue;
                }
                $attr = $ctx['attrs'][mb_strtolower($name)] ?? null;
                if ($attr === null) {
                    $errors[] = "{$label}: l'attributo \"{$name}\" non e' fra quelli del sito (Admin > Shop > Attributi).";
                    continue;
                }
                if ($value === '') {
                    $errors[] = "{$label}: valore \"qualsiasi\" per \"{$name}\" non supportato.";
                    continue;
                }
                $vid = $attr['values'][mb_strtolower($value)] ?? null;
                if ($vid === null) {
                    $errors[] = "{$label}: il valore \"{$value}\" di \"{$name}\" non esiste fra quelli del sito.";
                    continue;
                }
                $ids[] = $vid;
            }

            sort($ids);
            if ($ids === []) {
                $errors[] = "{$label}: nessun attributo.";
                continue;
            }
            $key = implode('-', $ids);
            if (isset($seen[$key])) {
                $errors[] = "{$label}: combinazione ripetuta.";
                continue;
            }
            $seen[$key] = true;

            $price = $this->cents($r['price'] ?? '');
            if ($price === null) {
                $errors[] = "{$label}: manca il prezzo.";
                continue;
            }

            $out[] = [
                'uuid'  => $r['uuid'] ?? '',
                'sku'   => $r['sku'] ?? '',
                'price' => $price,
                'stock' => $this->stock($r),
                'ids'   => $ids,
                'key'   => $key,
            ];
        }

        return [$out, $errors];
    }

    /**
     * Confronto con il prodotto che c'e' gia'.
     *
     * @return array{0: list<string>, 1: bool} differenze leggibili (prezzo, giacenza, % KY) e se cambia qualcosa
     */
    private function diff(Listing $l, array $d, array $variants): array
    {
        $lines = [];
        $changed = false;
        $k = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' KY';

        if ($l->has_variants) {
            $l->loadMissing('variants.values');
            $byKey = $l->variants->mapWithKeys(fn ($v) => [implode('-', $v->chiaveValori()) => $v]);
            $oldBase = (int) $l->price_ky;
            $nuove = 0;
            $mod = 0;
            foreach ($variants as $v) {
                $old = $byKey->get($v['key']);
                if (! $old) {
                    $nuove++;
                    continue;
                }
                if ($oldBase + $old->price_delta_ky !== $v['price'] || $old->stock_quantity !== $v['stock']) {
                    $mod++;
                }
            }
            if ($nuove) {
                $lines[] = "Varianti nuove: {$nuove}";
            }
            if ($mod) {
                $lines[] = "Varianti con prezzo o giacenza diversi: {$mod}";
            }
            $changed = $nuove > 0 || $mod > 0;
        } else {
            if ((int) $l->price_ky !== $d['price_ky']) {
                $lines[] = 'Prezzo ' . $k($l->price_ky) . ' → ' . $k($d['price_ky']);
                $changed = true;
            }
            if ($l->stock_quantity !== $d['stock_quantity']) {
                $f = fn (?int $q) => $q === null ? 'illimitata' : (string) $q;
                $lines[] = 'Giacenza ' . $f($l->stock_quantity) . ' → ' . $f($d['stock_quantity']);
                $changed = true;
            }
        }

        if ((int) $l->ky_percentage !== $d['ky_percentage']) {
            $lines[] = 'Percentuale KY ' . $l->ky_percentage . '% → ' . $d['ky_percentage'] . '%';
            $changed = true;
        }

        foreach (['title', 'description', 'category', 'subcategory', 'delivery_type'] as $f) {
            if ((string) $l->{$f} !== (string) $d[$f]) {
                $changed = true;
                $lines[] = 'Cambiano anche testi o categoria';
                break;
            }
        }

        return [array_values(array_unique($lines)), $changed];
    }

    // ── Scrittura ────────────────────────────────────────────────────────────

    private function create(array $it, Company $company, User $user, array $opts): void
    {
        $uuid = (string) Str::uuid();
        $d = $it['data'];
        $variabile = $it['variants'] !== [];

        $listing = Listing::create([
            'uuid'                  => $uuid,
            'company_id'            => $company->id,
            'created_by_user_id'    => $user->id,
            'title'                 => $d['title'],
            'description'           => $d['description'],
            'category'              => $d['category'],
            'subcategory'           => $d['subcategory'],
            'price_ky'              => $d['price_ky'],
            'ky_percentage'         => $d['ky_percentage'],
            'desired_ky_percentage' => $d['ky_percentage'],
            'stock_quantity'        => $variabile ? null : $d['stock_quantity'],
            'has_variants'          => $variabile,
            'images'                => ($opts['images'] ?? false) ? $this->downloadImages($it['images'], $uuid) : [],
            'status'                => $d['status'],
            'featured'              => $d['featured'],
            'delivery_type'         => $d['delivery_type'],
            'shipping_cost'         => $d['shipping_cost'],
            'external_source'       => 'woocommerce',
            'external_ref'          => $it['sku'] !== '' ? mb_substr($it['sku'], 0, 64) : null,
        ]);

        $variabile && $this->syncVariants($listing, $it['variants'], $d['price_ky']);
        ListingChangeTracker::mark($listing->fresh());
    }

    private function update(array $it, array $opts): void
    {
        $listing = Listing::lockForUpdate()->findOrFail($it['existing_id']);
        $d = $it['data'];
        $variabile = $it['variants'] !== [];

        $fill = [
            'title'         => $d['title'],
            'description'   => $d['description'],
            'category'      => $d['category'],
            'subcategory'   => $d['subcategory'],
            'ky_percentage' => $d['ky_percentage'],
            'featured'      => $d['featured'],
            'delivery_type' => $d['delivery_type'],
            'shipping_cost' => $d['shipping_cost'],
        ];
        // Un prodotto sospeso dall'admin non si riattiva da un file.
        if ($listing->status !== 'suspended') {
            $fill['status'] = $d['status'];
        }
        // In debito la percentuale e' forzata: quella "desiderata" non si tocca
        // (vedi Account::syncListingsKyPercentage).
        if (! $it['forced']) {
            $fill['desired_ky_percentage'] = $d['ky_percentage'];
        }

        if ($variabile) {
            $oldBase = (int) $listing->price_ky;
            $fill['price_ky'] = $d['price_ky'];
            $fill['stock_quantity'] = null;
        } else {
            $oldBase = null;
            $fill['price_ky'] = $d['price_ky'];
            $fill['stock_quantity'] = $d['stock_quantity'];
        }

        if (($opts['images'] ?? false) && empty($listing->images) && $it['images'] !== []) {
            $fill['images'] = $this->downloadImages($it['images'], $listing->uuid);
        }

        $listing->fill($fill)->save();

        $variabile && $this->syncVariants($listing, $it['variants'], $d['price_ky'], $oldBase);
        ListingChangeTracker::mark($listing->fresh());
    }

    /**
     * Crea/aggiorna le combinazioni. Il prezzo in file e' pieno: in database
     * e' la differenza rispetto al prezzo base (il minimo del file).
     */
    private function syncVariants(Listing $listing, array $variants, int $base, ?int $oldBase = null): void
    {
        $listing->forceFill(['has_variants' => true])->save();
        $listing->load('variants.values');

        $byKey = $listing->variants->mapWithKeys(fn (ListingVariant $v) => [implode('-', $v->chiaveValori()) => $v]);
        $byUuid = $listing->variants->keyBy('uuid');
        $toccate = [];

        foreach ($variants as $n => $v) {
            $delta = $v['price'] - $base;
            $existing = ($v['uuid'] !== '' ? $byUuid->get($v['uuid']) : null) ?? $byKey->get($v['key']);

            if ($existing) {
                $existing->update([
                    'price_delta_ky' => $delta,
                    'stock_quantity' => $v['stock'],
                    'sku'            => $v['sku'] !== '' ? mb_substr($v['sku'], 0, 80) : $existing->sku,
                    'is_active'      => true,
                ]);
                $toccate[] = $existing->id;
                continue;
            }

            $new = ListingVariant::create([
                'listing_id'     => $listing->id,
                'sku'            => $v['sku'] !== '' ? mb_substr($v['sku'], 0, 80) : null,
                'price_delta_ky' => $delta,
                'stock_quantity' => $v['stock'],
                'is_active'      => true,
                'sort_order'     => $n,
            ]);
            $new->values()->sync($v['ids']);
            $toccate[] = $new->id;
        }

        // Le combinazioni non nel file restano, ma il prezzo base si e' spostato:
        // si corregge la differenza perche' il loro prezzo pieno non cambi.
        if ($oldBase !== null && $oldBase !== $base) {
            foreach ($listing->variants as $v) {
                if (! in_array($v->id, $toccate, true)) {
                    $v->update(['price_delta_ky' => $v->price_delta_ky + ($oldBase - $base)]);
                }
            }
        }
    }

    /** @return list<string> percorsi salvati nel disco public */
    private function downloadImages(array $urls, string $uuid): array
    {
        $paths = [];
        $resizer = app(ImageResizer::class);

        foreach ($urls as $url) {
            $path = $this->downloadImage($url, $uuid);
            if ($path !== null) {
                $paths[] = $path;
                $resizer->generaTutte($path);
            }
        }

        return $paths;
    }

    private function downloadImage(string $url, string $uuid): ?string
    {
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        // Niente indirizzi interni: il file e' di chi lo carica, l'URL no.
        $ip = gethostbyname($parts['host']);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        try {
            $res = Http::timeout(10)->withOptions(['allow_redirects' => false])->get($url);
        } catch (\Throwable) {
            return null;
        }

        $body = $res->successful() ? $res->body() : '';
        if ($body === '' || strlen($body) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if ($ext === null) {
            return null;
        }

        $path = "listings/{$uuid}/" . Str::random(32) . ".{$ext}";
        Storage::disk('public')->put($path, $body);

        return $path;
    }

    // ── Utilita' ─────────────────────────────────────────────────────────────

    /** "12,34" / "1.234,56" / "12.34" -> centesimi; null se vuoto o negativo. */
    private function cents(?string $v): ?int
    {
        $v = preg_replace('/[^0-9,.\-]/', '', trim((string) $v));
        if ($v === '' || $v === '-' || str_starts_with($v, '-')) {
            return null;
        }

        $c = strrpos($v, ',');
        $d = strrpos($v, '.');
        if ($c !== false && $d !== false) {
            $v = $c > $d ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);
        } elseif ($c !== false) {
            $v = str_replace(',', '.', $v);
        }

        return (int) round(((float) $v) * 100);
    }

    private function text(string $html): string
    {
        $t = preg_replace('#<\s*br\s*/?>#i', "\n", $html);
        $t = preg_replace('#</\s*(p|div|li|h[1-6])\s*>#i', "\n", $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[ \t]+/', ' ', $t);
        $t = preg_replace("/\n{3,}/", "\n\n", $t);

        return trim($t);
    }
}
