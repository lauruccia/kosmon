<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\OAuth\AuthorizationController as OAuthAuthorizationController;
use App\Http\Controllers\OAuth\MandateConsentController;
use App\Http\Controllers\ConnectedAppsController;
use App\Http\Controllers\MandateSubscriptionsController;
use App\Http\Controllers\ShippingAddressController;
use App\Http\Controllers\WebAuthnController;
use App\Http\Controllers\SubAccountInvitationController;
use App\Http\Controllers\SubAccountLimitRequestController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminSectorController;
use App\Http\Controllers\AdminListingAttributeController;
use App\Http\Controllers\AdminListingCategoryController;
use App\Http\Controllers\AdminListingOfferController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\CashbackRuleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrokerController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\IncassoQrController;
use App\Http\Controllers\NfcPaymentController;
use App\Http\Controllers\SonicPaymentController;
use App\Http\Controllers\PaymentHandlerController;
use App\Http\Controllers\CodePaymentController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\ScheduledPaymentController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\MlmPaymentDetailController;
use App\Http\Controllers\MlmPortalController;
use App\Http\Controllers\CompanyReportController;
use App\Http\Controllers\MlmAgentRequestController;
use App\Http\Controllers\MlmAgentContractController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\TextPaymentRequestController;
use App\Http\Controllers\PaymentLinkController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PaymentRequestController;
use App\Http\Controllers\KycController;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ListingVariantController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\Admin\CompanyPaymentGatewayController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PaymentPlanController;
use App\Http\Controllers\NettingController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\StepUpController;
use App\Http\Controllers\KyCardController;
use App\Http\Controllers\KyCardCartController;
use App\Http\Controllers\AgentCodeFeeController;
use App\Http\Controllers\CompanyAccountFeeController;
use App\Http\Controllers\RegistrationFeeController;
use App\Http\Controllers\QuoteAdminController;
use App\Http\Controllers\AdminKyCardController;
use App\Http\Controllers\AdminPlanController;
use App\Http\Controllers\PlanSubscriptionController;
use App\Http\Controllers\BalanceAlertController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginLogController;
use App\Http\Controllers\ReceiptController;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use App\Http\Controllers\NotificationPreferencesController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\AdminFeeController;
use App\Http\Controllers\AdminBroadcastController;
use App\Http\Controllers\Admin\AdminNfcCardController;
use App\Http\Controllers\Admin\MlmController;
use App\Http\Controllers\Admin\MlmMetricGrantController;
use App\Http\Controllers\Admin\MlmSettingsController;
use App\Http\Controllers\Admin\MlmSimulatorController;
use App\Http\Controllers\Admin\MlmPayoutController;
use App\Http\Controllers\Admin\MlmEarningsReportController;
use App\Http\Controllers\Admin\MlmAgentRequestController as AdminMlmAgentRequestController;
use App\Http\Controllers\Admin\CompanyReportController as AdminCompanyReportController;
use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\CompanyEcommerceController;
use App\Http\Controllers\Admin\CreditLimitController;
use App\Http\Controllers\Admin\EmissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ContractController as AdminContractController;
use App\Http\Controllers\Admin\WebhookController as AdminWebhookController;
use App\Http\Controllers\Admin\TestDataPurgeController;
use App\Http\Controllers\NfcCardController;
use App\Http\Controllers\NfcCardPaymentController;
use App\Http\Controllers\StaticNfcController;
use App\Http\Controllers\StorageFileController;
use App\Http\Controllers\SendPaymentController;
use App\Http\Controllers\MerchantKitController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\MerchantReportController;

Route::get('/', [HomeController::class, 'index'])->name('home');

// Refresh CSRF token (usato dalla PWA quando la sessione scade)
Route::get('/csrf-refresh', fn() => response()->json(['token' => csrf_token()]))->name('csrf.refresh');


// -- Card NFC statica esercente (es. ristorante) — URL programmato nel tag --
// Il cliente avvicina il telefono → browser apre questa pagina pubblica →
// se non loggato viene mandato al login (con intended URL) → poi paga.
Route::get('/paga/{kyAccountNumber}', [StaticNfcController::class, 'pay'])
    ->name('nfc.static.pay')
    ->where('kyAccountNumber', 'KY[BP]?[A-Z0-9]{13,14}');

// -- Landing NFC card (apertura URL dal chip) ----------------------------
Route::get('/nfc/{uuid}', [NfcCardPaymentController::class, 'scanLanding'])->name('nfc.card.scan-landing');

// -- Autorizzazione pagamento Card NFC (accessibile anche via URL firmato) --
Route::get('/nfc/card/authorize/{nonce}', [NfcCardPaymentController::class, 'authorizeForm'])->name('nfc.card.authorize');
Route::post('/nfc/card/authorize/{nonce}', [NfcCardPaymentController::class, 'authorize'])->name('nfc.card.authorize.post');


// ── Centro assistenza (pubblico) ─────────────────────────────────────────────
Route::get('/assistenza', [HelpController::class, 'index'])->name('help.index');
Route::post('/assistenza/contatto', [HelpController::class, 'contact'])->name('help.contact')->middleware('throttle:5,3');

// ── Documenti legali (pubblici) ───────────────────────────────────────────────
Route::get('/legale/contratto', [LegalController::class, 'contract'])->name('legal.contract');
Route::get('/legale/aml-kyc',   [LegalController::class, 'amlKyc'])->name('legal.aml-kyc');
Route::get('/legale/limiti',    [LegalController::class, 'limits'])->name('legal.limits');
Route::get('/legale/reclami',   [LegalController::class, 'complaints'])->name('legal.complaints');

// ── File pubblici caricati (loghi, banner, branding) ─────────────────────────
// Fallback quando il symlink public/storage non esiste (hosting condiviso con
// webroot public_html separata dall'app): il webserver non trova il file
// statico e la richiesta arriva qui. In locale il symlink c'è e questa route
// non viene mai usata.
Route::get('/storage/{path}', StorageFileController::class)
    ->where('path', '.+')
    ->name('storage.serve');

// ── OpenAPI spec (pubblico) ───────────────────────────────────────────────────
Route::get('/api/openapi.json', [DocsController::class, 'openApiJson'])->name('api.openapi-json');


// Health check pubblico minimale. I dettagli infrastrutturali richiedono HEALTH_CHECK_TOKEN.
Route::get('/health', function () {
    $checks = [];
    $overallOk = true;

    // Database
    try {
        \Illuminate\Support\Facades\DB::connection()->getPdo();
        $checks['database'] = 'ok';
    } catch (\Throwable $e) {
        $checks['database'] = 'error';
        $overallOk = false;
    }

    // Cache (usa il driver configurato — redis in prod, database in dev)
    try {
        $cacheKey = '_health_' . uniqid();
        \Illuminate\Support\Facades\Cache::put($cacheKey, 1, 10);
        $hit = \Illuminate\Support\Facades\Cache::get($cacheKey) === 1;
        \Illuminate\Support\Facades\Cache::forget($cacheKey);
        $checks['cache'] = $hit ? 'ok' : 'error';
        if (!$hit) $overallOk = false;
    } catch (\Throwable) {
        $checks['cache'] = 'error';
        $overallOk = false;
    }

    // Redis (solo se configurato come driver)
    $redisDriver = config('database.redis.client');
    $cacheStore  = config('cache.default');
    $queueConn   = config('queue.default');
    $usesRedis   = in_array('redis', [$cacheStore, $queueConn], true);

    if ($usesRedis) {
        try {
            \Illuminate\Support\Facades\Redis::ping();
            $checks['redis'] = 'ok';
        } catch (\Throwable) {
            $checks['redis'] = 'error';
            $overallOk = false;
        }
    } else {
        $checks['redis'] = 'not_configured';
    }

    // Queue worker — verifica che ci sia almeno un job processato di recente
    // (presenza tabella jobs e failed_jobs — indica che il worker e' attivo)
    try {
        $failedRecent = \Illuminate\Support\Facades\DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subMinutes(5))
            ->count();
        $checks['queue_failed_recent'] = $failedRecent > 0
            ? 'warning:' . $failedRecent . '_failed_in_last_5min'
            : 'ok';
    } catch (\Throwable) {
        $checks['queue_failed_recent'] = 'unknown';
    }

    // Config safety — APP_DEBUG non deve essere attivo in produzione
    $checks['config_debug'] = (app()->environment('production') && config('app.debug'))
        ? 'warning:debug_enabled_in_production'
        : 'ok';

    // Dead-man's switch sulla rete di sicurezza contabile: la verifica integrità
    // deve girare almeno ogni ora (scheduler). Se l'heartbeat manca o è più vecchio
    // di 2h, il cron potrebbe essere fermo e gli invarianti non vengono più
    // controllati in silenzio. Warning soft: segnalato ma non forza 503.
    try {
        $hbPath = storage_path('app/accounting-last-run.txt');
        if (is_file($hbPath)) {
            $lastRun = \Illuminate\Support\Carbon::parse(trim((string) @file_get_contents($hbPath)));
            $ageMinutes = (int) $lastRun->diffInMinutes(now());
            $checks['accounting_integrity_freshness'] = $ageMinutes > 120
                ? 'warning:last_run_' . $ageMinutes . 'min_ago'
                : 'ok';
        } else {
            $checks['accounting_integrity_freshness'] = 'unknown:no_heartbeat';
        }
    } catch (\Throwable) {
        $checks['accounting_integrity_freshness'] = 'unknown';
    }

    $status = $overallOk ? 'ok' : 'degraded';
    $payload = [
        'status'    => $status,
        'timestamp' => now()->toIso8601String(),
    ];

    $token = (string) config('services.health.token');
    if ($token !== '' && request()->bearerToken() && hash_equals($token, request()->bearerToken())) {
        $payload['checks'] = $checks;
    }

    return response()->json($payload, $overallOk ? 200 : 503);
})->name('health');

// Pagine legali e pubbliche — no auth
Route::get('/privacy', fn() => view('legal.privacy'))->name('legal.privacy');
Route::get('/termini', fn() => view('legal.terms'))->name('legal.terms');
Route::get('/cookie-policy', fn() => view('legal.cookies'))->name('legal.cookies');
Route::get('/contact', fn() => redirect('/#contact'))->name('contact');

// Avvio del pagamento di una richiesta da parte di un'applicazione del circuito
// (Lamèss): aperta a tutti, decide da sola se mandare al login o alla richiesta.
Route::get('/pay/{token}/inizia', [PaymentRequestController::class, 'start'])->name('portal.pay-request.start')->middleware('throttle:30,1');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt')->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store')->middleware('throttle:5,1');

    Route::get('/forgot-password', fn () => view('auth.forgot-password'))->name('password.request');

    Route::post('/forgot-password', function (Request $request) {
        $request->validate(['email' => ['required', 'email']]);
        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Password reset mail failed: ' . $e->getMessage());
            return back()->withInput()->withErrors(['email' => __('Impossibile inviare la mail. Riprova tra qualche minuto o contatta il supporto.')]);
        }
        return match ($status) {
            Password::RESET_LINK_SENT => back()->with('status', __('Ti abbiamo inviato un link per reimpostare la password.')),
            Password::INVALID_USER    => back()->withInput()->withErrors(['email' => __('Nessun account trovato con questa email.')]),
            Password::RESET_THROTTLED => back()->withInput()->withErrors(['email' => __('Troppe richieste. Attendi qualche minuto prima di riprovare.')]),
            default                   => back()->withInput()->withErrors(['email' => __('Errore imprevisto. Riprova.')]),
        };
    })->name('password.email');

    Route::get('/reset-password/{token}', function (string $token, Request $request) {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    })->name('password.reset');

    Route::post('/reset-password', function (Request $request) {
        $request->validate([
            'token'    => ['required'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'min:8', 'confirmed'],
        ]);
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill(['password' => Hash::make($password)])
                     ->setRememberToken(Str::random(60));
                $user->save();
                event(new PasswordReset($user));
            }
        );
        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('portal_success', 'Password reimpostata correttamente.')
            : back()->withInput()->withErrors(['email' => __($status)]);
    })->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ── WebAuthn (Passkey / impronta) ─────────────────────────────────────────────
// Endpoint guest: challenge e verifica per il login
Route::middleware(['throttle:10,1'])->group(function () {
    Route::post('/webauthn/login/options', [WebAuthnController::class, 'loginOptions'])->name('webauthn.login.options');
    Route::post('/webauthn/login/verify',  [WebAuthnController::class, 'loginVerify'])->name('webauthn.login.verify');
});

// Endpoint autenticati: registrazione e gestione dispositivi
Route::middleware(['auth', 'verified', 'twofactor', 'onboarding', 'agent.contract', 'contract'])->prefix('webauthn')->name('webauthn.')->group(function () {
    Route::post('/register/options',   [WebAuthnController::class, 'registerOptions'])->name('register.options');
    Route::post('/register/verify',    [WebAuthnController::class, 'registerVerify'])->name('register.verify');
    Route::get('/credentials',         [WebAuthnController::class, 'listCredentials'])->name('credentials');
    Route::delete('/credentials/{id}', [WebAuthnController::class, 'deleteCredential'])->name('credentials.delete');
    Route::post('/switch/options',     [WebAuthnController::class, 'switchOptions'])->name('switch.options');
    Route::post('/switch/verify',      [WebAuthnController::class, 'switchVerify'])->name('switch.verify');
    // Conferma operazione sensibile (step-up) via biometria/passkey
    Route::get('/confirm/options',     [WebAuthnController::class, 'confirmOptions'])->name('confirm.options');
    Route::post('/confirm/verify',     [WebAuthnController::class, 'confirmVerify'])->name('confirm.verify');
});
// ─────────────────────────────────────────────────────────────────────────────

// Email verification
Route::middleware('auth')->group(function () {
    Route::get('/email/verifica', fn () => view('auth.verify-email'))->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', function (\Illuminate\Foundation\Auth\EmailVerificationRequest $request) {
        $request->fulfill();
        $ritorno = app(\App\Services\PostVerificationReturn::class)->pull((int) $request->user()->id);
        return redirect($ritorno ?? route('portal.dashboard', [], false))->with('portal_success', 'Email verificata correttamente.');
    })->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', function (\Illuminate\Http\Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('portal.dashboard');
        }
        $request->user()->sendEmailVerificationNotification();
        return back()->with('portal_success', 'Link di verifica inviato. Controlla la tua email.');
    })->middleware('throttle:6,1')->name('verification.send');
});

// 2FA challenge e wizard obbligatorio (auth only — no twofactor/onboarding middleware per evitare loop)
Route::middleware('auth')->group(function () {
    Route::get('/2fa/verifica', [TwoFactorController::class, 'showChallenge'])->name('2fa.challenge');
    Route::post('/2fa/verifica', [TwoFactorController::class, 'verifyChallenge'])->name('2fa.verify')->middleware('throttle:10,1');
    Route::get('/2fa/obbligatorio', [TwoFactorController::class, 'showRequired'])->name('portal.2fa.required');
});

// ── Onboarding wizard (auth, senza middleware 'onboarding' per evitare loop) ──
Route::middleware('auth')->prefix('benvenuto')->name('onboarding.')->group(function () {
    Route::get('/',           [OnboardingController::class, 'step0'])->name('step0');
    Route::get('/fatto',      [OnboardingController::class, 'completed'])->name('completed');
    Route::get('/profilo',    [OnboardingController::class, 'step1'])->name('step1');
    Route::post('/profilo',   [OnboardingController::class, 'saveStep1'])->name('step1.save');
    Route::get('/documenti',  [OnboardingController::class, 'step2'])->name('step2');
    Route::post('/documenti/upload', [OnboardingController::class, 'uploadKyc'])->name('step2.upload');
    Route::post('/documenti/invia',  [OnboardingController::class, 'proceedToWaiting'])->name('step2.proceed');
    Route::get('/attesa',     [OnboardingController::class, 'step3'])->name('step3');
});

// Stripe webhook — MUST be outside auth middleware
Route::post('/stripe/webhook', [KyCardController::class, 'stripeWebhook'])->name('stripe.webhook');

// ─── Cambio email — revoca pubblica (nessuna auth richiesta) ────────────────
Route::get('/email-change/cancel/{token}', [\App\Http\Controllers\EmailChangeController::class, 'cancelByToken'])
    ->name('email-change.cancel-by-token')
    ->middleware('throttle:10,1');

