<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use App\Models\WebAuthnCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SoftwarePasskey;
use Tests\TestCase;

/**
 * Le passkey (WebAuthn), da cima a fondo, con un autenticatore finto.
 *
 * Perche' esistono: il codice passkey non aveva nemmeno un test, e la
 * libreria web-auth/webauthn-lib e' passata dalla 4.9 alla 5.x (7 avvisi di
 * sicurezza). Un salto di versione maggiore su codice che decide chi entra
 * nel conto di chi non si fa a occhio.
 *
 * Due categorie di test:
 *  - il percorso felice di ogni flusso (registrazione, login, cambio profilo,
 *    conferma step-up);
 *  - le porte che DEVONO restare chiuse (challenge sbagliata, origine
 *    sbagliata, firma manomessa, contatore che non avanza, passkey di un altro).
 *
 * In piu' c'e' la prova che conta di piu' per chi ha gia' registrato la
 * passkey: una credenziale salvata dalla 4.9 (tests/Fixtures/webauthn) deve
 * continuare ad aprire la porta dopo l'aggiornamento.
 */
class WebAuthnPasskeyTest extends TestCase
{
    use RefreshDatabase;

    private const HOST   = 'kmoney.test';
    private const ORIGIN = 'https://kmoney.test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', self::ORIGIN);
    }

    // =========================================================================
    // 1. Registrazione
    // =========================================================================

    public function test_registrazione_salva_la_passkey(): void
    {
        $user = $this->utente();

        $passkey = $this->registra($user);

        $cred = WebAuthnCredential::where('user_id', $user->id)->first();
        $this->assertNotNull($cred);
        $this->assertSame($passkey->credentialIdB64(), $cred->credential_id);
    }

    public function test_registrare_due_volte_lo_stesso_dispositivo_e_rifiutato(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);

        $options = $this->actingAsWithSession($user)
            ->postJson(route('webauthn.register.options'))->assertOk()->json();

        $this->actingAsWithSession($user, session()->all())
            ->postJson(route('webauthn.register.verify'), $passkey->register($options, self::ORIGIN))
            ->assertStatus(422);

        $this->assertSame(1, WebAuthnCredential::count());
    }

    public function test_registrazione_con_challenge_sbagliata_e_rifiutata(): void
    {
        $user = $this->utente();

        $options = $this->actingAsWithSession($user)
            ->postJson(route('webauthn.register.options'))->assertOk()->json();
        $sessione = session()->all();

        $body = SoftwarePasskey::generate()->register($options, self::ORIGIN, null, [
            'challenge' => SoftwarePasskey::b64(random_bytes(32)),
        ]);

        $this->actingAsWithSession($user, $sessione)
            ->postJson(route('webauthn.register.verify'), $body)
            ->assertStatus(422);

        $this->assertSame(0, WebAuthnCredential::count());
    }

    public function test_registrazione_da_un_altro_sito_e_rifiutata(): void
    {
        $user = $this->utente();

        $options = $this->actingAsWithSession($user)
            ->postJson(route('webauthn.register.options'))->assertOk()->json();
        $sessione = session()->all();

        $body = SoftwarePasskey::generate()->register($options, 'https://sito-truffa.test');

        $this->actingAsWithSession($user, $sessione)
            ->postJson(route('webauthn.register.verify'), $body)
            ->assertStatus(422);

        $this->assertSame(0, WebAuthnCredential::count());
    }

    public function test_registrazione_senza_sessione_di_opzioni_e_rifiutata(): void
    {
        $user = $this->utente();

        $body = SoftwarePasskey::generate()->register([
            'rp'        => ['id' => self::HOST],
            'challenge' => SoftwarePasskey::b64(random_bytes(32)),
        ], self::ORIGIN);

        $this->actingAsWithSession($user)
            ->postJson(route('webauthn.register.verify'), $body)
            ->assertStatus(422);
    }

    // =========================================================================
    // 2. Login
    // =========================================================================

    public function test_login_con_passkey_rilevabile_senza_email(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);
        auth()->logout();

        [$options, $sessione] = $this->loginOptions();

        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
            ->assertOk()
            ->assertJsonStructure(['redirect']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(WebAuthnCredential::first()->last_used_at);
    }

    /**
     * Le passkey di iCloud e di Google sono "sincronizzate": il telefono accende
     * i flag BE/BS. La 5.x li controlla con piu' rigore, ed e' il caso piu'
     * comune tra gli utenti veri.
     */
    public function test_login_con_passkey_sincronizzata_icloud_google(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user, synced: true);
        auth()->logout();

        foreach ([1, 2] as $giro) {
            [$options, $sessione] = $this->loginOptions();
            $this->withSession($sessione)
                ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
                ->assertOk();
            auth()->logout();
        }
    }

    public function test_login_con_passkey_sincronizzata_che_cambia_i_flag_e_rifiutato(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user, synced: true);
        auth()->logout();

        // stessa chiave, ma ora dichiara di NON essere sincronizzabile: non e' piu' lei
        $passkey->synced = false;

        [$options, $sessione] = $this->loginOptions();
        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
            ->assertStatus(401);

        $this->assertGuest();
    }

    public function test_login_con_email_propone_solo_le_passkey_di_quell_utente(): void
    {
        $user    = $this->utente();
        $altro   = $this->utente();
        $passkey = $this->registra($user);
        $this->registra($altro);
        auth()->logout();

        [$options, $sessione] = $this->loginOptions(['email' => $user->email]);

        $this->assertCount(1, $options['allowCredentials']);
        $this->assertSame($passkey->credentialIdB64(), $options['allowCredentials'][0]['id']);

        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_con_email_senza_passkey_risponde_404(): void
    {
        $user = $this->utente();

        $this->postJson(route('webauthn.login.options'), ['email' => $user->email])
            ->assertStatus(404);
    }

    public function test_login_il_contatore_aumenta_a_ogni_accesso(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);
        auth()->logout();

        foreach ([1, 2, 3] as $giro) {
            [$options, $sessione] = $this->loginOptions();
            $this->withSession($sessione)
                ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
                ->assertOk();
            auth()->logout();
        }

        $salvato = json_decode(WebAuthnCredential::first()->credential_source, true);
        $this->assertSame(3, (int) $salvato['counter']);
    }

    public function test_login_con_contatore_che_non_avanza_e_rifiutato(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);
        auth()->logout();

        // primo accesso: contatore 5
        [$options, $sessione] = $this->loginOptions();
        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN, ['counter' => 5]))
            ->assertOk();
        auth()->logout();

        // secondo accesso con contatore 5 di nuovo: e' una passkey clonata
        [$options, $sessione] = $this->loginOptions();
        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN, ['counter' => 5]))
            ->assertStatus(401);

        $this->assertGuest();
    }

    /**
     * @dataProvider difettiDiLogin
     */
    public function test_login_con_risposta_manomessa_e_rifiutato(array $difetto): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);
        auth()->logout();

        [$options, $sessione] = $this->loginOptions();

        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN, $difetto))
            ->assertStatus(401);

        $this->assertGuest();
    }

    public static function difettiDiLogin(): array
    {
        return [
            'firma manomessa'          => [['bad_signature' => true]],
            'origine di un altro sito' => [['origin' => 'https://sito-truffa.test']],
            'challenge sbagliata'      => [['challenge' => SoftwarePasskey::b64(str_repeat('x', 32))]],
            'dominio (rpId) sbagliato' => [['rp_id' => 'sito-truffa.test']],
            'senza verifica utente'    => [['uv' => false]],
            'senza presenza utente'    => [['up' => false]],
        ];
    }

    public function test_login_con_passkey_di_un_altro_utente_e_rifiutato(): void
    {
        $vittima = $this->utente();
        $ladro   = $this->utente();
        $this->registra($vittima);
        $passkeyLadro = $this->registra($ladro);
        auth()->logout();

        // il ladro firma con la SUA passkey ma dichiara di essere la vittima
        [$options, $sessione] = $this->loginOptions();

        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkeyLadro->assert($options, (string) $vittima->id, self::ORIGIN))
            ->assertStatus(401);

        $this->assertGuest();
    }

    public function test_login_con_passkey_sconosciuta_e_rifiutato(): void
    {
        $user = $this->utente();
        $this->registra($user);
        auth()->logout();

        [$options, $sessione] = $this->loginOptions();

        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), SoftwarePasskey::generate()->assert($options, (string) $user->id, self::ORIGIN))
            ->assertStatus(401);

        $this->assertGuest();
    }

    public function test_la_challenge_vale_una_volta_sola(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);
        auth()->logout();

        [$options, $sessione] = $this->loginOptions();
        $risposta = $passkey->assert($options, (string) $user->id, self::ORIGIN);

        $this->withSession($sessione)->postJson(route('webauthn.login.verify'), $risposta)->assertOk();
        auth()->logout();

        // stessa risposta rigiocata: la sessione di opzioni e' gia' stata consumata
        $this->postJson(route('webauthn.login.verify'), $risposta)->assertStatus(422);
        $this->assertGuest();
    }

    // =========================================================================
    // 3. Cambio profilo e conferma (step-up)
    // =========================================================================

    public function test_cambio_profilo_con_passkey_di_un_altro_profilo(): void
    {
        $a = $this->utente();
        $b = $this->utente();
        $this->registra($a);
        $passkeyB = $this->registra($b);

        $options = $this->actingAsWithSession($a)
            ->postJson(route('webauthn.switch.options'))->assertOk()->json();

        $this->actingAsWithSession($a, session()->all())
            ->postJson(route('webauthn.switch.verify'), $passkeyB->assert($options, (string) $b->id, self::ORIGIN))
            ->assertOk()
            ->assertJsonStructure(['redirect', 'profile_name']);

        $this->assertAuthenticatedAs($b);
    }

    public function test_cambio_profilo_sullo_stesso_utente_non_cambia_niente(): void
    {
        $a       = $this->utente();
        $passkey = $this->registra($a);

        $options = $this->actingAsWithSession($a)
            ->postJson(route('webauthn.switch.options'))->assertOk()->json();

        $this->actingAsWithSession($a, session()->all())
            ->postJson(route('webauthn.switch.verify'), $passkey->assert($options, (string) $a->id, self::ORIGIN))
            ->assertOk()
            ->assertJson(['same_user' => true]);
    }

    public function test_conferma_step_up_con_passkey_segna_la_sessione_verificata(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);

        $options = $this->actingAsWithSession($user)
            ->getJson(route('webauthn.confirm.options'))->assertOk()->json();

        $this->actingAsWithSession($user, session()->all())
            ->postJson(route('webauthn.confirm.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
            ->assertOk()
            ->assertJson(['verified' => true]);
    }

    public function test_conferma_step_up_con_firma_manomessa_e_rifiutata(): void
    {
        $user    = $this->utente();
        $passkey = $this->registra($user);

        $options = $this->actingAsWithSession($user)
            ->getJson(route('webauthn.confirm.options'))->assertOk()->json();

        $this->actingAsWithSession($user, session()->all())
            ->postJson(route('webauthn.confirm.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN, ['bad_signature' => true]))
            ->assertStatus(401)
            ->assertJsonMissing(['verified' => true]);
    }

    public function test_conferma_step_up_senza_passkey_risponde_404(): void
    {
        $this->actingAsWithSession($this->utente())
            ->getJson(route('webauthn.confirm.options'))
            ->assertStatus(404);
    }

    // =========================================================================
    // 4. Gestione dispositivi
    // =========================================================================

    public function test_si_puo_togliere_solo_la_propria_passkey(): void
    {
        $a = $this->utente();
        $b = $this->utente();
        $this->registra($a);
        $this->registra($b);

        $credB = WebAuthnCredential::where('user_id', $b->id)->first();

        $this->actingAsWithSession($a)
            ->deleteJson(route('webauthn.credentials.delete', $credB->id))
            ->assertNotFound();

        $this->assertSame(2, WebAuthnCredential::count());
    }

    // =========================================================================
    // 5. Le passkey GIA' salvate dalla vecchia libreria (4.9) devono funzionare
    // =========================================================================

    /**
     * La fixture e' stata generata con web-auth/webauthn-lib 4.9.3 (vedi
     * test_genera_la_fixture_della_vecchia_libreria): e' esattamente quello che
     * c'e' oggi nella colonna credential_source in produzione. Dopo
     * l'aggiornamento DEVE continuare a funzionare, altrimenti ogni utente che
     * ha gia' registrato la passkey si ritrova chiuso fuori.
     */
    public static function tipiDiPasskeyLegacy(): array
    {
        return [
            'passkey del dispositivo'           => ['plain'],
            'passkey sincronizzata iCloud/Google' => ['synced'],
        ];
    }

    /**
     * @dataProvider tipiDiPasskeyLegacy
     */
    public function test_una_passkey_salvata_dalla_4_9_apre_ancora_la_porta(string $tipo): void
    {
        $f = $this->leggiFixture($tipo);

        $user = $this->utente($f['user_id']);
        WebAuthnCredential::create([
            'user_id'           => $user->id,
            'credential_id'     => $f['credential_id'],
            'credential_source' => $f['credential_source'],
            'name'              => 'legacy',
        ]);

        $passkey = SoftwarePasskey::restore($f['credential_id'], $f['private_pem'], $f['counter'], $f['synced']);

        // login discoverable
        [$options, $sessione] = $this->loginOptions();
        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
            ->assertOk();
        $this->assertAuthenticatedAs($user);

        // e anche la conferma step-up
        $options = $this->getJson(route('webauthn.confirm.options'))->assertOk()->json();
        $this->withSession(session()->all())
            ->postJson(route('webauthn.confirm.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN))
            ->assertOk();

        // il contatore salvato e' avanzato
        $salvato = json_decode(WebAuthnCredential::first()->credential_source, true);
        $this->assertSame($f['counter'] + 2, (int) $salvato['counter']);
    }

    /**
     * @dataProvider tipiDiPasskeyLegacy
     */
    public function test_una_passkey_salvata_dalla_4_9_rifiuta_ancora_il_contatore_vecchio(string $tipo): void
    {
        $f = $this->leggiFixture($tipo);

        $user = $this->utente($f['user_id']);
        WebAuthnCredential::create([
            'user_id'           => $user->id,
            'credential_id'     => $f['credential_id'],
            'credential_source' => $f['credential_source'],
            'name'              => 'legacy',
        ]);

        $passkey = SoftwarePasskey::restore($f['credential_id'], $f['private_pem'], $f['counter'], $f['synced']);

        [$options, $sessione] = $this->loginOptions();
        $this->withSession($sessione)
            ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN, ['counter' => $f['counter']]))
            ->assertStatus(401);

        $this->assertGuest();
    }

    /**
     * Si lancia SOLO a mano, con la 4.9.3 installata, per rigenerare la
     * fixture:  WEBAUTHN_DUMP_FIXTURE=1 php artisan test --filter=genera_la_fixture
     */
    public function test_genera_la_fixture_della_vecchia_libreria(): void
    {
        if (! env('WEBAUTHN_DUMP_FIXTURE')) {
            $this->markTestSkipped('Solo a mano, con la libreria 4.9 installata.');
        }

        $fixtures = [];

        foreach (['plain' => [4242, false], 'synced' => [4243, true]] as $tipo => [$id, $synced]) {
            $user    = $this->utente($id);
            $passkey = $this->registra($user, $synced);
            auth()->logout();

            // un paio di accessi veri, cosi' il contatore salvato non e' zero
            foreach ([1, 2] as $giro) {
                [$options, $sessione] = $this->loginOptions();
                $this->withSession($sessione)
                    ->postJson(route('webauthn.login.verify'), $passkey->assert($options, (string) $user->id, self::ORIGIN, ['counter' => $giro * 7]))
                    ->assertOk();
                auth()->logout();
            }

            $cred = WebAuthnCredential::where('user_id', $user->id)->first();

            $fixtures[$tipo] = [
                'user_id'           => $user->id,
                'credential_id'     => $cred->credential_id,
                'credential_source' => $cred->credential_source,
                'private_pem'       => $passkey->privatePem(),
                'counter'           => 14,
                'synced'            => $synced,
            ];
        }

        @mkdir(base_path('tests/Fixtures/webauthn'), 0777, true);
        file_put_contents(base_path('tests/Fixtures/webauthn/legacy_4_9.json'), json_encode([
            'generata_con' => 'web-auth/webauthn-lib 4.9.3',
            'passkey'      => $fixtures,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->assertFileExists(base_path('tests/Fixtures/webauthn/legacy_4_9.json'));
    }

    // =========================================================================
    // Aiuti
    // =========================================================================

    private function leggiFixture(string $tipo): array
    {
        $path = base_path('tests/Fixtures/webauthn/legacy_4_9.json');
        $this->assertFileExists($path, 'Manca la fixture: va generata con la 4.9 (vedi test_genera_la_fixture).');

        return json_decode(file_get_contents($path), true)['passkey'][$tipo];
    }

    private function utente(?int $id = null): User
    {
        $user = new User([
            'name'                => 'Mario Rossi',
            'email'               => 'utente-' . Str::random(8) . '@test.test',
            'password'            => 'secret123',
            'account_holder_type' => 'private',
            'role'                => 'private-owner',
            'is_active'           => true,
            'is_super_admin'      => false,
            'email_verified_at'   => now(),
            'contract_signed_at'  => now(),
        ]);
        if ($id) {
            $user->id = $id;
        }
        $user->save();

        Account::create([
            'owner_user_id'     => $user->id,
            'owner_type'        => 'private',
            'type'              => 'member',
            'status'            => 'active',
            'available_balance' => 0,
        ]);

        return $user->fresh();
    }

    /** Registra una passkey vera (con l'autenticatore finto) per l'utente. */
    private function registra(User $user, bool $synced = false): SoftwarePasskey
    {
        $options = $this->actingAsWithSession($user)
            ->postJson(route('webauthn.register.options'))->assertOk()->json();

        $passkey = SoftwarePasskey::generate($synced);

        $this->actingAsWithSession($user, session()->all())
            ->postJson(route('webauthn.register.verify'), $passkey->register($options, self::ORIGIN))
            ->assertOk()
            ->assertJson(['success' => true]);

        return $passkey;
    }

    /** @return array{0: array, 1: array} opzioni di login + sessione da riportare nella richiesta successiva */
    private function loginOptions(array $payload = []): array
    {
        $options = $this->postJson(route('webauthn.login.options'), $payload)->assertOk()->json();

        return [$options, session()->all()];
    }
}
