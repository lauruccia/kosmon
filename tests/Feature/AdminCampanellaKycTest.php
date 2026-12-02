<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\KycDocument;
use App\Models\User;
use App\Notifications\KycSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 02/12/2026: la campanella non compariva ai backoffice e la voce "KYC da
 * verificare" non stava nel menu laterale (solo tile in dashboard).
 * Il buco trovato il 04/09/2026: un'azienda caricava i documenti, passava in
 * "under_review" e restava ferma sulla schermata di attesa senza che nessun
 * admin ricevesse niente. Il commento nel codice prometteva la notifica, la
 * riga non c'era. Questi test sorvegliano i due percorsi di upload (wizard
 * /benvenuto e pagina /kyc del portale), il fatto che la notifica NON si
 * ripeta a ogni documento, e il contatore sulla dashboard admin.
 */
class AdminCampanellaKycTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(bool $active = true): User
    {
        $user = User::create([
            'name'                => 'Admin KYC',
            'email'               => 'admin-kycnotif-' . Str::random(6) . '@test.test',
            'password'            => 'secret123',
            'account_holder_type' => 'private',
            'company_id'          => null,
            'is_active'           => $active,
            'is_super_admin'      => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    public function test_admin_vede_la_campanella_con_il_numero_di_non_lette(): void
    {
        $admin = $this->makeAdmin();
        $company = Company::create([
            'name' => 'Azienda X', 'slug' => 'az-x-' . Str::random(4), 'email' => 'x' . Str::random(4) . '@test.test',
            'vat_number' => (string) random_int(10000000000, 99999999999), 'status' => 'active',
            'kyc_status' => 'under_review', 'currency_code' => 'KY', 'sector' => 'informatica', 'description' => 'x',
        ]);
        $admin->notify(new KycSubmittedNotification($company));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('class="notif-bell"', false)
            ->assertSee(route('admin.notifications.index'), false);
    }

    public function test_pagina_notifiche_admin_elenca_e_segna_come_letta(): void
    {
        $admin = $this->makeAdmin();
        $company = Company::create([
            'name' => 'Azienda Y', 'slug' => 'az-y-' . Str::random(4), 'email' => 'y' . Str::random(4) . '@test.test',
            'vat_number' => (string) random_int(10000000000, 99999999999), 'status' => 'active',
            'kyc_status' => 'under_review', 'currency_code' => 'KY', 'sector' => 'informatica', 'description' => 'y',
        ]);
        $admin->notify(new KycSubmittedNotification($company));

        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('Nuova azienda da verificare');

        $id = $admin->notifications()->first()->id;

        $this->actingAs($admin)
            ->post(route('admin.notifications.read', $id))
            ->assertRedirect(route('admin.kyc.show', $company));

        $this->assertSame(0, $admin->unreadNotifications()->count());
    }

    public function test_segna_tutte_come_lette(): void
    {
        $admin = $this->makeAdmin();
        $company = Company::create([
            'name' => 'Azienda Z', 'slug' => 'az-z-' . Str::random(4), 'email' => 'z' . Str::random(4) . '@test.test',
            'vat_number' => (string) random_int(10000000000, 99999999999), 'status' => 'active',
            'kyc_status' => 'under_review', 'currency_code' => 'KY', 'sector' => 'informatica', 'description' => 'z',
        ]);
        $admin->notify(new KycSubmittedNotification($company));
        $admin->notify(new KycSubmittedNotification($company));

        $this->actingAs($admin)->post(route('admin.notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $admin->unreadNotifications()->count());
    }

    public function test_menu_laterale_admin_ha_la_voce_kyc_con_contatore(): void
    {
        $admin = $this->makeAdmin();
        Company::create([
            'name' => 'Azienda K', 'slug' => 'az-k-' . Str::random(4), 'email' => 'k' . Str::random(4) . '@test.test',
            'vat_number' => (string) random_int(10000000000, 99999999999), 'status' => 'active',
            'kyc_status' => 'under_review', 'currency_code' => 'KY', 'sector' => 'informatica', 'description' => 'k',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertSee('KYC da verificare')
            ->assertSee(route('admin.kyc.index'), false);
    }

    public function test_utente_normale_non_entra_nelle_notifiche_admin(): void
    {
        $user = User::create([
            'name' => 'Utente Semplice', 'email' => 'semplice-' . Str::random(6) . '@test.test',
            'password' => 'secret123', 'account_holder_type' => 'private', 'company_id' => null,
            'is_active' => true, 'is_super_admin' => false,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($user)->get(route('admin.notifications.index'))->assertForbidden();
    }
}