// ─── Sottoconti — inviti pubblici (nessuna auth richiesta) ──────────────────
Route::get('/invito-sottoconto/{token}', [SubAccountInvitationController::class, 'show'])->name('subaccount.invitation.show');
Route::get('/invito-sottoconto/{token}/registra', [SubAccountInvitationController::class, 'showRegister'])->name('subaccount.invitation.register');
Route::post('/invito-sottoconto/{token}/registra', [SubAccountInvitationController::class, 'register'])->name('subaccount.invitation.register.post');

// Accettazione da utente gia registrato (richiede auth)
Route::middleware(['auth'])->group(function () {
    Route::post('/invito-sottoconto/{accountId}/accetta', [SubAccountInvitationController::class, 'acceptExisting'])->name('subaccount.invitation.accept-existing');
});


// ── Contratto di adesione — firma con OTP (auth, verified, twofactor; NO onboarding/contract per evitare loop) ──
Route::middleware(['auth', 'verified', 'twofactor'])->prefix('contratto')->name('portal.contract.')->group(function () {
    Route::get('/firma',      [ContractController::class, 'show'])->name('sign');
    Route::post('/otp',       [ContractController::class, 'sendOtp'])->name('send-otp')->middleware('throttle:3,10');
    Route::post('/firma',     [ContractController::class, 'sign'])->name('sign.post')->middleware('throttle:10,1');
    Route::post('/rimanda',   [ContractController::class, 'postpone'])->name('postpone');
    Route::get('/mio-contratto', [ContractController::class, 'viewSigned'])->name('view');
    Route::get('/scarica',       [ContractController::class, 'downloadSigned'])->name('download');
});

// ── Cambio email — fuori da TUTTI i cancelli, di proposito ──────────────────
// Stava dentro il gruppo del portale (auth, verified, twofactor, onboarding,
// agent.contract, contract). Il risultato: chi sbagliava a digitare la propria
// email in registrazione non poteva piu' correggerla, perche' per arrivare alla
// pagina che la corregge doveva prima verificare la mail che non gli arriva, o
// firmare un contratto il cui OTP va a quell'indirizzo. Un cerchio chiuso, con
// dentro la persona.
//
// Via anche `verified`, ed e' il punto: il caso da sbloccare e' proprio quello
// dell'indirizzo mai verificato perche' sbagliato. Resta `twofactor`: chi ha
// acceso il secondo fattore lo passa anche qui.
//
// Non e' una porta aperta. EmailChangeController::request() chiede la PASSWORD
// ATTUALE, manda un codice di 8 caratteri alla nuova casella (che va digitato:
// dal 28/08 viene confrontato davvero), avvisa la vecchia con un link di revoca
// valido 30 minuti, e dopo 5 codici sbagliati annulla la richiesta da sola.
Route::middleware(['auth', 'twofactor'])->group(function () {
    Route::get('/profilo/email', [EmailChangeController::class, 'show'])->name('portal.email-change');
    Route::post('/profilo/email', [EmailChangeController::class, 'request'])->name('portal.email-change.request')->middleware('throttle:5,1');
    Route::get('/profilo/email/verifica', [EmailChangeController::class, 'verifyForm'])->name('portal.email-change.verify-form');
    Route::post('/profilo/email/verifica', [EmailChangeController::class, 'verify'])->name('portal.email-change.verify')->middleware('throttle:10,1');
    Route::delete('/profilo/email', [EmailChangeController::class, 'cancel'])->name('portal.email-change.cancel');
});

// ── "Accedi con KMoney" — schermata di consenso OAuth2 ──────────────────────
// Sta dietro alla stessa catena del portale, con in più `not.suspended`: se
// l'azienda è sospesa, l'email non è verificata, il 2FA non è passato o il
// contratto non è firmato, l'utente non arriva nemmeno a vedere il consenso —
// e quindi non entra nell'applicazione collegata. Nessun controllo duplicato
// dall'altra parte. Il throttle è basso di proposito: è una pagina che una
// persona vera visita qualche volta in tutto.
Route::middleware(['auth', 'verified', 'twofactor', 'onboarding', 'contract', 'not.suspended', 'throttle:20,1'])
    ->prefix('oauth')
    ->group(function () {
        Route::get('/authorize', [OAuthAuthorizationController::class, 'show'])->name('oauth.authorize');
        Route::post('/authorize', [OAuthAuthorizationController::class, 'approve'])->name('oauth.authorize.approve');
        Route::delete('/authorize', [OAuthAuthorizationController::class, 'deny'])->name('oauth.authorize.deny');

        // ── Mandato di pagamento ("un clic e paghi", fase 2a) ───────────────
        // In più c'è `step.up`: autorizzare un'app a muovere KY per conto tuo
        // sta insieme alle altre azioni sensibili (disattivare il 2FA, creare
        // un token API), non è un checkbox nel checkout.
        Route::middleware('step.up')->group(function () {
            Route::get('/mandate', [MandateConsentController::class, 'show'])->name('oauth.mandate');
            Route::post('/mandate', [MandateConsentController::class, 'store'])->name('oauth.mandate.grant');
            Route::delete('/mandate', [MandateConsentController::class, 'deny'])->name('oauth.mandate.deny');
        });
    });

