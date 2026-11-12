<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingAttribute;
use App\Models\ListingAttributeValue;
use App\Models\ListingCategory;
use App\Models\ListingVariant;
use App\Models\User;
use App\Services\ListingCsv\ListingChangeTracker;
use App\Services\ListingCsv\WooCommerceExporter;
use App\Services\ListingCsv\WooCommerceImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EXPORT / IMPORT CSV DEI PRODOTTI, formato WooCommerce (05/11/2026).
 *
 * Fissa: il file esce con la percentuale KY nella meta che il plugin
 * WooCommerce legge; rientra (anche con le intestazioni italiane) con le regole
 * del form "Nuovo prodotto"; il giro kmoney -> file -> kmoney non cambia
 * niente; e la pagina dice quali prodotti sono cambiati di prezzo, giacenza o
 * percentuale dall'ultimo file.
 */
class ListingCsvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        foreach (['informatica' => 'Informatica', 'abbigliamento' => 'Abbigliamento'] as $slug => $name) {
            ListingCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true, 'sort_order' => 1]);
        }
    }

    // ── Export ───────────────────────────────────────────────────────────────

    public function test_il_file_esportato_ha_la_percentuale_ky_nella_meta_di_woocommerce(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $this->makeListing($company, 'Torta', ['price_ky' => 1250, 'ky_percentage' => 75, 'stock_quantity' => 8]);

        $csv = $this->actingAs($user)->get(route('portal.shop.csv.export'))->assertOk()->streamedContent();
        $rows = $this->parse($csv);

        $this->assertContains('Meta: _kmoney_ky_percentage', array_keys($rows[0]));
        $this->assertSame('simple', $rows[0]['Type']);
        $this->assertSame('Torta', $rows[0]['Name']);
        $this->assertSame('12.50', $rows[0]['Regular price']);
        $this->assertSame('75', $rows[0]['Meta: _kmoney_ky_percentage']);
        $this->assertSame('8', $rows[0]['Stock']);
        $this->assertSame('Informatica', $rows[0]['Categories']);
    }

    public function test_un_prodotto_illimitato_esce_senza_giacenza_e_sempre_disponibile(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $this->makeListing($company, 'Servizio', ['stock_quantity' => null]);
        $this->makeListing($company, 'Esaurito', ['stock_quantity' => 0]);

        $rows = $this->parse($this->actingAs($user)->get(route('portal.shop.csv.export'))->streamedContent());
        $byName = collect($rows)->keyBy('Name');

        $this->assertSame('', $byName['Servizio']['Stock']);
        $this->assertSame('1', $byName['Servizio']['In stock?']);
        $this->assertSame('0', $byName['Esaurito']['In stock?']);
    }

    public function test_esporta_solo_i_prodotti_della_propria_azienda_e_mai_le_gift_card(): void
    {
        [$a, $userA] = $this->makeSeller('Alfa');
        [$b] = $this->makeSeller('Beta');
        $this->makeListing($a, 'Mio');
        $this->makeListing($b, 'Altrui');
        $this->makeListing($a, 'Gift', ['external_source' => 'giftcard', 'external_ref' => 'x']);

        $rows = $this->parse($this->actingAs($userA)->get(route('portal.shop.csv.export'))->streamedContent());

        $this->assertSame(['Mio'], array_column($rows, 'Name'));
    }

    public function test_un_prodotto_variabile_esce_con_una_riga_per_variazione_col_prezzo_pieno(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $this->makeVariableListing($company);

        $rows = $this->parse($this->actingAs($user)->get(route('portal.shop.csv.export'))->streamedContent());

        $this->assertCount(3, $rows);
        $this->assertSame('variable', $rows[0]['Type']);
        $this->assertSame('Taglia', $rows[0]['Attribute 1 name']);
        $this->assertSame('S, M', $rows[0]['Attribute 1 value(s)']);
        $this->assertSame('variation', $rows[1]['Type']);
        $this->assertSame($rows[0]['SKU'], $rows[1]['Parent']);
        $this->assertSame('20.00', $rows[1]['Regular price']);
        $this->assertSame('22.00', $rows[2]['Regular price']); // base + delta
        $this->assertSame('5', $rows[1]['Stock']);
    }

    public function test_un_conto_senza_azienda_o_senza_permesso_non_esporta(): void
    {
        $outsider = User::create([
            'name' => 'X', 'email' => 'x-' . Str::random(6) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'company_id' => null, 'role' => 'private-owner',
            'is_active' => true, 'is_super_admin' => false, 'email_verified_at' => now(), 'contract_signed_at' => now(),
        ]);

        $this->actingAs($outsider)->get(route('portal.shop.csv.export'))->assertForbidden();
    }

    public function test_il_backoffice_esporta_per_conto_di_un_azienda_scelta(): void
    {
        [$company] = $this->makeSeller('Alfa');
        $this->makeListing($company, 'Torta');
        $admin = $this->makeAdmin();

        $rows = $this->parse($this->actingAs($admin)
            ->get(route('admin.listings.csv.export', ['company_id' => $company->id]))
            ->assertOk()->streamedContent());

        $this->assertSame(['Torta'], array_column($rows, 'Name'));
    }

    public function test_il_backoffice_esporta_tutte_le_aziende_e_puo_filtrare_per_categoria(): void
    {
        [$a] = $this->makeSeller('Alfa');
        [$b] = $this->makeSeller('Beta');
        $this->makeListing($a, 'Pc Alfa');
        $this->makeListing($b, 'Pc Beta');
        $this->makeListing($b, 'Torta Beta', ['category' => 'ristorazione']);
        $this->makeListing($a, 'Gift', ['external_source' => 'giftcard', 'external_ref' => 'x']);
        $admin = $this->makeAdmin();

        $tutte = $this->parse($this->actingAs($admin)
            ->get(route('admin.listings.csv.export', ['tutte' => 1]))->assertOk()->streamedContent());
        $this->assertEqualsCanonicalizing(['Pc Alfa', 'Pc Beta', 'Torta Beta'], array_column($tutte, 'Name'));

        $cat = $this->parse($this->actingAs($admin)
            ->get(route('admin.listings.csv.export', ['tutte' => 1, 'categoria' => 'informatica']))->streamedContent());
        $this->assertEqualsCanonicalizing(['Pc Alfa', 'Pc Beta'], array_column($cat, 'Name'));

        $unaAzienda = $this->parse($this->actingAs($admin)
            ->get(route('admin.listings.csv.export', ['company_id' => $b->id, 'categoria' => 'informatica']))->streamedContent());
        $this->assertSame(['Pc Beta'], array_column($unaAzienda, 'Name'));
    }

    public function test_senza_azienda_e_senza_tutte_il_backoffice_non_esporta_e_il_venditore_non_vede_le_altre_aziende(): void
    {
        [$a, $userA] = $this->makeSeller('Alfa');
        [$b] = $this->makeSeller('Beta');
        $this->makeListing($a, 'Mio');
        $this->makeListing($b, 'Altrui');
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.listings.csv.export'))->assertRedirect();

        // "tutte" non apre niente al venditore: resta sulla sua azienda.
        $rows = $this->parse($this->actingAs($userA)
            ->get(route('portal.shop.csv.export', ['tutte' => 1]))->streamedContent());
        $this->assertSame(['Mio'], array_column($rows, 'Name'));

        $this->actingAs($userA)->get(route('admin.listings.csv.export', ['tutte' => 1]))->assertForbidden();
    }

    public function test_il_venditore_esporta_solo_una_categoria(): void
    {
        [$a, $userA] = $this->makeSeller('Alfa');
        $this->makeListing($a, 'Pc');
        $this->makeListing($a, 'Torta', ['category' => 'ristorazione']);

        $rows = $this->parse($this->actingAs($userA)
            ->get(route('portal.shop.csv.export', ['categoria' => 'ristorazione']))->streamedContent());

        $this->assertSame(['Torta'], array_column($rows, 'Name'));
    }

    public function test_il_venditore_esporta_i_prodotti_spuntati_e_mai_quelli_di_altri(): void
    {
        [$a, $userA] = $this->makeSeller('Alfa');
        [$b] = $this->makeSeller('Beta');
        $uno = $this->makeListing($a, 'Uno');
        $this->makeListing($a, 'Due');
        $altrui = $this->makeListing($b, 'Altrui');

        $rows = $this->parse($this->actingAs($userA)
            ->post(route('portal.shop.csv.export-selected'), ['ids' => [$uno->id, $altrui->id]])
            ->assertOk()->streamedContent());

        $this->assertSame(['Uno'], array_column($rows, 'Name'));
    }

    public function test_nessun_prodotto_spuntato_non_esporta_tutto(): void
    {
        [$a, $userA] = $this->makeSeller('Alfa');
        $this->makeListing($a, 'Uno');
        $admin = $this->makeAdmin();

        $this->actingAs($userA)->post(route('portal.shop.csv.export-selected'))
            ->assertRedirect()->assertSessionHas('portal_error');
        $this->actingAs($admin)->post(route('admin.listings.csv.export-selected'), ['ids' => []])
            ->assertRedirect()->assertSessionHas('portal_error');
    }

    public function test_il_backoffice_esporta_i_prodotti_spuntati_di_aziende_diverse(): void
    {
        [$a] = $this->makeSeller('Alfa');
        [$b] = $this->makeSeller('Beta');
        $x = $this->makeListing($a, 'X');
        $this->makeListing($a, 'Y');
        $z = $this->makeListing($b, 'Z');
        $gift = $this->makeListing($b, 'Gift', ['external_source' => 'giftcard', 'external_ref' => 'g']);
        $admin = $this->makeAdmin();

        $rows = $this->parse($this->actingAs($admin)
            ->post(route('admin.listings.csv.export-selected'), ['ids' => [$x->id, $z->id, $gift->id]])
            ->assertOk()->streamedContent());

        $this->assertEqualsCanonicalizing(['X', 'Z'], array_column($rows, 'Name'));
    }

    // ── Cosa e' cambiato dall'ultimo file ────────────────────────────────────

    public function test_prezzo_giacenza_e_percentuale_cambiati_dopo_l_export_vengono_segnalati(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $l = $this->makeListing($company, 'Torta', ['price_ky' => 2000, 'stock_quantity' => 10, 'ky_percentage' => 50]);

        $this->assertSame(['Mai esportato'], ListingChangeTracker::changes($l, $l->exportMark));

        $this->actingAs($user)->get(route('portal.shop.csv.export'))->streamedContent();
        $l = $l->fresh();
        $this->assertSame([], ListingChangeTracker::changes($l, $l->exportMark));

        $l->update(['price_ky' => 2200, 'stock_quantity' => 7, 'ky_percentage' => 75]);
        $l = $l->fresh();
        $changes = ListingChangeTracker::changes($l, $l->exportMark);

        $this->assertContains('Prezzo 20,00 KY → 22,00 KY', $changes);
        $this->assertContains('Giacenza 10 → 7', $changes);
        $this->assertContains('Percentuale KY 50% → 75%', $changes);
    }

    public function test_cambiare_solo_il_titolo_non_conta_come_da_riallineare(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $l = $this->makeListing($company, 'Torta');
        ListingChangeTracker::mark($l);

        $l->update(['title' => 'Torta grande']);
        $l = $l->fresh();

        $this->assertSame([], ListingChangeTracker::changes($l, $l->exportMark));
    }

    public function test_una_variante_cambiata_viene_segnalata(): void
    {
        [$company] = $this->makeSeller('Alfa');
        $l = $this->makeVariableListing($company);
        ListingChangeTracker::mark($l->fresh());

        $l->variants->first()->update(['stock_quantity' => 1]);
        $l = $l->fresh();
        $changes = ListingChangeTracker::changes($l, $l->exportMark);

        $this->assertContains('Varianti: prezzi o giacenze cambiati', $changes);
    }

    public function test_solo_modificati_esporta_i_cambiati_e_i_mai_esportati(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $fermo = $this->makeListing($company, 'Fermo');
        $mosso = $this->makeListing($company, 'Mosso', ['stock_quantity' => 5]);
        ListingChangeTracker::mark($fermo);
        ListingChangeTracker::mark($mosso);
        $mosso->update(['stock_quantity' => 4]);
        $nuovo = $this->makeListing($company, 'Nuovo');

        $rows = $this->parse($this->actingAs($user)
            ->get(route('portal.shop.csv.export', ['solo_modificati' => 1]))->streamedContent());

        $this->assertEqualsCanonicalizing(['Mosso', 'Nuovo'], array_column($rows, 'Name'));
    }

    public function test_la_pagina_elenca_i_prodotti_da_riallineare(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $l = $this->makeListing($company, 'Torta', ['price_ky' => 2000]);
        ListingChangeTracker::mark($l);
        $l->update(['price_ky' => 2500]);

        $this->actingAs($user)->get(route('portal.shop.csv.index'))
            ->assertOk()
            ->assertSee('Torta')
            ->assertSee('Prezzo 20,00 KY → 25,00 KY');
    }

    // ── Import ───────────────────────────────────────────────────────────────

    public function test_import_di_un_export_woocommerce_inglese_crea_i_prodotti(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $csv = "ID,Type,SKU,Name,Published,Is featured?,Short description,Description,In stock?,Stock,Regular price,Categories,Images,Parent,Meta: _kmoney_ky_percentage\n"
             . "10,simple,TORTA-1,Torta di mele,1,0,,\"<p>Fatta in casa</p>\",1,12,\"15,50\",Informatica,,,50\n";

        $result = $this->runImport($csv, $company, $user, $account);

        $this->assertSame(1, $result['created']);
        $l = Listing::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('Torta di mele', $l->title);
        $this->assertSame('Fatta in casa', $l->description);
        $this->assertSame(1550, $l->price_ky);
        $this->assertSame(50, $l->ky_percentage);
        $this->assertSame(50, $l->desired_ky_percentage);
        $this->assertSame(12, $l->stock_quantity);
        $this->assertSame('informatica', $l->category);
        $this->assertSame('active', $l->status);
        $this->assertSame('woocommerce', $l->external_source);
        $this->assertSame('TORTA-1', $l->external_ref);
        $this->assertNotNull($l->exportMark, 'il prodotto importato risulta allineato al file');
    }

    public function test_riconosce_le_intestazioni_italiane_e_il_punto_e_virgola(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $csv = "ID;Tipo;SKU;Nome;Pubblicato;Descrizione;Disponibilità?;Magazzino;Prezzo di listino;Categorie\n"
             . "1;simple;S-1;Giacca;1;Bella giacca;1;3;1.234,50;Abbigliamento\n";

        $this->runImport($csv, $company, $user, $account);

        $l = Listing::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('Giacca', $l->title);
        $this->assertSame(123450, $l->price_ky);
        $this->assertSame(3, $l->stock_quantity);
        $this->assertSame('abbigliamento', $l->category);
    }

    public function test_giacenza_vuota_vuol_dire_illimitata_e_non_disponibile_vuol_dire_zero(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $csv = "Type,SKU,Name,In stock?,Stock,Regular price\n"
             . "simple,A,Illimitato,1,,10\n"
             . "simple,B,Finito,0,,10\n";

        $this->runImport($csv, $company, $user, $account);

        $this->assertNull(Listing::where('title', 'Illimitato')->value('stock_quantity'));
        $this->assertSame(0, Listing::where('title', 'Finito')->value('stock_quantity'));
    }

    public function test_reimportare_aggiorna_per_sku_e_mostra_le_differenze_di_prezzo_e_giacenza(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $this->runImport("Type,SKU,Name,Stock,Regular price\nsimple,T1,Torta,10,20\n", $company, $user, $account);

        $csv = "Type,SKU,Name,Stock,Regular price\nsimple,T1,Torta,7,22.50\n";
        $plan = $this->plan($csv, $company, $account);

        $this->assertSame('update', $plan['items'][0]['action']);
        $this->assertContains('Prezzo 20,00 KY → 22,50 KY', $plan['items'][0]['diff']);
        $this->assertContains('Giacenza 10 → 7', $plan['items'][0]['diff']);

        $this->runImport($csv, $company, $user, $account);

        $this->assertSame(1, Listing::where('company_id', $company->id)->count(), 'nessun duplicato');
        $l = Listing::where('company_id', $company->id)->first();
        $this->assertSame(2250, $l->price_ky);
        $this->assertSame(7, $l->stock_quantity);
    }

    public function test_il_giro_kmoney_file_kmoney_non_cambia_niente(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $this->makeListing($company, 'Torta', ['price_ky' => 1250, 'ky_percentage' => 75, 'stock_quantity' => 8]);
        $this->makeVariableListing($company);

        $csv = $this->actingAs($user)->get(route('portal.shop.csv.export'))->streamedContent();
        $plan = $this->plan($csv, $company, $account);

        $this->assertSame(['create' => 0, 'update' => 0, 'same' => 2, 'error' => 0], $plan['counts']);
    }

    public function test_un_file_di_un_altra_azienda_non_tocca_i_suoi_prodotti(): void
    {
        [$a, , $accountA] = $this->makeSeller('Alfa');
        [$b, $userB, $accountB] = $this->makeSeller('Beta');
        $lA = $this->makeListing($a, 'Di Alfa', ['price_ky' => 1000, 'external_source' => 'woocommerce', 'external_ref' => 'SKU-1']);

        $this->runImport("Type,SKU,Name,Regular price\nsimple,SKU-1,Mio,99\n", $b, $userB, $accountB);

        $this->assertSame(1000, $lA->fresh()->price_ky);
        $this->assertSame(1, Listing::where('company_id', $b->id)->count());
    }

    public function test_l_uuid_di_un_prodotto_di_un_altra_azienda_nel_file_non_lo_tocca(): void
    {
        [$a] = $this->makeSeller('Alfa');
        [$b, $userB, $accountB] = $this->makeSeller('Beta');
        $lA = $this->makeListing($a, 'Di Alfa', ['price_ky' => 1000]);

        $plan = $this->plan("Type,SKU,Name,Regular price,Meta: _kmoney_uuid\nsimple,X,Mio,99,{$lA->uuid}\n", $b, $accountB);

        $this->assertSame('create', $plan['items'][0]['action']);
        $this->runImport("Type,SKU,Name,Regular price,Meta: _kmoney_uuid\nsimple,X,Mio,99,{$lA->uuid}\n", $b, $userB, $accountB);
        $this->assertSame(1000, $lA->fresh()->price_ky);
    }

    public function test_una_gift_card_non_si_modifica_da_file(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $gift = $this->makeListing($company, 'Buono', ['price_ky' => 2500, 'external_source' => 'giftcard', 'external_ref' => 'abc']);

        $plan = $this->plan("Type,SKU,Name,Regular price,Meta: _kmoney_uuid\nsimple,X,Buono,1,{$gift->uuid}\n", $company, $account);

        $this->assertSame('error', $plan['items'][0]['action']);
        $this->runImport("Type,SKU,Name,Regular price\nsimple,Y,Altro,5\n", $company, $user, $account);
        $this->assertSame(2500, $gift->fresh()->price_ky);
    }

    public function test_la_percentuale_non_ammessa_sale_alla_prima_consentita(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $csv = "Type,SKU,Name,Regular price,Meta: _kmoney_ky_percentage\nsimple,A,Uno,10,30\nsimple,B,Zero,10,0\n";

        $plan = $this->plan($csv, $company, $account);

        $this->assertSame(50, $plan['items'][0]['data']['ky_percentage']);
        $this->assertNotEmpty($plan['items'][0]['warnings']);
        // 0 = "non indicata": si usa la predefinita (default: la piu' alta consentita)
        $this->assertSame(100, $plan['items'][1]['data']['ky_percentage']);
    }

    public function test_con_il_conto_in_debito_la_percentuale_e_forzata_al_100(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $account->update(['available_balance' => -5000]);

        $plan = $this->plan("Type,SKU,Name,Regular price,Meta: _kmoney_ky_percentage\nsimple,A,Uno,10,25\n", $company, $account->fresh());

        $this->assertSame(100, $plan['items'][0]['data']['ky_percentage']);
        $this->assertTrue($plan['items'][0]['forced']);
    }

    public function test_prezzo_mancante_o_sotto_il_minimo_blocca_solo_quella_riga(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $csv = "Type,SKU,Name,Regular price\nsimple,A,Senza prezzo,\nsimple,B,Troppo poco,0.001\nsimple,C,Buono,5\n";

        $result = $this->runImport($csv, $company, $user, $account);

        $this->assertSame(1, $result['created']);
        $this->assertCount(2, $result['errors']);
        $this->assertSame(['Buono'], Listing::where('company_id', $company->id)->pluck('title')->all());
    }

    public function test_categoria_sconosciuta_ripiega_su_quella_predefinita_con_un_avviso(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $plan = $this->plan("Type,SKU,Name,Regular price,Categories\nsimple,A,Uno,10,Cose strane\n", $company, $account);

        $this->assertSame('informatica', $plan['items'][0]['data']['category']);
        $this->assertStringContainsString('non trovata', implode(' ', $plan['items'][0]['warnings']));
    }

    public function test_un_tipo_non_supportato_e_un_errore_non_un_prodotto_sbagliato(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $plan = $this->plan("Type,SKU,Name,Regular price\ngrouped,A,Gruppo,10\n", $company, $account);

        $this->assertSame('error', $plan['items'][0]['action']);
    }

    public function test_un_file_che_non_e_di_woocommerce_viene_rifiutato_con_un_messaggio(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $plan = $this->plan("colonna1,colonna2\na,b\n", $company, $account);

        $this->assertNotNull($plan['fatal']);
    }

    public function test_import_di_un_prodotto_variabile_crea_le_varianti_con_il_delta(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $this->makeAttributes();

        $csv = "Type,SKU,Name,Regular price,Parent,Attribute 1 name,Attribute 1 value(s),Stock\n"
             . "variable,MAGLIA,Maglia,,,Taglia,\"S, M\",\n"
             . "variation,MAGLIA-S,Maglia,20,MAGLIA,Taglia,S,5\n"
             . "variation,MAGLIA-M,Maglia,22,MAGLIA,Taglia,M,\n";

        $this->runImport($csv, $company, $user, $account);

        $l = Listing::where('company_id', $company->id)->with('variants')->firstOrFail();
        $this->assertTrue($l->has_variants);
        $this->assertSame(2000, $l->price_ky);
        $this->assertNull($l->stock_quantity);
        $this->assertEqualsCanonicalizing([0, 200], $l->variants->pluck('price_delta_ky')->all());
        $this->assertEqualsCanonicalizing([5, null], $l->variants->pluck('stock_quantity')->all());
    }

    public function test_variante_con_attributo_o_valore_sconosciuto_blocca_il_prodotto_senza_perdite_silenziose(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $this->makeAttributes();

        $csv = "Type,SKU,Name,Regular price,Parent,Attribute 1 name,Attribute 1 value(s)\n"
             . "variable,M,Maglia,,,Colore,\"Rosso\"\n"
             . "variation,M-R,Maglia,20,M,Colore,Rosso\n"
             . "variable,N,Pantalone,,,Taglia,XXL\n"
             . "variation,N-X,Pantalone,30,N,Taglia,XXL\n";

        $plan = $this->plan($csv, $company, $account);

        $this->assertSame('error', $plan['items'][0]['action']);
        $this->assertSame('error', $plan['items'][1]['action']);
        $this->assertSame(0, Listing::count());
    }

    public function test_reimport_di_un_variabile_aggiorna_prezzi_e_giacenze_delle_varianti(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $this->makeAttributes();
        $head = "Type,SKU,Name,Regular price,Parent,Attribute 1 name,Attribute 1 value(s),Stock\n";
        $this->runImport($head . "variable,M,Maglia,,,Taglia,\"S, M\",\nvariation,M-S,Maglia,20,M,Taglia,S,5\nvariation,M-M,Maglia,22,M,Taglia,M,5\n", $company, $user, $account);

        $this->runImport($head . "variable,M,Maglia,,,Taglia,\"S, M\",\nvariation,M-S,Maglia,21,M,Taglia,S,3\nvariation,M-M,Maglia,22,M,Taglia,M,5\n", $company, $user, $account);

        $l = Listing::with('variants.values')->firstOrFail();
        $this->assertSame(1, Listing::count());
        $this->assertSame(2, $l->variants->count());
        $this->assertSame(2100, $l->price_ky);
        $s = $l->variants->first(fn ($v) => $v->stock_quantity === 3);
        $this->assertSame(0, $s->price_delta_ky);
        $m = $l->variants->first(fn ($v) => $v->stock_quantity === 5);
        $this->assertSame(100, $m->price_delta_ky); // 22 - 21
    }

    public function test_un_prodotto_sospeso_dall_admin_non_si_riattiva_da_file(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        $l = $this->makeListing($company, 'Torta', ['status' => 'suspended', 'external_source' => 'woocommerce', 'external_ref' => 'T']);

        $this->runImport("Type,SKU,Name,Published,Regular price\nsimple,T,Torta,1,20\n", $company, $user, $account);

        $this->assertSame('suspended', $l->fresh()->status);
    }

    public function test_le_immagini_a_indirizzi_interni_non_vengono_scaricate(): void
    {
        [$company, $user, $account] = $this->makeSeller('Alfa');
        \Illuminate\Support\Facades\Http::fake();

        $this->runImport("Type,SKU,Name,Regular price,Images\nsimple,A,Uno,10,\"http://127.0.0.1/a.jpg, http://192.168.1.5/b.png, file:///etc/passwd\"\n", $company, $user, $account, ['images' => true]);

        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertSame([], Listing::firstOrFail()->images);
    }

    // ── Controller: anteprima e conferma ─────────────────────────────────────

    public function test_anteprima_non_scrive_niente_e_la_conferma_importa(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');
        $file = UploadedFile::fake()->createWithContent('p.csv', "Type,SKU,Name,Regular price\nsimple,A,Uno,10\n");

        $response = $this->actingAs($user)->post(route('portal.shop.csv.analyze'), [
            'csv' => $file, 'default_category' => 'informatica',
        ])->assertOk()->assertSee('Anteprima import')->assertSee('Uno');

        $this->assertSame(0, Listing::count());

        $token = $response->viewData('token');
        $this->actingAs($user)->post(route('portal.shop.csv.import'), [
            'token' => $token, 'default_category' => 'informatica',
        ])->assertRedirect(route('portal.shop.csv.index'));

        $this->assertSame(1, Listing::where('company_id', $company->id)->count());
        Storage::disk('local')->assertMissing('listing-csv/' . $user->id . '/' . $token . '.csv');
    }

    public function test_il_token_di_un_altro_utente_non_funziona(): void
    {
        [, $userA] = $this->makeSeller('Alfa');
        [, $userB] = $this->makeSeller('Beta');
        $file = UploadedFile::fake()->createWithContent('p.csv', "Type,SKU,Name,Regular price\nsimple,A,Uno,10\n");

        $token = $this->actingAs($userA)->post(route('portal.shop.csv.analyze'), [
            'csv' => $file, 'default_category' => 'informatica',
        ])->viewData('token');

        $this->actingAs($userB)->post(route('portal.shop.csv.import'), [
            'token' => $token, 'default_category' => 'informatica',
        ])->assertRedirect()->assertSessionHas('portal_error');

        $this->assertSame(0, Listing::count());
    }

    public function test_il_backoffice_apre_la_pagina_con_e_senza_azienda_e_importa_per_conto_suo(): void
    {
        [$company] = $this->makeSeller('Alfa');
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.listings.csv.index'))->assertOk()->assertSee('Azienda');
        $this->actingAs($admin)->get(route('admin.listings.csv.index', ['company_id' => $company->id]))
            ->assertOk()->assertSee('Esporta')->assertSee('Importa da WooCommerce');

        $file = UploadedFile::fake()->createWithContent('p.csv', "Type,SKU,Name,Regular price\nsimple,A,Uno,10\n");
        $token = $this->actingAs($admin)->post(route('admin.listings.csv.analyze'), [
            'company_id' => $company->id, 'csv' => $file, 'default_category' => 'informatica',
        ])->assertOk()->viewData('token');

        $this->actingAs($admin)->post(route('admin.listings.csv.import'), [
            'company_id' => $company->id, 'token' => $token, 'default_category' => 'informatica',
        ])->assertRedirect(route('admin.listings.csv.index', ['company_id' => $company->id]));

        $this->assertSame(1, Listing::where('company_id', $company->id)->count());
    }

    public function test_un_venditore_non_apre_le_rotte_admin(): void
    {
        [$company, $user] = $this->makeSeller('Alfa');

        $this->actingAs($user)->get(route('admin.listings.csv.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.listings.csv.export', ['company_id' => $company->id]))->assertForbidden();
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    /** @return list<array<string,string>> */
    private function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $h = fopen('php://memory', 'r+');
        fwrite($h, $csv);
        rewind($h);
        $head = fgetcsv($h, 0, ',', '"', '');
        $rows = [];
        while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
            $rows[] = array_combine($head, array_pad($r, count($head), ''));
        }

        return $rows;
    }

    private function plan(string $csv, Company $company, Account $account, array $opts = []): array
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $csv);

        return app(WooCommerceImporter::class)->plan($path, $company, $account, $opts + [
            'default_category' => 'informatica', 'default_percentage' => null, 'images' => false,
        ]);
    }

    private function runImport(string $csv, Company $company, User $user, Account $account, array $opts = []): array
    {
        $opts += ['default_category' => 'informatica', 'default_percentage' => null, 'images' => false];
        $plan = $this->plan($csv, $company, $account, $opts);
        $this->assertNull($plan['fatal'], (string) $plan['fatal']);

        return app(WooCommerceImporter::class)->apply($plan, $company, $user, $opts);
    }

    private function makeAttributes(): void
    {
        $a = ListingAttribute::create(['slug' => 'taglia', 'name' => 'Taglia', 'is_active' => true, 'sort_order' => 1]);
        foreach (['S', 'M', 'L'] as $i => $v) {
            ListingAttributeValue::create(['listing_attribute_id' => $a->id, 'slug' => strtolower($v), 'value' => $v, 'is_active' => true, 'sort_order' => $i]);
        }
    }

    private function makeVariableListing(Company $company): Listing
    {
        $this->makeAttributes();
        $l = $this->makeListing($company, 'Maglia', ['price_ky' => 2000, 'has_variants' => true]);
        $taglia = ListingAttribute::where('slug', 'taglia')->first();

        foreach (['S' => [0, 5], 'M' => [200, 3]] as $v => [$delta, $stock]) {
            $variant = ListingVariant::create(['listing_id' => $l->id, 'price_delta_ky' => $delta, 'stock_quantity' => $stock, 'is_active' => true]);
            $variant->values()->sync([ListingAttributeValue::where('listing_attribute_id', $taglia->id)->where('value', $v)->value('id')]);
        }

        return $l->load('variants');
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'admin-' . Str::random(6) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'company_id' => null, 'role' => 'admin',
            'is_active' => true, 'is_super_admin' => true, 'email_verified_at' => now(), 'contract_signed_at' => now(),
        ]);
    }

    /** @return array{0: Company, 1: User, 2: Account} */
    private function makeSeller(string $nome): array
    {
        $slug = Str::slug($nome) . '-' . Str::random(6);

        $company = Company::create([
            'name' => $nome, 'slug' => $slug, 'email' => $slug . '@test.test', 'status' => 'active',
            'kyc_status' => 'approved', 'currency_code' => 'KY', 'sector' => 'informatica', 'description' => 'Azienda di test',
        ]);

        $account = Account::create([
            'company_id' => $company->id, 'owner_type' => 'company', 'type' => 'member', 'status' => 'active',
            'available_balance' => 0, 'is_system_account' => false,
        ]);

        $user = User::create([
            'name' => 'Titolare ' . $nome, 'email' => 'owner-' . Str::random(8) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'company', 'company_id' => $company->id, 'role' => 'owner',
            'is_active' => true, 'is_super_admin' => false, 'email_verified_at' => now(), 'contract_signed_at' => now(),
        ]);

        return [$company->fresh(), $user->fresh(), $account->fresh()];
    }

    private function makeListing(Company $company, string $titolo, array $extra = []): Listing
    {
        return Listing::create(array_merge([
            'company_id'         => $company->id,
            'created_by_user_id' => User::query()->where('company_id', $company->id)->value('id'),
            'title'              => $titolo,
            'description'        => 'Descrizione di ' . $titolo,
            'category'           => 'informatica',
            'price_ky'           => 5000,
            'ky_percentage'      => 100,
            'status'             => 'active',
            'delivery_type'      => Listing::DELIVERY_TYPE_SERVIZIO,
        ], $extra));
    }
}