Route::middleware(['auth', 'verified', 'twofactor', 'onboarding', 'agent.contract', 'contract'])->group(function () {

    Route::get('/dashboard', [PortalController::class, 'dashboard'])->name('portal.dashboard');
    Route::get('/scanner', [PortalController::class, 'scanner'])->name('portal.scanner');

    // Sicurezza account / 2FA setup
    // Step-up authentication
    Route::get('/profilo/conferma-identita', [StepUpController::class, 'show'])->name('portal.step-up.show');
    Route::post('/profilo/conferma-identita', [StepUpController::class, 'verify'])->name('portal.step-up.verify')->middleware('throttle:10,1');

    Route::get('/profilo/sicurezza', [TwoFactorController::class, 'showSetup'])->name('portal.security');

    // ── App collegate (fase 2a dello shop esterno) ─────────────────────────
    // Revocare NON chiede lo step-up: spegnere un permesso dev'essere sempre
    // più facile che accenderlo. Alzare il tetto invece sì.
    Route::get('/profilo/app-collegate', [ConnectedAppsController::class, 'index'])->name('portal.connected-apps.index');
    Route::post('/profilo/app-collegate/{uuid}/revoca', [ConnectedAppsController::class, 'revoke'])->name('portal.connected-apps.revoke');
    Route::post('/profilo/app-collegate/{uuid}/tetto', [ConnectedAppsController::class, 'updateLimit'])
        ->middleware('step.up')
        ->name('portal.connected-apps.limit');
    // Riaccendere un'autorizzazione sospesa dall'antifurto è ridare un
    // permesso: stessa cerimonia dell'aumento del tetto.
    Route::post('/profilo/app-collegate/{uuid}/riattiva', [ConnectedAppsController::class, 'reactivate'])
        ->middleware('step.up')
        ->name('portal.connected-apps.reactivate');

    // ── Abbonamenti dei portali ────────────────────────────────────────────
    // Stessa asimmetria di "App collegate": bloccare è un clic, sbloccare
    // (ridare il permesso) chiede lo step-up.
    Route::get('/profilo/abbonamenti', [MandateSubscriptionsController::class, 'index'])->name('portal.subscriptions.index');
    Route::post('/profilo/abbonamenti/{uuid}/blocca', [MandateSubscriptionsController::class, 'block'])->name('portal.subscriptions.block');
    Route::post('/profilo/abbonamenti/{uuid}/sblocca', [MandateSubscriptionsController::class, 'unblock'])
        ->middleware('step.up')
        ->name('portal.subscriptions.unblock');
    Route::get('/sessioni', [LoginLogController::class, 'index'])->name('portal.login-logs');
    Route::post('/sessioni/logout-all', [LoginLogController::class, 'logoutAll'])->name('portal.login-logs.logout-all');
    Route::delete('/sessioni/{sessionId}', [LoginLogController::class, 'logoutSession'])->name('portal.login-logs.logout-session');
    // Beneficiari
    Route::get('/beneficiari', [BeneficiaryController::class, 'index'])->name('portal.beneficiaries.index');
    Route::post('/beneficiari', [BeneficiaryController::class, 'store'])->name('portal.beneficiaries.store');
    Route::patch('/beneficiari/{beneficiary}', [BeneficiaryController::class, 'update'])->name('portal.beneficiaries.update')->middleware('step.up');
    Route::delete('/beneficiari/{beneficiary}', [BeneficiaryController::class, 'destroy'])->name('portal.beneficiaries.destroy')->middleware('step.up');
    Route::get('/beneficiari/cerca', [BeneficiaryController::class, 'search'])->name('portal.beneficiaries.search');
    Route::get('/beneficiari/cerca-salvati', [BeneficiaryController::class, 'searchSaved'])->name('portal.beneficiaries.search-saved');
    Route::post('/profilo/2fa/inizia', [TwoFactorController::class, 'startSetup'])->name('portal.2fa.start');
    Route::post('/profilo/2fa/conferma', [TwoFactorController::class, 'confirmSetup'])->name('portal.2fa.confirm');
    Route::post('/profilo/2fa/disattiva', [TwoFactorController::class, 'disable'])->name('portal.2fa.disable')->middleware('step.up');
    Route::get('/profilo/2fa/codici-recupero', [TwoFactorController::class, 'showRecoveryCodes'])->name('portal.2fa.recovery-codes');
    Route::post('/profilo/2fa/rigenera-codici', [TwoFactorController::class, 'regenerateCodes'])->name('portal.2fa.regenerate-codes')->middleware('step.up');

    Route::get('/conti', [AccountController::class, 'structure'])->name('portal.accounts.structure');
    Route::post('/conti/sottoconti', [AccountController::class, 'storeSubaccount'])->name('portal.accounts.subaccounts.store');
    Route::post('/conti/sottoconti/{subaccount}/budget', [AccountController::class, 'topUpSubaccount'])->name('portal.accounts.subaccounts.budget');
    Route::post('/conti/sottoconti/{subaccount}/limits', [AccountController::class, 'updateSubaccountLimits'])->name('portal.accounts.subaccounts.limits')->middleware('step.up');
    Route::post('/conti/sottoconti/{subaccount}/status', [AccountController::class, 'updateSubaccountStatus'])->name('portal.accounts.subaccounts.status');
    Route::post('/conti/sottoconti/{subaccount}/invita', [AccountController::class, 'inviteManager'])->name('portal.accounts.subaccounts.invite');
    Route::delete('/conti/sottoconti/{subaccount}/inviti/{invitation}', [AccountController::class, 'cancelInvitation'])->name('portal.accounts.subaccounts.invite.cancel');
    Route::delete('/conti/sottoconti/{subaccount}/gestori/{manager}', [AccountController::class, 'revokeManager'])->name('portal.accounts.subaccounts.revoke');
    Route::post('/conti/sottoconti/{subaccount}/accetta', [AccountController::class, 'acceptAssignment'])->name('portal.accounts.subaccounts.accept');
    Route::post('/conti/sottoconti/{subaccount}/rifiuta', [AccountController::class, 'declineAssignment'])->name('portal.accounts.subaccounts.decline');

    // Richieste limite / sforamento sottoconti
    Route::post('/conti/sottoconti/{subaccount}/richieste-limite', [SubAccountLimitRequestController::class, 'store'])->name('portal.accounts.subaccounts.limit-request.store');
    Route::post('/conti/sottoconti/richieste-limite/{limitRequest}/approva', [SubAccountLimitRequestController::class, 'approve'])->name('portal.accounts.subaccounts.limit-request.approve');
    Route::post('/conti/sottoconti/richieste-limite/{limitRequest}/rifiuta', [SubAccountLimitRequestController::class, 'reject'])->name('portal.accounts.subaccounts.limit-request.reject');
    Route::post('/conto/switch', [PortalController::class, 'switchAccount'])->name('portal.switch-account');

    Route::get('/azienda/profilo', [PortalController::class, 'editProfile'])->name('portal.profile.edit');
    Route::post('/azienda/profilo', [PortalController::class, 'updateProfile'])->name('portal.profile.update');

    // Rubrica indirizzi di spedizione (fase A-bis, 26/08/2026): fino a 10 per
    // conto, uno predefinito. Raggiungibile dal profilo e dalla cassa.
    Route::get('/profilo/indirizzi', [ShippingAddressController::class, 'index'])->name('portal.shipping-addresses.index');
    Route::post('/profilo/indirizzi', [ShippingAddressController::class, 'store'])->name('portal.shipping-addresses.store');
    Route::put('/profilo/indirizzi/{shippingAddress}', [ShippingAddressController::class, 'update'])->name('portal.shipping-addresses.update');
    Route::post('/profilo/indirizzi/{shippingAddress}/predefinito', [ShippingAddressController::class, 'makeDefault'])->name('portal.shipping-addresses.default');
    Route::delete('/profilo/indirizzi/{shippingAddress}', [ShippingAddressController::class, 'destroy'])->name('portal.shipping-addresses.destroy');

    Route::get('/profilo/personale', [PortalController::class, 'editPersonalProfile'])->name('portal.personal-profile.edit');
    Route::post('/profilo/personale', [PortalController::class, 'updatePersonalProfile'])->name('portal.personal-profile.update');

    // Referral
    Route::get('/invita', [ReferralController::class, 'index'])->name('portal.referral');

    // Segnalazione azienda (2026-07-29, richiesta di Laura): aperta a TUTTI i
    // clienti, indipendentemente dal flag kmoney.mlm_enabled — vedi
    // CompanyReportService::resolveAgentFor() per il fallback sulla radice di
    // sistema quando il cliente non ha un agente assegnato.
    Route::get('/segnala-azienda', [CompanyReportController::class, 'index'])->name('portal.company-reports.index');
    Route::post('/segnala-azienda', [CompanyReportController::class, 'store'])->name('portal.company-reports.store');

    // Report merchant
    Route::get('/report-merchant', [MerchantReportController::class, 'index'])->name('portal.merchant-report');
    Route::get('/report-merchant/export-csv', [MerchantReportController::class, 'exportCsv'])->name('portal.merchant-report.csv');

    Route::get('/aziende', [PortalController::class, 'companies'])->name('portal.companies');
    Route::get('/aziende/{company:slug}', [PortalController::class, 'showCompany'])->name('portal.companies.show');

    Route::get('/notifiche', [PortalController::class, 'notifications'])->name('portal.notifications');
    Route::post('/notifiche/{id}/letto', [PortalController::class, 'markNotificationRead'])->name('portal.notifications.read');
    Route::post('/notifiche/letti-tutti', [PortalController::class, 'markAllNotificationsRead'])->name('portal.notifications.read-all');

    Route::get('/annunci', [AnnouncementController::class, 'index'])->name('portal.announcements');
    Route::get('/annunci/crea', [AnnouncementController::class, 'create'])->name('portal.announcements.create');
    Route::post('/annunci', [AnnouncementController::class, 'store'])->name('portal.announcements.store');
    Route::get('/annunci/{announcement}', [AnnouncementController::class, 'show'])->name('portal.announcements.show');
    Route::get('/annunci/{announcement}/modifica', [AnnouncementController::class, 'edit'])->name('portal.announcements.edit');
    Route::put('/annunci/{announcement}', [AnnouncementController::class, 'update'])->name('portal.announcements.update');
    Route::delete('/annunci/{announcement}', [AnnouncementController::class, 'destroy'])->name('portal.announcements.destroy');
    Route::post('/annunci/{announcement}/rispondi', [AnnouncementController::class, 'reply'])->name('portal.announcements.reply');

    // ── Ordini (fase B, 27/08/2026) ───────────────────────────────────────
    // Due pagine sullo stesso oggetto: `/ordini` e' quello che ho comprato,
    // `/vendite` quello che devo spedire. Stanno FUORI da /shop di proposito:
    // un ordine non e' un prodotto, e chi lo cerca non lo cerca nel catalogo.
    Route::get('/ordini', [OrderController::class, 'index'])->name('portal.orders.index');
    Route::get('/ordini/{order}', [OrderController::class, 'show'])->name('portal.orders.show');

    Route::get('/vendite', [OrderController::class, 'sales'])->name('portal.sales.index');
    Route::get('/vendite/{order}', [OrderController::class, 'sale'])->name('portal.sales.show');
    Route::post('/vendite/{order}/stato', [OrderController::class, 'updateStatus'])->name('portal.sales.status');
    // Giro 2 della fase B (27/08/2026): quando l'ordine torna indietro.
    // Chi annulla e chi risponde ai resi sta dalla parte di /vendite; chi
    // CHIEDE il reso sta dalla parte di /ordini. Le rotte lo dicono da sole.
    Route::post('/vendite/{order}/annulla', [OrderController::class, 'cancel'])->name('portal.sales.cancel');
    Route::post('/vendite/{order}/reso/{richiesta}', [OrderController::class, 'decideReturn'])->name('portal.sales.return.decide');
    Route::post('/ordini/{order}/reso', [OrderController::class, 'requestReturn'])->name('portal.orders.return');

    Route::get('/shop', [ListingController::class, 'index'])->name('portal.shop');
    Route::get('/shop/crea', [ListingController::class, 'create'])->name('portal.shop.create');
    Route::post('/shop', [ListingController::class, 'store'])->name('portal.shop.store');
    // "I miei prodotti" (2026-08-12): route statica, va registrata PRIMA di
    // /shop/{listing} qui sotto — altrimenti Laravel la interpreterebbe come
    // un listing_id e risponderebbe 404 (stesso motivo per cui /shop/crea è
    // già sopra a /shop/{listing}).
    Route::get('/shop/i-miei-prodotti', [ListingController::class, 'mine'])->name('portal.shop.mine');
    // Export/import CSV formato WooCommerce (05/11/2026): statiche sotto
    // /shop/i-miei-prodotti, quindi sopra /shop/{listing} come le altre.
    Route::get('/shop/i-miei-prodotti/csv', [\App\Http\Controllers\ListingCsvController::class, 'index'])->name('portal.shop.csv.index');
    Route::get('/shop/i-miei-prodotti/csv/esporta', [\App\Http\Controllers\ListingCsvController::class, 'export'])->name('portal.shop.csv.export');
    Route::post('/shop/i-miei-prodotti/csv/esporta', [\App\Http\Controllers\ListingCsvController::class, 'export'])->name('portal.shop.csv.export-selected')->middleware('throttle:30,1');
    Route::post('/shop/i-miei-prodotti/csv/analizza', [\App\Http\Controllers\ListingCsvController::class, 'analyze'])->name('portal.shop.csv.analyze')->middleware('throttle:20,1');
    Route::post('/shop/i-miei-prodotti/csv/importa', [\App\Http\Controllers\ListingCsvController::class, 'import'])->name('portal.shop.csv.import')->middleware('throttle:20,1');
    // "Offerte della settimana" (2026-08-13): stesso motivo di cui sopra,
    // route statica /shop/offerte registrata PRIMA di /shop/{listing}.
    Route::get('/shop/offerte', [ListingController::class, 'offers'])->name('portal.shop.offers');
    // Carrello (2026-08-25, fase C): tutte route STATICHE sotto /shop, quindi
    // registrate PRIMA di /shop/{listing} — altrimenti "carrello" verrebbe
    // scambiato per lo slug di un prodotto, come già successo con /shop/crea.
    Route::get('/shop/carrello', [CartController::class, 'index'])->name('portal.cart');
    // Fase A (26/08/2026): fra il carrello e l'addebito ci sono due pagine
    // nuove — la cassa e il "grazie". Devono restare QUI, sopra a
    // /shop/{listing}, o "carrello" verrebbe scambiato per uno slug prodotto.
    Route::get('/shop/carrello/cassa', [CartController::class, 'checkoutForm'])->name('portal.cart.checkout.form');
    Route::get('/shop/carrello/grazie', [CartController::class, 'thanks'])->name('portal.cart.thanks');
    Route::post('/shop/carrello/svuota', [CartController::class, 'clear'])->name('portal.cart.clear');
    Route::post('/shop/carrello/cassa', [CartController::class, 'checkout'])->name('portal.cart.checkout')->middleware('throttle:payments');
    Route::patch('/shop/carrello/righe/{item}', [CartController::class, 'update'])->name('portal.cart.item.update');
    Route::delete('/shop/carrello/righe/{item}', [CartController::class, 'remove'])->name('portal.cart.item.remove');
    // Gift card: il codice di un ordine gia' pagato. Statica sotto /shop/card/,
    // registrata PRIMA di /shop/{listing} per lo stesso motivo del carrello.
    Route::get('/shop/card/{order}', [\App\Http\Controllers\GiftCardVoucherController::class, 'show'])->name('portal.giftcards.voucher');
    Route::get('/shop/{listing}', [ListingController::class, 'show'])->name('portal.shop.show');
    // "Compra ora" (audit 26/08/2026, blocco 3): la pagina prodotto non paga
    // piu' con un confirm() del browser. Il bottone porta a una CASSA - la
    // stessa del carrello, con dentro un prodotto solo - e da li' si conferma.
    // Il nome della rotta POST resta `portal.shop.buy`: e' cambiato chi la
    // serve, non che cosa significa.
    // GET **e** POST: il bottone "Acquista" vive nello stesso form del bottone
    // "Aggiungi al carrello" (cosi' la quantita' scelta vale per entrambi), e
    // quel form deve restare POST per il carrello. Il POST qui non fa altro che
    // rimbalzare in GET con gli stessi parametri: cosi' il token CSRF non
    // finisce in query string e la cassa regge un F5.
    Route::match(['get', 'post'], '/shop/{listing}/acquista/cassa', [CartController::class, 'buyNowForm'])->name('portal.shop.buy.form');
    Route::post('/shop/{listing}/acquista', [CartController::class, 'buyNow'])->name('portal.shop.buy')->middleware('throttle:payments');
    Route::post('/shop/{listing}/carrello', [CartController::class, 'add'])->name('portal.cart.add');
    Route::get('/shop/{listing}/modifica', [ListingController::class, 'edit'])->name('portal.shop.edit');
    Route::put('/shop/{listing}', [ListingController::class, 'update'])->name('portal.shop.update');
    Route::delete('/shop/{listing}', [ListingController::class, 'destroy'])->name('portal.shop.destroy');
    Route::delete('/shop/{listing}/immagini', [ListingController::class, 'destroyImage'])->name('portal.shop.image.destroy');
    // Sospendi/riattiva un proprio prodotto (nascosto/rimostrato dal pubblico
    // senza eliminarlo) — la view lo chiamava già (shop.blade.php e
    // shop-mine.blade.php, form action="{{ route('portal.shop.status', ...) }}")
    // e il metodo ListingController::updateOwnStatus() esiste da tempo, ma la
    // route non era mai stata registrata: il bottone "Sospendi/Riattiva" dava
    // un 500 (RouteNotFoundException) a chiunque lo cliccasse. Fix (2026-08-12).
    Route::post('/shop/{listing}/status', [ListingController::class, 'updateOwnStatus'])->name('portal.shop.status');

    // Varianti di un prodotto, lato venditore (2026-08-25, fase D).
    Route::get('/shop/{listing}/varianti', [ListingVariantController::class, 'index'])->name('portal.shop.variants');
    Route::post('/shop/{listing}/varianti/genera', [ListingVariantController::class, 'generate'])->name('portal.shop.variants.generate');
    Route::put('/shop/{listing}/varianti', [ListingVariantController::class, 'update'])->name('portal.shop.variants.update');
    Route::patch('/shop/{listing}/varianti/{variant}/toggle', [ListingVariantController::class, 'toggle'])->name('portal.shop.variants.toggle');
    Route::delete('/shop/{listing}/varianti/{variant}', [ListingVariantController::class, 'destroy'])->name('portal.shop.variants.destroy');

    // Pagamento EUR (quota non-KY) di un ordine shop — vedi PaymentController.
    Route::get('/shop/ordini/{payment}', [PaymentController::class, 'show'])->name('portal.shop.orders.pay');
    Route::post('/shop/ordini/{payment}/stripe', [PaymentController::class, 'initiateStripe'])->name('portal.shop.orders.pay.stripe')->middleware('throttle:payments');
    Route::get('/shop/ordini/{payment}/stripe/ritorno', [PaymentController::class, 'stripeReturn'])->name('portal.shop.orders.pay.stripe.return');
    Route::post('/shop/ordini/{payment}/paypal', [PaymentController::class, 'initiatePaypal'])->name('portal.shop.orders.pay.paypal')->middleware('throttle:payments');
    Route::get('/shop/ordini/{payment}/paypal/ritorno', [PaymentController::class, 'paypalReturn'])->name('portal.shop.orders.pay.paypal.return');
    Route::post('/shop/ordini/{payment}/bonifico', [PaymentController::class, 'initiateBankTransfer'])->name('portal.shop.orders.pay.bank');
    Route::post('/shop/ordini/{payment}/conferma-bonifico', [PaymentController::class, 'confirmBankTransfer'])->name('portal.shop.orders.confirm-bank');

    // Metodi di pagamento EUR configurati dall'azienda (self-service) — vedi PaymentGatewayController.
    Route::get('/azienda/pagamenti', [PaymentGatewayController::class, 'index'])->name('portal.payment-gateways.index');
    Route::post('/azienda/pagamenti/{provider}', [PaymentGatewayController::class, 'update'])->name('portal.payment-gateways.update');
    Route::post('/azienda/pagamenti/{provider}/attiva', [PaymentGatewayController::class, 'toggleActive'])->name('portal.payment-gateways.toggle');
    Route::delete('/azienda/pagamenti/{provider}', [PaymentGatewayController::class, 'destroy'])->name('portal.payment-gateways.destroy');

    // Self-service upgrade piano abbonamento: l'azienda paga la differenza con
    // Stripe/PayPal/bonifico o KY — vedi PlanSubscriptionController.
    Route::get('/azienda/piano', [PlanSubscriptionController::class, 'index'])->name('portal.plan.index');
    Route::get('/azienda/piano/{plan}/checkout', [PlanSubscriptionController::class, 'checkout'])->name('portal.plan.checkout');
    Route::post('/azienda/piano/{plan}/stripe', [PlanSubscriptionController::class, 'stripeCheckout'])->name('portal.plan.stripe-checkout')->middleware('throttle:10,1');
    Route::post('/azienda/piano/{plan}/paypal/create-order', [PlanSubscriptionController::class, 'paypalCreateOrder'])->name('portal.plan.paypal-create-order')->middleware('throttle:10,1');
    Route::get('/azienda/piano/paypal/capture/{payment}', [PlanSubscriptionController::class, 'paypalCapture'])->name('portal.plan.paypal-capture');
    Route::post('/azienda/piano/{plan}/bonifico', [PlanSubscriptionController::class, 'bankTransfer'])->name('portal.plan.bank-transfer');
    Route::post('/azienda/piano/{plan}/ky', [PlanSubscriptionController::class, 'payWithKy'])->name('portal.plan.pay-ky')->middleware('throttle:10,1');
    Route::get('/azienda/piano/esito/{payment}', [PlanSubscriptionController::class, 'success'])->name('portal.plan.success');

    Route::get('/movimenti', [PortalController::class, 'movements'])->name('portal.movements');
    Route::get('/movimenti/export-csv', [PortalController::class, 'exportMovementsCsv'])->name('portal.movements.export-csv');
    // Prima di /movimenti/{transfer}, altrimenti «non-riusciti» verrebbe letto come un movimento.
    Route::get('/movimenti/non-riusciti', [PortalController::class, 'failedMovements'])->name('portal.movements.failed');
    Route::get('/movimenti/{uuid}/ricevuta', [ReceiptController::class, 'download'])->name('portal.receipt.download');
    Route::get('/prima-nota/export', [PortalController::class, 'exportPrimaNota'])->name('portal.prima-nota.export');
    Route::get('/movimenti/{transfer}', [PortalController::class, 'transferDetail'])->name('portal.movements.show');
    Route::get('/movimenti/{transfer}/rimborso', [PortalController::class, 'refundForm'])->name('portal.refund.form');
    Route::post('/movimenti/{transfer}/rimborso', [PortalController::class, 'refundSubmit'])->name('portal.refund.submit');
    Route::get('/nota-di-credito', [PortalController::class, 'creditNoteForm'])->name('portal.credit-note.form');
    Route::get('/nota-di-credito/{transfer}', [PortalController::class, 'creditNoteForm'])->name('portal.credit-note.from-transfer');
    Route::post('/nota-di-credito', [PortalController::class, 'creditNoteSubmit'])->name('portal.credit-note.submit');

    // Piani rateali
    Route::get('/rate', [PaymentPlanController::class, 'index'])->name('portal.payment-plans.index');
    Route::get('/rate/crea', [PaymentPlanController::class, 'create'])->name('portal.payment-plans.create');
    Route::post('/rate', [PaymentPlanController::class, 'store'])->name('portal.payment-plans.store')->middleware('throttle:financial_ops');
    Route::get('/rate/{paymentPlan}', [PaymentPlanController::class, 'show'])->name('portal.payment-plans.show');
    Route::post('/rate/{paymentPlan}/annulla', [PaymentPlanController::class, 'cancel'])->name('portal.payment-plans.cancel');
    Route::post('/rate/{paymentPlan}/approva', [PaymentPlanController::class, 'approve'])->name('portal.payment-plans.approve');
    Route::post('/rate/{paymentPlan}/rifiuta', [PaymentPlanController::class, 'reject'])->name('portal.payment-plans.reject');

    // Link di pagamento condivisibili
    Route::get('/link-pagamento', [PaymentLinkController::class, 'index'])->name('portal.payment-links.index');
    Route::get('/link-pagamento/crea', [PaymentLinkController::class, 'create'])->name('portal.payment-links.create');
    Route::post('/link-pagamento', [PaymentLinkController::class, 'store'])->name('portal.payment-links.store');
    Route::get('/link-pagamento/{token}', [PaymentLinkController::class, 'show'])->name('portal.payment-links.show');
    Route::post('/link-pagamento/{token}/annulla', [PaymentLinkController::class, 'cancel'])->name('portal.payment-links.cancel');

    // Kit merchant
    Route::get('/kit-merchant', [MerchantKitController::class, 'index'])->name('portal.merchant-kit');
    Route::get('/kit-merchant/qr-pdf', [MerchantKitController::class, 'qrPdf'])->name('portal.merchant-kit.qr-pdf');

    Route::get('/richieste', [PortalController::class, 'paymentRequests'])->name('portal.requests');

    // Compensazione crediti incrociati
    Route::get('/fido', [PortalController::class, 'creditLimitView'])->name('portal.fido');
    Route::post('/fido/richiedi', [PortalController::class, 'storeFidoRequest'])->name('portal.fido.request');
    Route::get('/compensazione', [NettingController::class, 'index'])->name('portal.netting.index');
    Route::get('/compensazione/nuova', [NettingController::class, 'create'])->name('portal.netting.create');
    Route::get('/compensazione/trasferimenti', [NettingController::class, 'loadTransfers'])->name('portal.netting.load-transfers');
    Route::post('/compensazione', [NettingController::class, 'store'])->name('portal.netting.store')->middleware('throttle:financial_ops');
    Route::get('/compensazione/{nettingProposal}', [NettingController::class, 'show'])->name('portal.netting.show');
    Route::post('/compensazione/{nettingProposal}/accetta', [NettingController::class, 'accept'])->name('portal.netting.accept');
    Route::post('/compensazione/{nettingProposal}/rifiuta', [NettingController::class, 'reject'])->name('portal.netting.reject');


    // ── Flusso invio mobile-first ─────────────────────────────────────────────
    Route::get('/invia', [SendPaymentController::class, 'show'])->name('portal.invia');
    Route::get('/invia/cerca', [SendPaymentController::class, 'search'])->name('portal.invia.cerca');
    Route::get('/invia/destinatario/{accountId}', [SendPaymentController::class, 'recipientInfo'])->name('portal.invia.destinatario');
    Route::post('/invia/esegui', [SendPaymentController::class, 'execute'])->name('portal.invia.esegui')->middleware('throttle:payments');
    Route::get('/invia/ricevuta/{uuid}', [SendPaymentController::class, 'receipt'])->name('portal.invia.ricevuta');
    Route::post('/invia/pin/imposta', [SendPaymentController::class, 'setPin'])->name('portal.invia.pin.imposta');
    Route::post('/invia/pin/rimuovi', [SendPaymentController::class, 'removePin'])->name('portal.invia.pin.rimuovi');

    Route::get('/pagamenti', [PortalController::class, 'paymentsHub'])->name('portal.pagamenti-hub');
    Route::get('/paga', [PortalController::class, 'payForm'])->name('portal.pay.form');
    Route::post('/paga', [PortalController::class, 'paySubmit'])->name('portal.pay.submit')->middleware('throttle:payments');
    Route::get('/paga/conferma', [PortalController::class, 'payConfirmShow'])->name('portal.pay.confirm');
    Route::post('/paga/conferma', [PortalController::class, 'payExecute'])->name('portal.pay.execute')->middleware('throttle:payments');
    Route::post('/pagamenti/pausa', [PortalController::class, 'togglePaymentsPause'])->name('portal.payments.toggle-pause');
    Route::get('/pagamenti/pausa', fn() => redirect()->route('portal.dashboard'));
    Route::post('/tutorial/dismiss', [PortalController::class, 'dismissTutorial'])->name('portal.tutorial.dismiss');

    Route::get('/incassa', [PortalController::class, 'receiveForm'])->name('portal.receive.form');
    Route::post('/incassa', [PortalController::class, 'receiveSubmit'])->name('portal.receive.submit')->middleware('throttle:payments');
    Route::post('/incassa/richieste/{transfer}/conferma', [PortalController::class, 'confirmReceiveRequest'])->name('portal.receive.requests.confirm');
    Route::post('/incassa/richieste/{transfer}/rifiuta', [PortalController::class, 'rejectReceiveRequest'])->name('portal.receive.requests.reject');

    Route::get('/kyc', [KycController::class, 'show'])->name('portal.kyc');
    Route::post('/kyc/upload', [KycController::class, 'upload'])->name('portal.kyc.upload');
    Route::get('/kyc/documenti/{kycDocument}/download', [KycController::class, 'download'])->name('portal.kyc.download');

    // Carta virtuale KMoney + pagamento da QR
    Route::get('/carta', [CardController::class, 'show'])->name('portal.card');
    Route::post('/carta/blocca', [CardController::class, 'block'])->name('portal.card.block');
    Route::post('/carta/sblocca', [CardController::class, 'unblock'])->name('portal.card.unblock');
    Route::get('/carta/pdf', [CardController::class, 'downloadPdf'])->name('portal.card.pdf');
    Route::get('/paga/qr/{accountNumber}', [CardController::class, 'payQr'])->name('portal.pay.qr');

    // QR Incasso dinamico
    Route::get('/incassa/qr', [IncassoQrController::class, 'form'])->name('portal.incasso-qr.form');
    Route::post('/incassa/qr', [IncassoQrController::class, 'store'])->name('portal.incasso-qr.store')->middleware('throttle:incasso');
    Route::get('/incassa/qr/{token}', [IncassoQrController::class, 'show'])->name('portal.incasso-qr.show');
    Route::get('/incassa/qr/{token}/stato', [IncassoQrController::class, 'status'])->name('portal.incasso-qr.status');
    Route::post('/incassa/qr/{token}/annulla', [IncassoQrController::class, 'cancel'])->name('portal.incasso-qr.cancel');
    // Incasso NFC (Web NFC API — smartphone-to-smartphone)
    Route::get('/incassa/nfc', [NfcPaymentController::class, 'form'])->name('portal.incasso-nfc.form');
    Route::post('/incassa/nfc', [NfcPaymentController::class, 'store'])->name('portal.incasso-nfc.store')->middleware('throttle:incasso');
    Route::get('/incassa/nfc/{token}', [NfcPaymentController::class, 'show'])->name('portal.incasso-nfc.show');
    Route::get('/incassa/nfc/{token}/stato', [NfcPaymentController::class, 'status'])->name('portal.incasso-nfc.status');
    Route::post('/incassa/nfc/{token}/annulla', [NfcPaymentController::class, 'cancel'])->name('portal.incasso-nfc.cancel');

    // Pagamento Card NFC fisica (Opzione A) — identify/request/status richiedono auth
    Route::post('/nfc/card/identify', [NfcCardPaymentController::class, 'identify'])->name('nfc.card.identify');
    Route::post('/nfc/card/request', [NfcCardPaymentController::class, 'createRequest'])->name('nfc.card.request')->middleware('throttle:incasso');
    Route::get('/nfc/card/status/{nonce}', [NfcCardPaymentController::class, 'status'])->name('nfc.card.status');

    // Incasso Sonic (Web Audio API — smartphone-to-smartphone via suono)
    Route::get('/incassa/sonic', [SonicPaymentController::class, 'form'])->name('portal.incasso-sonic.form');
    Route::post('/incassa/sonic', [SonicPaymentController::class, 'store'])->name('portal.incasso-sonic.store')->middleware('throttle:incasso');
    Route::get('/incassa/sonic/{token}', [SonicPaymentController::class, 'show'])->name('portal.incasso-sonic.show');
    Route::get('/incassa/sonic/{token}/stato', [SonicPaymentController::class, 'status'])->name('portal.incasso-sonic.status');
    Route::post('/incassa/sonic/{token}/annulla', [SonicPaymentController::class, 'cancel'])->name('portal.incasso-sonic.cancel');

    // Paga Sonic (lato cliente/decodificatore)
    Route::get('/paga/sonic', [SonicPaymentController::class, 'receiveForm'])->name('portal.paga-sonic.form');
    Route::post('/paga/sonic/verifica', [SonicPaymentController::class, 'verify'])->name('portal.paga-sonic.verify')->middleware('throttle:payments');

    // W3C Payment Request API — handler window e pagamento
    // La finestra /paga/handler viene aperta dal browser in un payment sheet
    Route::get('/paga/handler', [PaymentHandlerController::class, 'window'])->name('portal.payment-handler.window');
    Route::post('/paga/handler/pay', [PaymentHandlerController::class, 'pay'])->name('portal.payment-handler.pay')->middleware('throttle:payments');

    // Pagamento con codice numerico 6 cifre
    Route::get('/incassa/codice', [CodePaymentController::class, 'form'])->name('portal.incasso-codice.form');
    Route::post('/incassa/codice', [CodePaymentController::class, 'store'])->name('portal.incasso-codice.store')->middleware('throttle:incasso');
    Route::get('/incassa/codice/{token}', [CodePaymentController::class, 'show'])->name('portal.incasso-codice.show');
    Route::get('/incassa/codice/{token}/stato', [CodePaymentController::class, 'status'])->name('portal.incasso-codice.status');
    Route::post('/incassa/codice/{token}/annulla', [CodePaymentController::class, 'cancel'])->name('portal.incasso-codice.cancel');
    Route::get('/paga/codice', [CodePaymentController::class, 'receiveForm'])->name('portal.paga-codice.form');
    Route::post('/paga/codice/verifica', [CodePaymentController::class, 'verify'])->name('portal.paga-codice.verify')->middleware('throttle:payments');

    // KY Wallet — carta virtuale + hub pagamenti
    Route::get('/wallet', [WalletController::class, 'index'])->name('portal.wallet');


    // Pagamenti programmati
    Route::get('/pagamenti-programmati', [ScheduledPaymentController::class, 'index'])->name('portal.scheduled-payments.index');
    Route::get('/pagamenti-programmati/nuovo', [ScheduledPaymentController::class, 'create'])->name('portal.scheduled-payments.create');
    Route::post('/pagamenti-programmati', [ScheduledPaymentController::class, 'store'])->name('portal.scheduled-payments.store')->middleware('throttle:financial_ops');
    Route::post('/pagamenti-programmati/gruppo/{group}/annulla', [ScheduledPaymentController::class, 'cancelGroup'])->name('portal.scheduled-payments.cancel-group');
    Route::post('/pagamenti-programmati/{scheduledPayment}/riprova', [ScheduledPaymentController::class, 'retry'])->name('portal.scheduled-payments.retry')->middleware('throttle:financial_ops');
    Route::get('/pagamenti-programmati/{scheduledPayment}', [ScheduledPaymentController::class, 'show'])->name('portal.scheduled-payments.show');
    Route::post('/pagamenti-programmati/{scheduledPayment}/annulla', [ScheduledPaymentController::class, 'cancel'])->name('portal.scheduled-payments.cancel');

    // Richieste di pagamento testuali — index rediretto alla pagina unificata
    Route::get('/richieste-pagamento', fn() => redirect()->route('portal.requests', ['tab' => 'formali']))->name('portal.text-requests.index');
    Route::get('/richieste-pagamento/nuova', [TextPaymentRequestController::class, 'create'])->name('portal.text-requests.create');
    Route::post('/richieste-pagamento', [TextPaymentRequestController::class, 'store'])->name('portal.text-requests.store')->middleware('throttle:financial_ops');
    Route::get('/richieste-pagamento/{textPaymentRequest}', [TextPaymentRequestController::class, 'show'])->name('portal.text-requests.show');
    Route::post('/richieste-pagamento/{textPaymentRequest}/approva', [TextPaymentRequestController::class, 'approve'])->name('portal.text-requests.approve')->middleware('throttle:payments');
    Route::post('/richieste-pagamento/{textPaymentRequest}/rifiuta', [TextPaymentRequestController::class, 'reject'])->name('portal.text-requests.reject');
    Route::post('/richieste-pagamento/{textPaymentRequest}/annulla', [TextPaymentRequestController::class, 'cancel'])->name('portal.text-requests.cancel');

    // Pagamento da QR (lato pagatore)
    Route::get('/pay/{token}', [PaymentRequestController::class, 'show'])->name('portal.pay-request.show');
    Route::post('/pay/{token}', [PaymentRequestController::class, 'pay'])->name('portal.pay-request.pay')->middleware('throttle:payments');
    Route::post('/pay/{token}/cambia-utente', [PaymentRequestController::class, 'switchUser'])->name('portal.pay-request.switch-user');

    // Estratto conto PDF
    Route::get('/estratto-conto', [StatementController::class, 'show'])->name('portal.statement');
    Route::get('/estratto-conto/download', [StatementController::class, 'download'])->name('portal.statement.download');

    // Webhook (integrazioni esterne)
    Route::get('/webhook', [WebhookController::class, 'index'])->name('portal.webhooks.index');
    Route::get('/webhook/nuovo', [WebhookController::class, 'create'])->name('portal.webhooks.create');
    Route::post('/webhook', [WebhookController::class, 'store'])->name('portal.webhooks.store')->middleware('step.up');
    Route::get('/webhook/{webhook}', [WebhookController::class, 'show'])->name('portal.webhooks.show');
    Route::post('/webhook/{webhook}/toggle', [WebhookController::class, 'toggle'])->name('portal.webhooks.toggle')->middleware('step.up');
    Route::post('/webhook/{webhook}/test', [WebhookController::class, 'test'])->name('portal.webhooks.test');
    Route::delete('/webhook/{webhook}', [WebhookController::class, 'destroy'])->name('portal.webhooks.destroy')->middleware('step.up');

    // Token API
    // MLM (KNM) — dietro il flag kmoney.mlm_enabled (vedi config/kmoney.php e
    // EnsureMlmEnabled): a flag spento tutte queste rotte rispondono 404.
    Route::middleware('mlm.enabled')->group(function () {
        // Dati bancari agente KNM (liquidazione EUR)
        Route::get('/mlm/dati-bancari', [MlmPaymentDetailController::class, 'edit'])->name('portal.mlm.payment-details.edit');
        Route::post('/mlm/dati-bancari', [MlmPaymentDetailController::class, 'update'])->name('portal.mlm.payment-details.update')->middleware('step.up');

        // MLM (KNM) — pagine agente: struttura, clienti, invitati, prelievi
        Route::get('/mlm/struttura', [MlmPortalController::class, 'struttura'])->name('portal.mlm.struttura');
        Route::get('/mlm/clienti', [MlmPortalController::class, 'clienti'])->name('portal.mlm.clienti');
        Route::get('/mlm/invitati', [MlmPortalController::class, 'invitati'])->name('portal.mlm.invitati');
        Route::post('/mlm/invitati', [MlmPortalController::class, 'invitatiStore'])->name('portal.mlm.invitati.store');
        Route::post('/mlm/invitati/{invitation}/reinvia', [MlmPortalController::class, 'invitatiResend'])->name('portal.mlm.invitati.resend');
        Route::delete('/mlm/invitati/{invitation}', [MlmPortalController::class, 'invitatiDestroy'])->name('portal.mlm.invitati.destroy');
        Route::get('/mlm/prelievi', [MlmPortalController::class, 'prelievi'])->name('portal.mlm.prelievi');
        Route::post('/mlm/prelievi', [MlmPortalController::class, 'prelieviStore'])->name('portal.mlm.prelievi.store')->middleware('step.up');

        // Segnalazioni aziende ricevute dai propri clienti (2026-07-29, vedi
        // CompanyReportService). AGGIORNAMENTO 30/07/2026: sola
        // visibilita'/lettura per l'agente — la conferma/rifiuto e' ora solo
        // dell'admin (vedi admin.company-reports.sign/.reject qui sotto).
        Route::get('/mlm/segnalazioni-aziende', [MlmPortalController::class, 'companyReports'])->name('portal.mlm.company-reports.index');

        // MLM (KNM) — report guadagni dell'agente (2026-07-29): dettaglio riga
        // per riga di ogni commissione/bonus maturato, distinto dallo storico
        // liquidazioni di "Prelievi" sopra.
        Route::get('/mlm/guadagni', [MlmPortalController::class, 'guadagni'])->name('portal.mlm.earnings');
        Route::get('/mlm/guadagni/esporta', [MlmPortalController::class, 'guadagniExport'])->name('portal.mlm.earnings.export');

        // MLM (KNM) — un agente registra un nuovo agente sotto di sé (2026-07-28,
        // punto 3/6: sostituisce per questo percorso la vecchia casella "voglio
        // diventare agente" nella registrazione pubblica generale).
        Route::get('/mlm/registra-agente', [MlmPortalController::class, 'registraAgente'])->name('portal.mlm.agent-create.show');
        Route::post('/mlm/registra-agente', [MlmPortalController::class, 'registraAgenteStore'])->name('portal.mlm.agent-create.store');

        // MLM (KNM) — richiesta di diventare agente + firma contratto di nomina
        // LA PORTA UNICA del percorso agente (02/09/2026): manda sempre al
        // passo giusto. Mail, notifiche, banner e menu puntano qui, cosi'
        // nessun link puo' piu' atterrare sulla pagina sbagliata.
        Route::get('/mlm/diventa-agente', [MlmAgentRequestController::class, 'percorso'])->name('portal.mlm.percorso');
        Route::get('/mlm/richiedi-agente', [MlmAgentRequestController::class, 'show'])->name('portal.mlm.agent-request.show');
        Route::post('/mlm/richiedi-agente', [MlmAgentRequestController::class, 'store'])->name('portal.mlm.agent-request.store');
        Route::get('/mlm/contratto-agente', [MlmAgentContractController::class, 'show'])->name('portal.mlm.agent-contract.show');
        // 2026-08-14 (richiesta di Laura): compilazione dei dati anagrafici
        // che il contratto di nomina stampa (CF, nascita, residenza) e che
        // nessun altro passaggio chiede a chi arriva dalla richiesta classica
        // — obbligatoria prima di poter chiedere l'OTP e firmare.
        Route::post('/mlm/contratto-agente/dati', [MlmAgentContractController::class, 'updateData'])->name('portal.mlm.agent-contract.data')->middleware('throttle:20,1');
        Route::post('/mlm/contratto-agente/otp', [MlmAgentContractController::class, 'sendOtp'])->name('portal.mlm.agent-contract.send-otp')->middleware('throttle:3,10');
        Route::post('/mlm/contratto-agente/firma', [MlmAgentContractController::class, 'sign'])->name('portal.mlm.agent-contract.sign')->middleware('throttle:10,1');
        // 2026-08-07 (richiesta di Laura): pagina di sola lettura per
        // rivedere il contratto agente + le Direttive firmate, dato che
        // show() sopra reindirizza via appena l'utente è già agente. Il nome
        // resta sotto 'portal.mlm.agent-contract.*' cosi' EnsureMlmAgentContractSigned
        // continua a lasciarla passare senza loop.
        Route::get('/mlm/contratto-agente/firmato', [MlmAgentContractController::class, 'viewSigned'])->name('portal.mlm.agent-contract.view');
    });


    // ── Quota per il codice agente (31/08/2026) ────────────────────────────
    // Deliberatamente FUORI dal gruppo 'mlm.enabled' qui sopra: se il
    // programma agenti venisse spento mentre qualcuno deve ancora la quota,
    // queste rotte sparirebbero e ogni redirect verso di loro diventerebbe un
    // 500 su tutto il portale. Da spente non fanno danno: show() rimanda alla
    // dashboard chi non deve niente.
    Route::get('/mlm/quota-codice', [AgentCodeFeeController::class, 'show'])->name('portal.mlm.agent-code-fee.show');
    Route::post('/mlm/quota-codice/rinuncia', [AgentCodeFeeController::class, 'giveUp'])->name('portal.mlm.agent-code-fee.give-up')->middleware('throttle:10,1');
    Route::post('/mlm/quota-codice/ky', [AgentCodeFeeController::class, 'payWithKy'])->name('portal.mlm.agent-code-fee.ky')->middleware('throttle:10,1');
    Route::post('/mlm/quota-codice/stripe', [AgentCodeFeeController::class, 'stripeCheckout'])->name('portal.mlm.agent-code-fee.stripe')->middleware('throttle:10,1');
    Route::post('/mlm/quota-codice/paypal/create-order', [AgentCodeFeeController::class, 'paypalCreateOrder'])->name('portal.mlm.agent-code-fee.paypal-create-order')->middleware('throttle:10,1');
    Route::get('/mlm/quota-codice/paypal/capture/{payment}', [AgentCodeFeeController::class, 'paypalCapture'])->name('portal.mlm.agent-code-fee.paypal-capture');
    Route::post('/mlm/quota-codice/bonifico', [AgentCodeFeeController::class, 'bankTransfer'])->name('portal.mlm.agent-code-fee.bank-transfer');
    Route::post('/mlm/quota-codice/bonifico/annulla', [AgentCodeFeeController::class, 'abandonBankTransfer'])->name('portal.mlm.agent-code-fee.bank-transfer.abandon');
    Route::get('/mlm/quota-codice/esito/{payment}', [AgentCodeFeeController::class, 'success'])->name('portal.mlm.agent-code-fee.success');

    Route::get('/api-tokens', [ApiTokenController::class, 'index'])->name('portal.api-tokens.index');
    Route::get('/api-tokens/nuovo', [ApiTokenController::class, 'create'])->name('portal.api-tokens.create');
    Route::post('/api-tokens', [ApiTokenController::class, 'store'])->name('portal.api-tokens.store')->middleware('step.up');
    Route::get('/api-tokens/{apiToken}', [ApiTokenController::class, 'show'])->name('portal.api-tokens.show');
    Route::delete('/api-tokens/{apiToken}', [ApiTokenController::class, 'destroy'])->name('portal.api-tokens.destroy')->middleware('step.up');

    // API Documentation
    Route::get('/docs/api', [DocsController::class, 'apiDocs'])->name('portal.docs-api');

    // Broker / operatore
    Route::get('/broker', [BrokerController::class, 'dashboard'])->name('broker.dashboard');
    Route::get('/broker/clienti/{company}', [BrokerController::class, 'showClient'])->name('broker.clients.show');
    Route::get('/broker/clienti/{company}/paga', [BrokerController::class, 'payForm'])->name('broker.pay.form');
    Route::post('/broker/clienti/{company}/paga', [BrokerController::class, 'paySubmit'])->name('broker.pay.submit')->middleware('throttle:payments');
    Route::get('/broker/clienti/{company}/estratto-conto', [StatementController::class, 'brokerDownload'])->name('broker.clients.statement');


    // KYCard — ricarica KMoney (Carta, PayPal, Bonifico)
    Route::get('/ricarica', [KyCardController::class, 'index'])->name('portal.ky-cards.index');
    Route::get('/ricarica/storico', [KyCardController::class, 'storico'])->name('portal.ky-cards.storico');
    // Carrello e ordine KYCard (26/10/2026): PRIMA di /ricarica/{kyCard}, altrimenti
    // «carrello» verrebbe letto come l'id di una card.
    Route::get('/ricarica/carrello', [KyCardCartController::class, 'show'])->name('portal.ky-cart.show');
    Route::post('/ricarica/carrello/aggiungi', [KyCardCartController::class, 'add'])->name('portal.ky-cart.add')->middleware('throttle:30,1');
    Route::post('/ricarica/carrello/{kyCard}/quantita', [KyCardCartController::class, 'update'])->name('portal.ky-cart.update')->middleware('throttle:60,1');
    Route::post('/ricarica/carrello/{kyCard}/rimuovi', [KyCardCartController::class, 'remove'])->name('portal.ky-cart.remove')->middleware('throttle:60,1');
    Route::post('/ricarica/carrello/carta', [KyCardCartController::class, 'payByCard'])->name('portal.ky-cart.pay-card')->middleware('throttle:10,1');
    Route::post('/ricarica/carrello/paypal', [KyCardCartController::class, 'paypalCreate'])->name('portal.ky-cart.paypal-create')->middleware('throttle:10,1');
    Route::post('/ricarica/carrello/bonifico', [KyCardCartController::class, 'payByBankTransfer'])->name('portal.ky-cart.pay-bank')->middleware('throttle:10,1');
    Route::get('/ricarica/ordine/{order}/esito', [KyCardCartController::class, 'success'])->name('portal.ky-orders.success');
    Route::get('/ricarica/ordine/{order}/paypal', [KyCardCartController::class, 'paypalCapture'])->name('portal.ky-orders.paypal-capture');
    Route::get('/ricarica/ordine/{order}/bonifico', [KyCardCartController::class, 'bankTransfer'])->name('portal.ky-orders.bank-transfer');
    Route::get('/ricarica/ordine/{order}/riapri', [KyCardCartController::class, 'reopen'])->name('portal.ky-orders.reopen');
    Route::get('/ricarica/{kyCard}', [KyCardController::class, 'checkout'])->name('portal.ky-cards.checkout');
    Route::post('/ricarica/{kyCard}/stripe', [KyCardController::class, 'stripeCheckout'])->name('portal.ky-cards.stripe-checkout')->middleware('throttle:10,1');
    Route::post('/ricarica/{kyCard}/abbonamento', [KyCardController::class, 'subscriptionCheckout'])->name('portal.ky-cards.subscription-checkout')->middleware('throttle:10,1');
    Route::get('/ricarica/abbonamento/{subscription}/esito', [KyCardController::class, 'subscriptionResult'])->name('portal.ky-subscriptions.esito');
    Route::post('/ricarica/abbonamento/{subscription}/disdetta', [KyCardController::class, 'cancelSubscription'])->name('portal.ky-subscriptions.cancel')->middleware('throttle:10,1');
    Route::post('/ricarica/{kyCard}/paypal/create-order', [KyCardController::class, 'paypalCreateOrder'])->name('portal.ky-cards.paypal-create-order')->middleware('throttle:10,1');
    Route::get('/ricarica/paypal/capture/{purchase}', [KyCardController::class, 'paypalCapture'])->name('portal.ky-cards.paypal-capture');
    Route::post('/ricarica/{kyCard}/bonifico', [KyCardController::class, 'bankTransfer'])->name('portal.ky-cards.bank-transfer');
    Route::get('/ricarica/success/{purchase}', [KyCardController::class, 'success'])->name('portal.ky-cards.success');

    // ── Quota di iscrizione dei privati (31/08/2026) ───────────────────────
    // Non e' sotto il middleware 'quota' che blocca pagare/incassare/comprare:
    // sarebbe l'unica strada per uscire dal blocco, chiusa dal blocco stesso.
    // Lo garantisce l'elenco in EnsureRegistrationFeePaid, che queste rotte
    // non le nomina.
    Route::get('/quota-iscrizione', [RegistrationFeeController::class, 'show'])->name('portal.registration-fee.show');
    Route::post('/quota-iscrizione/ky', [RegistrationFeeController::class, 'payWithKy'])->name('portal.registration-fee.ky')->middleware('throttle:10,1');
    Route::post('/quota-iscrizione/stripe', [RegistrationFeeController::class, 'stripeCheckout'])->name('portal.registration-fee.stripe')->middleware('throttle:10,1');
    Route::post('/quota-iscrizione/paypal/create-order', [RegistrationFeeController::class, 'paypalCreateOrder'])->name('portal.registration-fee.paypal-create-order')->middleware('throttle:10,1');
    Route::get('/quota-iscrizione/paypal/capture/{payment}', [RegistrationFeeController::class, 'paypalCapture'])->name('portal.registration-fee.paypal-capture');
    Route::post('/quota-iscrizione/bonifico', [RegistrationFeeController::class, 'bankTransfer'])->name('portal.registration-fee.bank-transfer');
    Route::post('/quota-iscrizione/bonifico/annulla', [RegistrationFeeController::class, 'abandonBankTransfer'])->name('portal.registration-fee.bank-transfer.abandon');
    Route::get('/quota-iscrizione/esito/{payment}', [RegistrationFeeController::class, 'success'])->name('portal.registration-fee.success');

    // ── Quota di apertura conto delle aziende (03/09/2026) ─────────────────
    // A differenza delle altre due, questa quota NON blocca il conto
    // (decisione di Laura): l'azienda che non ha saldato continua a pagare,
    // incassare e vendere. Percio' qui non c'e' niente da tenere fuori da un
    // blocco — queste rotte stanno nel gruppo autenticato come tutte le altre,
    // e l'unica cosa che chiede i 600 euro sono il banner e il sollecito.
    Route::get('/quota-apertura-conto', [CompanyAccountFeeController::class, 'show'])->name('portal.company-account-fee.show');
    Route::post('/quota-apertura-conto/ky', [CompanyAccountFeeController::class, 'payWithKy'])->name('portal.company-account-fee.ky')->middleware('throttle:10,1');
    Route::post('/quota-apertura-conto/stripe', [CompanyAccountFeeController::class, 'stripeCheckout'])->name('portal.company-account-fee.stripe')->middleware('throttle:10,1');
    Route::post('/quota-apertura-conto/paypal/create-order', [CompanyAccountFeeController::class, 'paypalCreateOrder'])->name('portal.company-account-fee.paypal-create-order')->middleware('throttle:10,1');
    Route::get('/quota-apertura-conto/paypal/capture/{payment}', [CompanyAccountFeeController::class, 'paypalCapture'])->name('portal.company-account-fee.paypal-capture');
    Route::post('/quota-apertura-conto/bonifico', [CompanyAccountFeeController::class, 'bankTransfer'])->name('portal.company-account-fee.bank-transfer');
    Route::post('/quota-apertura-conto/bonifico/annulla', [CompanyAccountFeeController::class, 'abandonBankTransfer'])->name('portal.company-account-fee.bank-transfer.abandon');
    Route::get('/quota-apertura-conto/esito/{payment}', [CompanyAccountFeeController::class, 'success'])->name('portal.company-account-fee.success');

    // Admin Settori
    Route::get('/admin/settori', [AdminSectorController::class, 'index'])->name('admin.sectors.index')->middleware('backoffice');
    Route::post('/admin/settori', [AdminSectorController::class, 'store'])->name('admin.sectors.store')->middleware('backoffice');
    Route::put('/admin/settori/{sector}', [AdminSectorController::class, 'update'])->name('admin.sectors.update')->middleware('backoffice');
    Route::patch('/admin/settori/{sector}/toggle', [AdminSectorController::class, 'toggle'])->name('admin.sectors.toggle')->middleware('backoffice');
    Route::delete('/admin/settori/{sector}', [AdminSectorController::class, 'destroy'])->name('admin.sectors.destroy')->middleware('backoffice');

    // Admin piani di abbonamento (CRUD + revisione bonifici upgrade) — vedi AdminPlanController.
    Route::get('/admin/piani', [AdminPlanController::class, 'index'])->name('admin.plans.index')->middleware('backoffice');
    Route::post('/admin/piani', [AdminPlanController::class, 'store'])->name('admin.plans.store')->middleware('backoffice');
    Route::put('/admin/piani/{plan}', [AdminPlanController::class, 'update'])->name('admin.plans.update')->middleware('backoffice');
    Route::patch('/admin/piani/{plan}/toggle', [AdminPlanController::class, 'toggle'])->name('admin.plans.toggle')->middleware('backoffice');
    Route::delete('/admin/piani/{plan}', [AdminPlanController::class, 'destroy'])->name('admin.plans.destroy')->middleware('backoffice');
    Route::get('/admin/piani/bonifici', [AdminPlanController::class, 'pendingTransfers'])->name('admin.plans.pending-transfers')->middleware('backoffice');
    Route::post('/admin/piani/bonifici/{payment}/confirm', [AdminPlanController::class, 'confirmBankTransfer'])->name('admin.plans.confirm-transfer')->middleware('backoffice');
    Route::post('/admin/piani/bonifici/{payment}/reject', [AdminPlanController::class, 'rejectBankTransfer'])->name('admin.plans.reject-transfer')->middleware('backoffice');

    // Admin KYCard CRUD
    Route::get('/admin/ky-cards', [AdminKyCardController::class, 'index'])->name('admin.ky-cards.index')->middleware('backoffice');
    Route::get('/admin/ky-cards/create', [AdminKyCardController::class, 'create'])->name('admin.ky-cards.create')->middleware('backoffice');
    Route::post('/admin/ky-cards', [AdminKyCardController::class, 'store'])->name('admin.ky-cards.store')->middleware('backoffice');
    Route::get('/admin/ky-cards/{kyCard}/edit', [AdminKyCardController::class, 'edit'])->name('admin.ky-cards.edit')->middleware('backoffice');
    Route::put('/admin/ky-cards/{kyCard}', [AdminKyCardController::class, 'update'])->name('admin.ky-cards.update')->middleware('backoffice');
    Route::delete('/admin/ky-cards/{kyCard}', [AdminKyCardController::class, 'destroy'])->name('admin.ky-cards.destroy')->middleware('backoffice');
    Route::patch('/admin/ky-cards/{kyCard}/toggle', [AdminKyCardController::class, 'toggle'])->name('admin.ky-cards.toggle')->middleware('backoffice');
    Route::get('/admin/ky-cards/bonifici', [AdminKyCardController::class, 'pendingTransfers'])->name('admin.ky-cards.pending-transfers')->middleware('backoffice');
    Route::post('/admin/ky-cards/bonifici/{purchase}/confirm', [KyCardController::class, 'adminConfirmBankTransfer'])->name('admin.ky-cards.confirm-transfer')->middleware('backoffice');
    Route::post('/admin/ky-cards/bonifici/{purchase}/reject', [KyCardController::class, 'adminRejectBankTransfer'])->name('admin.ky-cards.reject-transfer')->middleware('backoffice');
    Route::post('/admin/ky-cards/acquisti/{purchase}/retry', [KyCardController::class, 'adminRetryCredit'])->name('admin.ky-cards.retry-credit')->middleware('backoffice');

    // ── LE TRE QUOTE IN UNA PAGINA SOLA (04/09/2026) ───────────────────────
    // Impostazioni delle tre quote una sotto l'altra, e gli elenchi dei
    // pagamenti in tre schede. Le rotte di SALVATAGGIO e di AZIONE sono
    // rimaste dove stavano, una per quota: sono quelle che conoscono le
    // regole del caso e hanno i test addosso.
    Route::get('/admin/quote', [QuoteAdminController::class, 'index'])->name('admin.quote.index')->middleware('backoffice');

    // Quote di iscrizione: conferma dei bonifici e impostazioni (31/08/2026).
    // L'indirizzo vecchio porta alla pagina unica, sulla scheda giusta: ci
    // puntano i link della scheda utente, i rimandi del controller dopo ogni
    // azione e i segnalibri di chi la usa da giorni.
    Route::get('/admin/quote-iscrizione', [QuoteAdminController::class, 'vecchiaPrivati'])->name('admin.registration-fees.index')->middleware('backoffice');
    Route::post('/admin/quote-iscrizione/impostazioni', [RegistrationFeeController::class, 'adminUpdateSettings'])->name('admin.registration-fees.settings')->middleware('backoffice');
    Route::post('/admin/quote-iscrizione/{payment}/conferma', [RegistrationFeeController::class, 'adminConfirmBankTransfer'])->name('admin.registration-fees.confirm')->middleware('backoffice');
    Route::post('/admin/quote-iscrizione/{payment}/rifiuta', [RegistrationFeeController::class, 'adminRejectBankTransfer'])->name('admin.registration-fees.reject')->middleware('backoffice');
    // Annullare una quota gia' saldata e chiederla a chi non l'ha pagata
    // (01/09/2026). La prima sta sulla pagina delle quote, la seconda sulla
    // scheda dell'utente: si chiede a UNO alla volta, mai a un elenco.
    Route::post('/admin/quote-iscrizione/{payment}/annulla', [RegistrationFeeController::class, 'adminCancel'])->name('admin.registration-fees.cancel')->middleware('backoffice');
    // Ripescaggio di un pagamento in euro incassato ma finito failed
    // (01/09/2026): la prova dell'incasso la raccoglie il controller.
    Route::post('/admin/quote-iscrizione/{payment}/riprova-accredito', [RegistrationFeeController::class, 'adminRetryCredit'])->name('admin.registration-fees.retry-credit')->middleware('backoffice');
    Route::post('/admin/users/{user}/quota-iscrizione/richiedi', [RegistrationFeeController::class, 'adminRequest'])->name('admin.registration-fees.request')->middleware('backoffice');
    // L'arretrato del 02/09/2026: chi era gia' stato approvato come agente
    // prima che la sospensione automatica esistesse.
    Route::post('/admin/users/{user}/quota-iscrizione/sospendi', [RegistrationFeeController::class, 'adminSuspendForAgentPath'])->name('admin.registration-fees.suspend')->middleware('backoffice');
    // Il trattamento di QUESTA persona (04/09/2026): quanti KY restituiti
    // pagando in euro, e se il fido aggiuntivo pagando in KY. Sta sulla sua
    // scheda e non su un elenco filtrato, come la richiesta e l'esonero: e'
    // una decisione con un nome sopra.
    Route::post('/admin/users/{user}/quota-iscrizione/trattamento', [RegistrationFeeController::class, 'adminSetTreatment'])->name('admin.registration-fees.treatment')->middleware('backoffice');
    // Diagnosi Stripe (01/09/2026): pagina di sola lettura per capire, dal
    // server e non per tentativi, perche' il checkout con carta non parte.
    // Vedi StripeDiagnosticsController.
    Route::get('/admin/diagnosi-stripe', [\App\Http\Controllers\Admin\StripeDiagnosticsController::class, 'show'])->name('admin.stripe-diagnostics')->middleware('backoffice');

    // Gift card (04/11/2026): bozze del catalogo, "Pubblica", acquisti, saldo euro
    // presso il fornitore. Sul server non c'e' artisan: da qui si fa tutto.
    // Solo backoffice pieno (la guardia e' anche nel controller).
    Route::get('/admin/gift-card/report', [\App\Http\Controllers\Admin\GiftCardReportController::class, 'report'])->name('admin.giftcards.report')->middleware('backoffice');
    Route::get('/admin/gift-card/report/esporta', [\App\Http\Controllers\Admin\GiftCardReportController::class, 'csv'])->name('admin.giftcards.report.csv')->middleware(['backoffice', 'throttle:10,1']);
    Route::get('/admin/gift-card/acquisti/{giftCardOrder}', [\App\Http\Controllers\Admin\GiftCardReportController::class, 'order'])->name('admin.giftcards.order')->middleware('backoffice');
    Route::get('/admin/gift-card/opzioni', [\App\Http\Controllers\Admin\GiftCardReportController::class, 'settings'])->name('admin.giftcards.settings')->middleware('backoffice');
    Route::post('/admin/gift-card/opzioni', [\App\Http\Controllers\Admin\GiftCardReportController::class, 'saveSettings'])->name('admin.giftcards.settings.save')->middleware(['backoffice', 'throttle:20,1']);
    Route::get('/admin/gift-card', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'index'])->name('admin.giftcards.index')->middleware('backoffice');
    Route::post('/admin/gift-card/sincronizza', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'sync'])->name('admin.giftcards.sync')->middleware(['backoffice', 'throttle:6,1']);
    Route::post('/admin/gift-card/pubblica-tutte', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'publishAll'])->name('admin.giftcards.publish-all')->middleware('backoffice');
    Route::post('/admin/gift-card/prodotti/{product}/pubblica', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'publish'])->name('admin.giftcards.publish')->middleware('backoffice');
    Route::post('/admin/gift-card/prodotti/{product}/ritira', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'unpublish'])->name('admin.giftcards.unpublish')->middleware('backoffice');
    Route::post('/admin/gift-card/acquisti/{giftCardOrder}/riprova', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'retry'])->name('admin.giftcards.retry')->middleware(['backoffice', 'throttle:20,1']);

    // Quote codice agente: elenco, impostazioni e conferma dei bonifici.
    Route::get('/admin/quote-codice-agente', [QuoteAdminController::class, 'vecchiaAgenti'])->name('admin.agent-code-fees.index')->middleware('backoffice');
    Route::post('/admin/quote-codice-agente/impostazioni', [AgentCodeFeeController::class, 'adminUpdateSettings'])->name('admin.agent-code-fees.settings')->middleware('backoffice');
    Route::post('/admin/quote-codice-agente/{payment}/conferma', [AgentCodeFeeController::class, 'adminConfirmBankTransfer'])->name('admin.agent-code-fees.confirm')->middleware('backoffice');
    Route::post('/admin/quote-codice-agente/{payment}/rifiuta', [AgentCodeFeeController::class, 'adminRejectBankTransfer'])->name('admin.agent-code-fees.reject')->middleware('backoffice');
    // Annullamento di una quota gia' saldata (01/09/2026): l'unica strada,
    // ora che i movimenti di quota non si eliminano piu' dalla pagina
    // Movimenti — quella rimetteva a posto i saldi e lasciava la quota
    // segnata come pagata.
    Route::post('/admin/quote-codice-agente/{payment}/annulla', [AgentCodeFeeController::class, 'adminCancel'])->name('admin.agent-code-fees.cancel')->middleware('backoffice');
    Route::post('/admin/quote-codice-agente/{payment}/riprova-accredito', [AgentCodeFeeController::class, 'adminRetryCredit'])->name('admin.agent-code-fees.retry-credit')->middleware('backoffice');
    // Esonero e revoca: stanno sulla SCHEDA DELL'UTENTE, non su un elenco
    Route::post('/admin/gift-card/prodotti/{product}/impostazioni', [\App\Http\Controllers\Admin\GiftCardAdminController::class, 'productSettings'])->name('admin.giftcards.product-settings')->middleware(['backoffice', 'throttle:30,1']);
    // filtrato. E' la stessa scelta fatta per la richiesta della quota
    // privati: un atto con un nome sopra, non un UPDATE di massa.
    Route::post('/admin/users/{user}/quota-codice-agente/esonera', [AgentCodeFeeController::class, 'adminWaive'])->name('admin.agent-code-fees.waive')->middleware('backoffice');
    Route::post('/admin/users/{user}/quota-codice-agente/revoca-esonero', [AgentCodeFeeController::class, 'adminRevokeWaiver'])->name('admin.agent-code-fees.revoke-waiver')->middleware('backoffice');
    Route::post('/admin/users/{user}/quota-codice-agente/trattamento', [AgentCodeFeeController::class, 'adminSetTreatment'])->name('admin.agent-code-fees.treatment')->middleware('backoffice');

    // Quote apertura conto delle aziende (03/09/2026): elenco, impostazioni,
    // bonifici, annullamento e ripescaggio. Gemelle delle altre due.
    Route::get('/admin/quote-apertura-conto', [QuoteAdminController::class, 'vecchiaAziende'])->name('admin.company-account-fees.index')->middleware('backoffice');
    Route::post('/admin/quote-apertura-conto/impostazioni', [CompanyAccountFeeController::class, 'adminUpdateSettings'])->name('admin.company-account-fees.settings')->middleware('backoffice');
    Route::post('/admin/quote-apertura-conto/{payment}/conferma', [CompanyAccountFeeController::class, 'adminConfirmBankTransfer'])->name('admin.company-account-fees.confirm')->middleware('backoffice');
    Route::post('/admin/quote-apertura-conto/{payment}/rifiuta', [CompanyAccountFeeController::class, 'adminRejectBankTransfer'])->name('admin.company-account-fees.reject')->middleware('backoffice');
    Route::post('/admin/quote-apertura-conto/{payment}/annulla', [CompanyAccountFeeController::class, 'adminCancel'])->name('admin.company-account-fees.cancel')->middleware('backoffice');
    Route::post('/admin/quote-apertura-conto/{payment}/riprova-accredito', [CompanyAccountFeeController::class, 'adminRetryCredit'])->name('admin.company-account-fees.retry-credit')->middleware('backoffice');
    // La richiesta sta sulla SCHEDA DELL'AZIENDA e non su un elenco filtrato:
    // e' un atto con un nome sopra, non un UPDATE di massa su milleduecento
    // anagrafiche importate.
    Route::post('/admin/users/{user}/quota-apertura-conto/richiedi', [CompanyAccountFeeController::class, 'adminRequest'])->name('admin.company-account-fees.request')->middleware('backoffice');
    // Il trattamento della singola azienda (04/09/2026): quanti KY pagando in
    // euro, e se il fido aggiuntivo pagando in KY. Sta anche questo sulla
    // scheda, per lo stesso motivo della richiesta qui sopra.
    Route::post('/admin/users/{user}/quota-apertura-conto/trattamento', [CompanyAccountFeeController::class, 'adminSetTreatment'])->name('admin.company-account-fees.treatment')->middleware('backoffice');

    // -- Card NFC fisiche (Admin) -----------------------------------------
    Route::get('/admin/nfc-cards', [AdminNfcCardController::class, 'index'])->name('admin.nfc-cards.index')->middleware('backoffice');
    Route::get('/admin/nfc-cards/create', [AdminNfcCardController::class, 'create'])->name('admin.nfc-cards.create')->middleware('backoffice');
    Route::post('/admin/nfc-cards', [AdminNfcCardController::class, 'store'])->name('admin.nfc-cards.store')->middleware('backoffice');
    Route::get('/admin/nfc-cards/bulk', [AdminNfcCardController::class, 'bulkCreate'])->name('admin.nfc-cards.bulk-create')->middleware('backoffice');
    Route::post('/admin/nfc-cards/bulk', [AdminNfcCardController::class, 'bulkStore'])->name('admin.nfc-cards.bulk-store')->middleware('backoffice');
    Route::get('/admin/nfc-cards/{nfcCard}', [AdminNfcCardController::class, 'show'])->name('admin.nfc-cards.show')->middleware('backoffice');
    Route::post('/admin/nfc-cards/{nfcCard}/mark-issued', [AdminNfcCardController::class, 'markIssued'])->name('admin.nfc-cards.mark-issued')->middleware('backoffice');
    Route::post('/admin/nfc-cards/{nfcCard}/mark-shipped', [AdminNfcCardController::class, 'markShipped'])->name('admin.nfc-cards.mark-shipped')->middleware('backoffice');
    Route::post('/admin/nfc-cards/{nfcCard}/mark-delivered', [AdminNfcCardController::class, 'markDelivered'])->name('admin.nfc-cards.mark-delivered')->middleware('backoffice');
    Route::post('/admin/nfc-cards/{nfcCard}/revoke', [AdminNfcCardController::class, 'revoke'])->name('admin.nfc-cards.revoke')->middleware('backoffice');

    Route::get('/admin/ky-cards/ordini', [KyCardController::class, 'adminOrders'])->name('admin.ky-cards.orders')->middleware('backoffice');

        Route::get('/admin', [AdminController::class, 'dashboard'])->name('admin.dashboard')->middleware('backoffice');

    Route::get('/admin/users', [UserController::class, 'users'])->name('admin.users.index')->middleware('backoffice');
    Route::post('/admin/users', [UserController::class, 'storeUser'])->name('admin.users.store')->middleware('backoffice');
    Route::post('/admin/users/verifica-tutti', [UserController::class, 'verifyAllUsers'])->name('admin.users.verify-all')->middleware('backoffice');
    Route::get('/admin/users/{user}', [UserController::class, 'showUser'])->name('admin.users.show')->middleware('backoffice');
    Route::post('/admin/users/{user}', [UserController::class, 'updateUser'])->name('admin.users.update')->middleware('backoffice');
    Route::post('/admin/users/{user}/verifica-email', [UserController::class, 'verifyUserEmail'])->name('admin.users.verify-email')->middleware('backoffice');
    // Soccorso per chi resta fermo alla firma del contratto (08/09/2026).
    Route::post('/admin/users/{user}/contratto/reinvia-otp', [UserController::class, 'resendContractOtp'])->name('admin.users.contract-otp')->middleware('backoffice');
    Route::post('/admin/users/{user}/contratto/firma-assistita', [UserController::class, 'signContractAssisted'])->name('admin.users.contract-assisted')->middleware('backoffice');
    Route::post('/admin/users/{user}/password', [UserController::class, 'changePasswordUser'])->name('admin.users.password')->middleware('backoffice');
    Route::delete('/admin/users/{user}/sessioni/{sessionId}', [UserController::class, 'terminateUserSession'])->name('admin.users.sessions.terminate')->middleware('backoffice');
    Route::delete('/admin/users/{user}/sessioni', [UserController::class, 'terminateAllUserSessions'])->name('admin.users.sessions.terminate-all')->middleware('backoffice');

    Route::get('/admin/roles', [RoleController::class, 'roles'])->name('admin.roles.index')->middleware('backoffice');
    Route::post('/admin/roles', [RoleController::class, 'storeRole'])->name('admin.roles.store')->middleware('backoffice');
    Route::post('/admin/roles/{role}', [RoleController::class, 'updateRole'])->name('admin.roles.update')->middleware('backoffice');

    Route::get('/admin/companies', [CompanyController::class, 'companies'])->name('admin.companies.index')->middleware('backoffice');
    Route::post('/admin/companies/bulk', [CompanyController::class, 'bulkAction'])->name('admin.companies.bulk')->middleware('backoffice');
    Route::post('/admin/companies/geocode-missing', [CompanyController::class, 'geocodeMissing'])->name('admin.companies.geocode-missing')->middleware('backoffice');
    Route::get('/admin/companies/{company}', [CompanyController::class, 'showCompany'])->name('admin.companies.show')->middleware('backoffice');
    Route::post('/admin/companies/{company}/broker', [CompanyController::class, 'assignBroker'])->name('admin.companies.broker')->middleware('backoffice');
    Route::post('/admin/companies/{company}/address', [CompanyController::class, 'updateAddress'])->name('admin.companies.address')->middleware('backoffice');
    Route::post('/admin/companies/{company}/sector', [CompanyController::class, 'updateSector'])->name('admin.companies.sector')->middleware('backoffice');
    Route::post('/admin/companies/{company}/credit-limit', [CreditLimitController::class, 'setCreditLimit'])->name('admin.companies.credit-limit')->middleware('backoffice');
    Route::post('/admin/companies/{company}/max-balance', [CreditLimitController::class, 'setMaxBalance'])->name('admin.companies.max-balance')->middleware('backoffice');
    Route::get('/admin/richieste-fido', [CreditLimitController::class, 'creditLimitRequests'])->name('admin.credit-requests.index')->middleware('backoffice');
    Route::post('/admin/richieste-fido/{creditRequest}/approve', [CreditLimitController::class, 'approveCreditRequest'])->name('admin.credit-requests.approve')->middleware('backoffice');
    Route::post('/admin/richieste-fido/{creditRequest}/reject', [CreditLimitController::class, 'rejectCreditRequest'])->name('admin.credit-requests.reject')->middleware('backoffice');
    Route::post('/admin/companies/{company}/suspend', [CompanyController::class, 'suspendCompany'])->name('admin.companies.suspend')->middleware('backoffice');
    Route::post('/admin/companies/{company}/unsuspend', [CompanyController::class, 'unsuspendCompany'])->name('admin.companies.unsuspend')->middleware('backoffice');
    Route::post('/admin/companies/{company}/activate', [CompanyController::class, 'activateCompany'])->name('admin.companies.activate')->middleware('backoffice');
    Route::post('/admin/companies/{company}/deactivate', [CompanyController::class, 'deactivateCompany'])->name('admin.companies.deactivate')->middleware('backoffice');
    Route::post('/admin/companies/{company}/plan', [CompanyController::class, 'updatePlan'])->name('admin.companies.plan')->middleware('backoffice');
    Route::post('/admin/companies/{company}/ky-percentage', [CompanyController::class, 'updateKyPercentage'])->name('admin.companies.ky-percentage')->middleware('backoffice');
    Route::post('/admin/companies/{company}/ecommerce/tokens', [CompanyEcommerceController::class, 'createToken'])->name('admin.companies.ecommerce.token')->middleware('backoffice');
    Route::delete('/admin/companies/{company}/ecommerce/tokens/{apiToken}', [CompanyEcommerceController::class, 'revokeToken'])->name('admin.companies.ecommerce.token.revoke')->middleware('backoffice');
    Route::post('/admin/companies/{company}/ecommerce/webhooks', [CompanyEcommerceController::class, 'createWebhook'])->name('admin.companies.ecommerce.webhook')->middleware('backoffice');
    Route::post('/admin/companies/{company}/ecommerce/webhooks/{webhook}/toggle', [CompanyEcommerceController::class, 'toggleWebhook'])->name('admin.companies.ecommerce.webhook.toggle')->middleware('backoffice');
    Route::delete('/admin/companies/{company}/ecommerce/webhooks/{webhook}', [CompanyEcommerceController::class, 'deleteWebhook'])->name('admin.companies.ecommerce.webhook.delete')->middleware('backoffice');
    Route::post('/admin/companies/{company}/ecommerce/pairings/{pairing}/approve', [CompanyEcommerceController::class, 'approvePairing'])->name('admin.companies.ecommerce.pairing.approve')->middleware('backoffice');
    Route::post('/admin/companies/{company}/ecommerce/pairings/{pairing}/reject', [CompanyEcommerceController::class, 'rejectPairing'])->name('admin.companies.ecommerce.pairing.reject')->middleware('backoffice');

    // Metodi di pagamento EUR configurati dall'admin per conto dell'azienda — vedi Admin\CompanyPaymentGatewayController.
    Route::post('/admin/companies/{company}/pagamenti/{provider}', [CompanyPaymentGatewayController::class, 'update'])->name('admin.companies.payment-gateways.update')->middleware('backoffice');
    Route::post('/admin/companies/{company}/pagamenti/{provider}/attiva', [CompanyPaymentGatewayController::class, 'toggleActive'])->name('admin.companies.payment-gateways.toggle')->middleware('backoffice');
    Route::delete('/admin/companies/{company}/pagamenti/{provider}', [CompanyPaymentGatewayController::class, 'destroy'])->name('admin.companies.payment-gateways.destroy')->middleware('backoffice');
    Route::get('/admin/companies/{company}/purge-test', [TestDataPurgeController::class, 'confirmCompany'])->name('admin.companies.purge-test')->middleware('backoffice');
    Route::post('/admin/companies/{company}/purge-test', [TestDataPurgeController::class, 'purgeCompany'])->name('admin.companies.purge-test.destroy')->middleware('backoffice');
    Route::post('/admin/payment-plans/{plan}/cancel', [CompanyController::class, 'cancelPaymentPlan'])->name('admin.payment-plans.cancel')->middleware('backoffice');
    Route::post('/admin/netting/{proposal}/cancel', [CompanyController::class, 'cancelNettingProposal'])->name('admin.netting.cancel')->middleware('backoffice');
    // Abbonamenti dei portali (sola lettura) — vedi Admin\MandateSubscriptionAdminController.
    Route::get('/admin/abbonamenti', [\App\Http\Controllers\Admin\MandateSubscriptionAdminController::class, 'index'])->name('admin.mandate-subscriptions.index')->middleware('backoffice');
    Route::get('/admin/webhooks/deliveries', [AdminWebhookController::class, 'webhookDeliveries'])->name('admin.webhook-deliveries')->middleware('backoffice');
    Route::post('/admin/webhooks/deliveries/{delivery}/retry', [AdminWebhookController::class, 'retryWebhook'])->name('admin.webhook-deliveries.retry')->middleware('backoffice');
    // Consegne verso le APPLICAZIONI del circuito (kshop), non verso le aziende.
    Route::get('/admin/webhooks/applicazioni', [AdminWebhookController::class, 'clientDeliveries'])->name('admin.client-webhook-deliveries')->middleware('backoffice');
    Route::post('/admin/webhooks/applicazioni/{delivery}/riprova', [AdminWebhookController::class, 'retryClientDelivery'])->name('admin.client-webhook-deliveries.retry')->middleware('backoffice');

    Route::get('/admin/accounts', [AdminAccountController::class, 'accounts'])->name('admin.accounts.index')->middleware('backoffice');
    Route::get('/admin/accounts/{account}', [AdminAccountController::class, 'showAccount'])->name('admin.accounts.show')->middleware('backoffice');
    Route::post('/admin/accounts/{account}', [AdminAccountController::class, 'updateAccount'])->name('admin.accounts.update')->middleware('backoffice');
    Route::post('/admin/accounts/{account}/limiti-proprietario', [AdminAccountController::class, 'updateOwnerLimits'])->name('admin.accounts.owner-limits')->middleware('backoffice');
    Route::post('/admin/accounts/{account}/sblocca', [AdminAccountController::class, 'unlockAccount'])->name('admin.accounts.unlock')->middleware('backoffice');
    Route::get('/admin/accounts/{account}/purge-test', [TestDataPurgeController::class, 'confirmAccount'])->name('admin.accounts.purge-test')->middleware('backoffice');
    Route::post('/admin/accounts/{account}/purge-test', [TestDataPurgeController::class, 'purgeAccount'])->name('admin.accounts.purge-test.destroy')->middleware('backoffice');
    Route::get('/admin/accounts/{account}/statement', [StatementController::class, 'adminDownload'])->name('admin.accounts.statement')->middleware('backoffice');

    // Emissione KY sovrana (solo super admin)
    Route::get('/admin/emissione-ky', [EmissionController::class, 'emitKyForm'])->name('admin.ky.emit')->middleware('backoffice');
    Route::post('/admin/emissione-ky', [EmissionController::class, 'emitKy'])->name('admin.ky.emit.submit')->middleware('backoffice');

    // Integrità contabile circuito
    Route::get('/admin/integrita', [\App\Http\Controllers\Admin\AdminIntegrityController::class, 'index'])->name('admin.integrity.index')->middleware('backoffice');
    Route::post('/admin/integrita/fix-all', [\App\Http\Controllers\Admin\AdminIntegrityController::class, 'fixAll'])->name('admin.integrity.fix-all')->middleware('backoffice');
    Route::post('/admin/integrita/fix/{accountId}', [\App\Http\Controllers\Admin\AdminIntegrityController::class, 'fixAccount'])->name('admin.integrity.fix-account')->middleware('backoffice');

    Route::get('/admin/report', [AdminController::class, 'report'])->name('admin.report')->middleware('backoffice');
    Route::get('/admin/pagamenti-non-riusciti', [\App\Http\Controllers\Admin\FailedPaymentController::class, 'index'])->name('admin.failed-payments.index')->middleware('backoffice');
    Route::get('/admin/audit', [AuditController::class, 'auditLog'])->name('admin.audit')->middleware('backoffice');
    Route::get('/admin/audit/export-csv', [AuditController::class, 'exportAuditCsv'])->name('admin.audit.export-csv')->middleware('backoffice');
    Route::get('/admin/analytics', [AdminController::class, 'analytics'])->name('admin.analytics')->middleware('backoffice');
    Route::get('/admin/circuito', [AdminController::class, 'circuito'])->name('admin.circuito')->middleware('backoffice');
    Route::get('/admin/branding', [BrandingController::class, 'branding'])->name('admin.branding')->middleware('backoffice');
Route::get('/admin/contratto',   [AdminContractController::class, 'contractSettings'])->name('admin.contract-settings')->middleware('backoffice');
Route::patch('/admin/contratto', [AdminContractController::class, 'contractSettingsUpdate'])->name('admin.contract-settings.update')->middleware('backoffice');
Route::post('/admin/contratto/testo', [AdminContractController::class, 'contractTextUpdate'])->name('admin.contract-text.update')->middleware('backoffice');
Route::post('/admin/contratto/annulla-rifirma', [AdminContractController::class, 'cancelResign'])->name('admin.contract-resign.cancel')->middleware('backoffice');
Route::post('/admin/contratto/testo-agente', [AdminContractController::class, 'agentContractTextUpdate'])->name('admin.agent-contract-text.update')->middleware('backoffice');
Route::post('/admin/contratto/testo-direttive-agente', [AdminContractController::class, 'agentDirectivesTextUpdate'])->name('admin.agent-directives-text.update')->middleware('backoffice');
Route::get('/admin/contratto/firme',             [AdminContractController::class, 'contractSignatures'])->name('admin.contract-signatures')->middleware('backoffice');
Route::get('/admin/contratto/firme/export',      [AdminContractController::class, 'contractSignaturesExport'])->name('admin.contract-signatures.export')->middleware('backoffice');
Route::get('/admin/contratto/firme/{signature}', [AdminContractController::class, 'contractSignatureShow'])->name('admin.contract-signatures.show')->middleware('backoffice');
Route::get('/admin/contratto/firme/{signature}/pdf', [AdminContractController::class, 'contractSignatureExportSingle'])->name('admin.contract-signatures.export-single')->middleware('backoffice');
    Route::patch('/admin/branding', [BrandingController::class, 'brandingUpdate'])->name('admin.branding.update')->middleware('backoffice');

    // Web Push subscriptions
    Route::get('/push/vapid-key', [PushSubscriptionController::class, 'vapidKey'])->name('push.vapid-key');
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'subscribe'])->name('push.subscribe');
    Route::delete('/push/subscribe', [PushSubscriptionController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::get('/admin/report/export-csv', [AdminController::class, 'exportCsv'])->name('admin.report.export-csv')->middleware('backoffice');
    Route::get('/admin/transfers', [AdminController::class, 'transfers'])->name('admin.transfers.index')->middleware('backoffice');
    Route::get('/admin/transfers/{transfer}/origine', [AdminController::class, 'transferOrigin'])->name('admin.transfers.origin')->middleware('backoffice');
    Route::post('/admin/transfers/{transfer}/refund', [AdminController::class, 'refundTransfer'])->name('admin.transfers.refund')->middleware('backoffice');
    Route::post('/admin/transfers/bulk-delete', [AdminController::class, 'bulkDestroyTransfers'])->name('admin.transfers.bulk-destroy')->middleware('backoffice');
    Route::post('/admin/transfers/{transfer}/delete', [AdminController::class, 'destroyTransfer'])->name('admin.transfers.destroy')->middleware('backoffice');

    Route::get('/admin/limits', [CreditLimitController::class, 'limits'])->name('admin.limits.index')->middleware('backoffice');
    Route::post('/admin/limits', [CreditLimitController::class, 'updateLimitDefaults'])->name('admin.limits.update')->middleware('backoffice');

    // Campanella notifiche del backoffice (02/12/2026): le rotte sono sempre
    // ammesse a qualunque operatore di backoffice, vedi EnsureCanAccessBackoffice.
    Route::get('/admin/notifiche', [AdminNotificationController::class, 'index'])->name('admin.notifications.index')->middleware('backoffice');
    Route::post('/admin/notifiche/letti-tutti', [AdminNotificationController::class, 'markAllRead'])->name('admin.notifications.read-all')->middleware('backoffice');
    Route::post('/admin/notifiche/{id}/letto', [AdminNotificationController::class, 'markRead'])->name('admin.notifications.read')->middleware('backoffice');

    Route::get('/admin/kyc', [KycController::class, 'adminIndex'])->name('admin.kyc.index')->middleware('backoffice');
    Route::get('/admin/kyc/{company}', [KycController::class, 'adminShow'])->name('admin.kyc.show')->middleware('backoffice');
    Route::post('/admin/kyc/{company}/approve', [KycController::class, 'approve'])->name('admin.kyc.approve')->middleware('backoffice');
    Route::post('/admin/kyc/{company}/reject', [KycController::class, 'reject'])->name('admin.kyc.reject')->middleware('backoffice');
    Route::post('/admin/kyc/{company}/request-docs', [KycController::class, 'requestMoreDocs'])->name('admin.kyc.request-docs')->middleware('backoffice');

    Route::get('/admin/listings', [ListingController::class, 'adminIndex'])->name('admin.listings.index')->middleware('backoffice');
    Route::get('/admin/listings/crea', [ListingController::class, 'adminCreate'])->name('admin.listings.create')->middleware('backoffice');
    Route::post('/admin/listings', [ListingController::class, 'adminStore'])->name('admin.listings.store')->middleware('backoffice');
    Route::post('/admin/listings/{listing}/status', [ListingController::class, 'adminUpdateStatus'])->name('admin.listings.status')->middleware('backoffice');
    Route::get('/admin/listings/ordini', [ListingController::class, 'adminOrders'])->name('admin.listings.orders')->middleware('backoffice');
    // Export/import CSV prodotti per conto di un'azienda (05/11/2026).
    Route::get('/admin/listings/csv', [\App\Http\Controllers\ListingCsvController::class, 'index'])->name('admin.listings.csv.index')->middleware('backoffice');
    Route::get('/admin/listings/csv/esporta', [\App\Http\Controllers\ListingCsvController::class, 'export'])->name('admin.listings.csv.export')->middleware('backoffice');
    Route::post('/admin/listings/csv/esporta', [\App\Http\Controllers\ListingCsvController::class, 'export'])->name('admin.listings.csv.export-selected')->middleware(['backoffice', 'throttle:30,1']);
    Route::post('/admin/listings/csv/analizza', [\App\Http\Controllers\ListingCsvController::class, 'analyze'])->name('admin.listings.csv.analyze')->middleware(['backoffice', 'throttle:20,1']);
    Route::post('/admin/listings/csv/importa', [\App\Http\Controllers\ListingCsvController::class, 'import'])->name('admin.listings.csv.import')->middleware(['backoffice', 'throttle:20,1']);

    // Admin categorie/sotto-categorie shop (2026-08-12, richiesta di Laura) — vedi AdminListingCategoryController.
    Route::get('/admin/listings/categorie', [AdminListingCategoryController::class, 'index'])->name('admin.listing-categories.index')->middleware('backoffice');
    Route::post('/admin/listings/categorie', [AdminListingCategoryController::class, 'store'])->name('admin.listing-categories.store')->middleware('backoffice');
    Route::put('/admin/listings/categorie/{listingCategory}', [AdminListingCategoryController::class, 'update'])->name('admin.listing-categories.update')->middleware('backoffice');
    Route::patch('/admin/listings/categorie/{listingCategory}/toggle', [AdminListingCategoryController::class, 'toggle'])->name('admin.listing-categories.toggle')->middleware('backoffice');
    Route::delete('/admin/listings/categorie/{listingCategory}', [AdminListingCategoryController::class, 'destroy'])->name('admin.listing-categories.destroy')->middleware('backoffice');

    // Attributi dei prodotti variabili (2026-08-25, fase D) — li gestisce
    // l'admin, il venditore sceglie fra questi. Stesso schema delle categorie.
    Route::get('/admin/listings/attributi', [AdminListingAttributeController::class, 'index'])->name('admin.listing-attributes.index')->middleware('backoffice');
    Route::post('/admin/listings/attributi', [AdminListingAttributeController::class, 'store'])->name('admin.listing-attributes.store')->middleware('backoffice');
    Route::put('/admin/listings/attributi/{listingAttribute}', [AdminListingAttributeController::class, 'update'])->name('admin.listing-attributes.update')->middleware('backoffice');
    Route::patch('/admin/listings/attributi/{listingAttribute}/toggle', [AdminListingAttributeController::class, 'toggle'])->name('admin.listing-attributes.toggle')->middleware('backoffice');
    Route::delete('/admin/listings/attributi/{listingAttribute}', [AdminListingAttributeController::class, 'destroy'])->name('admin.listing-attributes.destroy')->middleware('backoffice');
    Route::post('/admin/listings/attributi/{listingAttribute}/valori', [AdminListingAttributeController::class, 'storeValue'])->name('admin.listing-attributes.values.store')->middleware('backoffice');
    Route::put('/admin/listings/valori/{value}', [AdminListingAttributeController::class, 'updateValue'])->name('admin.listing-attributes.values.update')->middleware('backoffice');
    Route::patch('/admin/listings/valori/{value}/toggle', [AdminListingAttributeController::class, 'toggleValue'])->name('admin.listing-attributes.values.toggle')->middleware('backoffice');
    Route::delete('/admin/listings/valori/{value}', [AdminListingAttributeController::class, 'destroyValue'])->name('admin.listing-attributes.values.destroy')->middleware('backoffice');

    // Admin "Offerte della settimana" (2026-08-13, richiesta di Laura) — vedi AdminListingOfferController.
    Route::get('/admin/listings/offerte', [AdminListingOfferController::class, 'index'])->name('admin.listing-offers.index')->middleware('backoffice');
    Route::get('/admin/listings/offerte/crea', [AdminListingOfferController::class, 'create'])->name('admin.listing-offers.create')->middleware('backoffice');
    Route::post('/admin/listings/offerte', [AdminListingOfferController::class, 'store'])->name('admin.listing-offers.store')->middleware('backoffice');
    Route::delete('/admin/listings/offerte/{listingOffer}', [AdminListingOfferController::class, 'destroy'])->name('admin.listing-offers.destroy')->middleware('backoffice');

    Route::get('/admin/announcements', [AnnouncementController::class, 'adminIndex'])->name('admin.announcements.index')->middleware('backoffice');
    Route::post('/admin/announcements/{announcement}/status', [AnnouncementController::class, 'adminUpdateStatus'])->name('admin.announcements.status')->middleware('backoffice');

    // Cashback rules (admin)
    Route::get('/admin/cashback', [CashbackRuleController::class, 'index'])->name('admin.cashback.index')->middleware('backoffice');
    Route::get('/admin/cashback/create', [CashbackRuleController::class, 'create'])->name('admin.cashback.create')->middleware('backoffice');
    Route::post('/admin/cashback', [CashbackRuleController::class, 'store'])->name('admin.cashback.store')->middleware('backoffice');
    Route::get('/admin/cashback/{cashbackRule}/edit', [CashbackRuleController::class, 'edit'])->name('admin.cashback.edit')->middleware('backoffice');
    Route::put('/admin/cashback/{cashbackRule}', [CashbackRuleController::class, 'update'])->name('admin.cashback.update')->middleware('backoffice');
    Route::delete('/admin/cashback/{cashbackRule}', [CashbackRuleController::class, 'destroy'])->name('admin.cashback.destroy')->middleware('backoffice');
    Route::post('/admin/cashback/{cashbackRule}/toggle', [CashbackRuleController::class, 'toggleActive'])->name('admin.cashback.toggle')->middleware('backoffice');

    // ── Commissioni transazioni (admin) ───────────────────────────────────────
    Route::get('/admin/fees', [AdminFeeController::class, 'index'])->name('admin.fees.index')->middleware('backoffice');
    Route::get('/admin/fees/create', [AdminFeeController::class, 'create'])->name('admin.fees.create')->middleware('backoffice');
    Route::post('/admin/fees', [AdminFeeController::class, 'store'])->name('admin.fees.store')->middleware('backoffice');
    Route::get('/admin/fees/{fee}/edit', [AdminFeeController::class, 'edit'])->name('admin.fees.edit')->middleware('backoffice');
    Route::put('/admin/fees/{fee}', [AdminFeeController::class, 'update'])->name('admin.fees.update')->middleware('backoffice');
    Route::delete('/admin/fees/{fee}', [AdminFeeController::class, 'destroy'])->name('admin.fees.destroy')->middleware('backoffice');
    Route::post('/admin/fees/{fee}/toggle', [AdminFeeController::class, 'toggle'])->name('admin.fees.toggle')->middleware('backoffice');

    // ── Comunicazione massiva (admin) ─────────────────────────────────────────
    Route::get('/admin/broadcast', [AdminBroadcastController::class, 'index'])->name('admin.broadcast.index')->middleware('backoffice');
    Route::get('/admin/broadcast/preview', [AdminBroadcastController::class, 'preview'])->name('admin.broadcast.preview')->middleware('backoffice');
    Route::post('/admin/broadcast', [AdminBroadcastController::class, 'send'])->name('admin.broadcast.send')->middleware('backoffice');

    // ── Messaggi assistenza (admin) ───────────────────────────────────────────
    Route::get('/admin/support', [AdminController::class, 'supportMessages'])->name('admin.support.index')->middleware('backoffice');
    Route::post('/admin/support/{message}/resolve', [AdminController::class, 'resolveSupport'])->name('admin.support.resolve')->middleware('backoffice');

    // ── Cache (admin) ─────────────────────────────────────────────────────────
    Route::post('/admin/cache/clear', [AdminController::class, 'clearCache'])->name('admin.cache.clear')->middleware('backoffice');

    // ── Visibilità menu utenti (admin) ────────────────────────────────────────
    Route::get('/admin/menu-visibility',          [\App\Http\Controllers\Admin\AdminMenuVisibilityController::class, 'index'])  ->name('admin.menu-visibility.index')->middleware('backoffice');

    // MLM (KNM) — albero agenti, punti, qualifiche, bonus, commissioni.
    // Dietro il flag kmoney.mlm_enabled (vedi config/kmoney.php e
    // EnsureMlmEnabled): a flag spento tutte queste rotte rispondono 404.
    Route::middleware('mlm.enabled')->group(function () {
        Route::get('/admin/mlm', [MlmController::class, 'index'])->name('admin.mlm.index')->middleware('backoffice');
        // NB: registrata PRIMA di /admin/mlm/{user}, altrimenti "richieste" viene catturato come {user} -> 404
        Route::get('/admin/mlm/richieste', [AdminMlmAgentRequestController::class, 'index'])->name('admin.mlm.requests.index')->middleware('backoffice');

        // Assegnazione clienti in blocco (2026-08-13, richiesta di Laura: dopo
        // l'import di tutti i clienti/conti da un altro sistema, servono modi
        // rapidi per assegnarli manualmente ai rispettivi agenti, invece di uno
        // alla volta con /riassegna qui sotto). NB: registrata PRIMA di
        // /admin/mlm/{user}, stessa accortezza di "richieste" sopra.
        Route::get('/admin/mlm/assegnazione-clienti', [MlmController::class, 'clientAssignments'])->name('admin.mlm.clients.assign-form')->middleware('backoffice');
        Route::post('/admin/mlm/assegnazione-clienti', [MlmController::class, 'bulkAssignClients'])->name('admin.mlm.clients.assign')->middleware('backoffice');
        // Segnalazioni aziende (2026-07-29): l'admin vede TUTTE le segnalazioni
        // di tutti gli agenti. AGGIORNAMENTO 30/07/2026: l'admin e' anche
        // l'unico che puo' segnare "contratto firmato"/"non riuscita" (prima
        // era l'agente, vedi CompanyReportService).
        Route::get('/admin/segnalazioni-aziende', [AdminCompanyReportController::class, 'index'])->name('admin.company-reports.index')->middleware('backoffice');
        Route::post('/admin/segnalazioni-aziende/{companyReport}/contratto-firmato', [AdminCompanyReportController::class, 'sign'])->name('admin.company-reports.sign')->middleware('backoffice');
        Route::post('/admin/segnalazioni-aziende/{companyReport}/rifiuta', [AdminCompanyReportController::class, 'reject'])->name('admin.company-reports.reject')->middleware('backoffice');
        Route::get('/admin/mlm/{user}', [MlmController::class, 'show'])->name('admin.mlm.show')->middleware('backoffice');
        Route::get('/admin/mlm/{user}/promuovi', [MlmController::class, 'promoteForm'])->name('admin.mlm.promote-form')->middleware('backoffice');
        Route::get('/admin/mlm-albero', [MlmController::class, 'tree'])->name('admin.mlm.tree.roots')->middleware('backoffice');
        Route::get('/admin/mlm-albero/{user}', [MlmController::class, 'tree'])->name('admin.mlm.tree')->middleware('backoffice');
        Route::get('/admin/mlm-albero/{user}/sposta', [MlmController::class, 'moveForm'])->name('admin.mlm.tree.move-form')->middleware('backoffice');
        Route::post('/admin/mlm-albero/{user}/sposta', [MlmController::class, 'move'])->name('admin.mlm.tree.move')->middleware('backoffice');

        // Riassegnazione clienti a un altro agente (2026-07-27, punto 2, richiesta di Laura).
        Route::get('/admin/mlm/clienti/{user}/riassegna', [MlmController::class, 'reassignClientForm'])->name('admin.mlm.clients.reassign-form')->middleware('backoffice');
        Route::post('/admin/mlm/clienti/{user}/riassegna', [MlmController::class, 'reassignClient'])->name('admin.mlm.clients.reassign')->middleware('backoffice');

        // Impostazioni MLM (requisiti qualifiche + scadenza punti) — per test rapidi, vedi MlmSettingsController.
        Route::get('/admin/mlm-impostazioni', [MlmSettingsController::class, 'edit'])->name('admin.mlm.settings.edit')->middleware('backoffice');
        Route::post('/admin/mlm-impostazioni', [MlmSettingsController::class, 'update'])->name('admin.mlm.settings.update')->middleware('backoffice');
        Route::post('/admin/mlm-impostazioni/ricalcola', [MlmSettingsController::class, 'recalculateNow'])->name('admin.mlm.settings.recalculate')->middleware('backoffice');
        // Backfill una tantum cassetto kmoney (2026-07-30) — niente terminale su kosmopay.it, vedi MlmSettingsController::backfillWalletLedger().
        Route::post('/admin/mlm-impostazioni/backfill-cassetto', [MlmSettingsController::class, 'backfillWalletLedger'])->name('admin.mlm.settings.backfill-wallet-ledger')->middleware('backoffice');
        // Annullamento dei Bonus Diretti KNM gia' generati + storno KY (2026-08-14) — vedi MlmSettingsController::cancelDirectBonuses().
        Route::post('/admin/mlm-impostazioni/annulla-bonus-diretti', [MlmSettingsController::class, 'cancelDirectBonuses'])->name('admin.mlm.settings.cancel-direct-bonuses')->middleware('backoffice');

        // Radice unica del sistema MLM (2026-07-15) — vedi MlmTreeService::setSystemRootAgent().
        Route::get('/admin/mlm-impostazioni/radice', [MlmSettingsController::class, 'rootAgentForm'])->name('admin.mlm.settings.root-agent')->middleware('backoffice');
        Route::post('/admin/mlm-impostazioni/radice', [MlmSettingsController::class, 'updateRootAgent'])->name('admin.mlm.settings.root-agent.update')->middleware('backoffice');

        // Simulatore compensi (2026-07-21): anteprima punti/commissioni/bonus
        // coi motori reali in transazione sempre annullata — non scrive nulla.
        Route::get('/admin/mlm-simulatore', [MlmSimulatorController::class, 'show'])->name('admin.mlm.simulator.show')->middleware('backoffice');
        Route::post('/admin/mlm-simulatore/ricarica', [MlmSimulatorController::class, 'simulateDeposit'])->name('admin.mlm.simulator.deposit')->middleware('backoffice');
        Route::post('/admin/mlm-simulatore/basiq', [MlmSimulatorController::class, 'simulateBasiq'])->name('admin.mlm.simulator.basiq')->middleware('backoffice');

        // Punti/agenti "omaggio" (2026-07-14): assegnazione in blocco da /admin/mlm, vedi MlmMetricGrantController.
        Route::post('/admin/mlm-punti-omaggio', [MlmMetricGrantController::class, 'store'])->name('admin.mlm.metric-grants.store')->middleware('backoffice');
        Route::delete('/admin/mlm-punti-omaggio/{mlmMetricGrant}', [MlmMetricGrantController::class, 'destroy'])->name('admin.mlm.metric-grants.destroy')->middleware('backoffice');

        Route::post('/admin/mlm/richieste/{user}/approva', [AdminMlmAgentRequestController::class, 'approve'])->name('admin.mlm.requests.approve')->middleware('backoffice');
        Route::post('/admin/mlm/richieste/{user}/rifiuta', [AdminMlmAgentRequestController::class, 'reject'])->name('admin.mlm.requests.reject')->middleware('backoffice');
        Route::post('/admin/users/{user}/mlm/rendi-agente', [AdminMlmAgentRequestController::class, 'promote'])->name('admin.mlm.requests.promote')->middleware('backoffice');

        Route::get('/admin/mlm-payouts', [MlmPayoutController::class, 'index'])->name('admin.mlm.payouts.index')->middleware('backoffice');
        Route::post('/admin/mlm-payouts/genera', [MlmPayoutController::class, 'generate'])->name('admin.mlm.payouts.generate')->middleware('backoffice');
        Route::post('/admin/mlm-payouts/calcola-commissioni', [MlmPayoutController::class, 'calculateCommissions'])->name('admin.mlm.payouts.calculate-commissions')->middleware('backoffice');
        Route::get('/admin/mlm-payouts/{mlmPayout}', [MlmPayoutController::class, 'show'])->name('admin.mlm.payouts.show')->middleware('backoffice');
        Route::post('/admin/mlm-payouts/{mlmPayout}/approva', [MlmPayoutController::class, 'approve'])->name('admin.mlm.payouts.approve')->middleware('backoffice');
        Route::post('/admin/mlm-payouts/{mlmPayout}/paga', [MlmPayoutController::class, 'markPaid'])->name('admin.mlm.payouts.mark-paid')->middleware('backoffice');
        Route::post('/admin/mlm-payouts/{mlmPayout}/rifiuta', [MlmPayoutController::class, 'reject'])->name('admin.mlm.payouts.reject')->middleware('backoffice');

        // MLM (KNM) — report guadagni per l'admin (2026-07-29): riepilogo di
        // tutti gli agenti + dettaglio per singolo agente, distinto dal
        // FLUSSO di approvazione delle liquidazioni sopra (mlm-payouts).
        Route::get('/admin/mlm-report', [MlmEarningsReportController::class, 'index'])->name('admin.mlm.earnings.index')->middleware('backoffice');
        Route::get('/admin/mlm-report/esporta', [MlmEarningsReportController::class, 'exportCsv'])->name('admin.mlm.earnings.export')->middleware('backoffice');
        Route::get('/admin/mlm-report/{user}', [MlmEarningsReportController::class, 'show'])->name('admin.mlm.earnings.show')->middleware('backoffice');
        Route::get('/admin/mlm-report/{user}/esporta', [MlmEarningsReportController::class, 'exportAgentCsv'])->name('admin.mlm.earnings.show-export')->middleware('backoffice');
    });

    Route::post('/admin/menu-visibility',         [\App\Http\Controllers\Admin\AdminMenuVisibilityController::class, 'store'])  ->name('admin.menu-visibility.store')->middleware('backoffice');
    Route::delete('/admin/menu-visibility',       [\App\Http\Controllers\Admin\AdminMenuVisibilityController::class, 'destroy'])->name('admin.menu-visibility.destroy')->middleware('backoffice');
    Route::delete('/admin/menu-visibility/{key}', [\App\Http\Controllers\Admin\AdminMenuVisibilityController::class, 'reset'])  ->name('admin.menu-visibility.reset')->middleware('backoffice');


    // ── Grafico storico saldo (AJAX) ─────────────────────────────────────────
    Route::get('/dashboard/saldo-storico', [PortalController::class, 'balanceHistory'])->name('portal.balance-history');

    // ── Preferenze notifiche ─────────────────────────────────────────────────
    Route::get('/notifiche/preferenze', [NotificationPreferencesController::class, 'index'])->name('portal.notification-preferences');

    // Balance threshold alerts
    Route::get('/avvisi-saldo', [BalanceAlertController::class, 'index'])->name('portal.balance-alerts.index');
    Route::post('/avvisi-saldo', [BalanceAlertController::class, 'store'])->name('portal.balance-alerts.store')->middleware('throttle:10,1');
    Route::patch('/avvisi-saldo/{balanceAlert}/toggle', [BalanceAlertController::class, 'toggle'])->name('portal.balance-alerts.toggle');
    Route::delete('/avvisi-saldo/{balanceAlert}', [BalanceAlertController::class, 'destroy'])->name('portal.balance-alerts.destroy');
    Route::patch('/notifiche/preferenze', [NotificationPreferencesController::class, 'update'])->name('portal.notification-preferences.update');

    // ── Cambio email ─────────────────────────────────────────────────────────
    // Spostato fuori da questo gruppo l'08/09/2026: sta ora accanto alle rotte
    // del contratto, senza i cancelli. Vedi il commento la' sopra.


    // -- Card NFC del cliente -----------------------------------------------
    Route::get('/nfc-cards', [NfcCardController::class, 'index'])->name('portal.nfc-cards.index');
    Route::get('/nfc-cards/{uuid}', [NfcCardController::class, 'show'])->name('portal.nfc-cards.show');
    Route::get('/nfc-cards/{uuid}/attiva', [NfcCardController::class, 'activateForm'])->name('portal.nfc-cards.activate');
    Route::post('/nfc-cards/{uuid}/attiva', [NfcCardController::class, 'activate'])->name('portal.nfc-cards.activate.post');
    Route::post('/nfc-cards/{uuid}/limiti', [NfcCardController::class, 'updateLimits'])->name('portal.nfc-cards.limits');
    Route::post('/nfc-cards/{uuid}/blocca', [NfcCardController::class, 'block'])->name('portal.nfc-cards.block');
    Route::post('/nfc-cards/{uuid}/sblocca', [NfcCardController::class, 'unblock'])->name('portal.nfc-cards.unblock');

});
