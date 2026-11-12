<?php

namespace App\Http\Controllers;

use App\Services\PostVerificationReturn;
use App\Services\RegistrationPrefillService;

use App\Mail\RegistrationConfirmation;
use App\Models\Account;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function showRegister(Request $request): View
    {
        // Arrivo da un'applicazione del circuito (es. Lamèss, pagamento di una
        // richiesta): nome, email, telefono e codice fiscale gia' noti al portale
        // compaiono nel modulo. Quello che l'utente ha digitato e il form gia'
        // inviato (old()) vincono sempre sui dati precompilati.
        $prefill = app(RegistrationPrefillService::class)
            ->peek($request->session()->get('registration_prefill_code'));

        return view('auth.register', ['prefill' => $prefill]);
    }

    public function register(Request $request): RedirectResponse
    {
        $holderType = $request->input('account_holder_type', 'private');

        $validated = $request->validate([
            'account_holder_type' => ['required', 'string', Rule::in(['private', 'company'])],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'fiscal_code' => array_filter([
                'nullable', 'string', 'max:50',
                // companies.fiscal_code e' UNIQUE a livello DB: senza questa
                // regola il duplicato arrivava all'INSERT e finiva in un 500.
                $holderType === 'company' ? 'unique:companies,fiscal_code' : null,
            ]),
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'company_name' => [Rule::requiredIf($holderType === 'company'), 'nullable', 'string', 'max:160'],
            'vat_number' => ['nullable', 'string', 'max:50', 'unique:companies,vat_number'],
            'company_email' => ['nullable', 'email', 'max:120'],
            'ref' => ['nullable', 'string', 'max:12'],
            'become_agent' => ['nullable', 'boolean'],
        ], [
            'email.unique' => 'Questa email è già registrata. Accedi oppure recupera la password.',
            'fiscal_code.unique' => 'Questo codice fiscale è già registrato. Se hai già un conto, accedi oppure recupera la password.',
            'vat_number.unique' => 'Questa partita IVA è già registrata. Se la tua azienda ha già un conto, accedi oppure recupera la password.',
        ]);

        // MLM disattivato su questa installazione (config('kmoney.mlm_enabled'),
        // vedi config/kmoney.php): "diventa agente" non è selezionabile a
        // prescindere da cosa arriva nella request (difesa in profondità, il
        // checkbox è già nascosto lato view quando il flag è spento).
        $mlmEnabled = (bool) config('kmoney.mlm_enabled');
        $becomeAgent = $mlmEnabled && $request->boolean('become_agent');

        // Risolvi chi ha invitato questo utente (se presente) — sistema di
        // referral generico, indipendente da MLM (vedi ReferralController):
        // resta attivo anche a MLM disattivato.
        $referrer = null;
        if (! empty($validated['ref'])) {
            $referrer = \App\Models\User::where('referral_code', strtoupper(trim($validated['ref'])))->first();
        }

        // Rete di sicurezza: se due richieste identiche arrivano insieme, o un
        // vincolo UNIQUE non e' coperto dalla validazione, l'utente vede un errore
        // sul form invece di un 500.
        try {
            [$user, $account, $company] = DB::transaction(function () use ($validated, $holderType, $referrer, $becomeAgent, $mlmEnabled) {
            $company = null;
            $legacyRoleLabel = $holderType === 'company' ? 'registered-company' : 'registered-private';

            // MLM: risolve il primo agente antenato nella catena di chi ha invitato
            // (se il referrer e' un cliente, si risale al SUO agente gia' risolto).
            // Nota: il nuovo utente si registra SEMPRE come 'cliente'. La spunta
            // "Voglio diventare agente KNM" non attiva piu' nulla immediatamente:
            // crea solo una richiesta pending che l'admin dovra' approvare, dopo
            // di che l'utente firmera' il contratto di nomina per diventare agente
            // a tutti gli effetti (vedi MlmAgentRequestController / MlmAgentContractController).
            // Saltato interamente se MLM è disattivato su questa installazione.
            $nearestAgentAncestor = $mlmEnabled
                ? app(\App\Services\MlmTreeService::class)->resolveAgentForNewClient($referrer)
                : null;

            if ($holderType === 'company') {
                $company = Company::create([
                    'name' => $validated['company_name'],
                    'slug' => Str::slug($validated['company_name']) . '-' . Str::lower(Str::random(5)),
                    'email' => $validated['company_email'] ?? $validated['email'],
                    'vat_number' => $validated['vat_number'] ?? null,
                    'fiscal_code' => $validated['fiscal_code'] ?? null,
                    'status' => 'active',
                    'kyc_status' => 'pending',
                    'currency_code' => 'KY',
                    'settings' => [
                        'registered_via' => 'public_portal',
                    ],
                ]);
            }

            $user = User::create([
                'company_id' => $company?->id,
                'account_holder_type' => $holderType,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'fiscal_code' => $validated['fiscal_code'] ?? null,
                'password' => $validated['password'],
                'role' => $legacyRoleLabel,
                'is_active' => true,
                'is_super_admin' => false,
                'referred_by_user_id' => $referrer?->id,
                'mlm_role' => 'cliente',
                'mlm_client_agent_id' => $nearestAgentAncestor?->id,
                'mlm_agent_request_status' => $becomeAgent ? 'pending' : null,
                'mlm_agent_requested_at' => $becomeAgent ? now() : null,
            ]);

            if ($mlmEnabled) {
                app(\App\Services\MlmPointsService::class)->awardRegistrationPoints($user);

                // MLM: se questa email era stata invitata da uno o piu' agenti,
                // marca gli inviti come "registrato".
                \App\Models\MlmInvitation::markRegistered($user);
            }

            $account = Account::create([
                'company_id' => $company?->id,
                'owner_user_id' => $user->id,
                'owner_type' => $holderType,
                'type' => 'primary',
                'account_name' => $holderType === 'company' ? 'Conto principale ' . $company->name : 'Conto personale ' . $user->name,
                'currency_code' => 'KY',
                'status' => 'active',
                'allow_negative_balance' => false,
                'available_balance' => 0,
                'pending_balance' => 0,
            ]);

            // Il titolare che registra l'azienda diventa subito company-manager
            // (accesso pieno: shop/marketplace, gestione conti/utenti, annunci).
            // I sottoconti/collaboratori creati in seguito restano company-member.
            $defaultRoleSlug = $holderType === 'company' ? 'company-manager' : 'private-member';
            $defaultRole = Role::query()->where('slug', $defaultRoleSlug)->firstOrFail();
            $user->roles()->sync([$defaultRole->id]);

            return [$user, $account, $company];
        });
        } catch (UniqueConstraintViolationException $e) {
            $campo = str_contains($e->getMessage(), 'fiscal_code') ? 'fiscal_code'
                : (str_contains($e->getMessage(), 'vat_number') ? 'vat_number' : 'email');
            $messaggi = [
                'fiscal_code' => 'Questo codice fiscale è già registrato. Se hai già un conto, accedi oppure recupera la password.',
                'vat_number' => 'Questa partita IVA è già registrata. Se la tua azienda ha già un conto, accedi oppure recupera la password.',
                'email' => 'Questi dati risultano già registrati. Se hai già un conto, accedi oppure recupera la password.',
            ];

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors([$campo => $messaggi[$campo]]);
        }

        // Quota di iscrizione (31/08/2026): marca il debito sul nuovo privato,
        // se l'admin ha acceso l'interruttore. Fuori dalla transazione e non
        // bloccante di proposito — la quota si puo' segnare a mano, una
        // registrazione persa no. Vedi RegistrationFeeService.
        app(\App\Services\RegistrationFeeService::class)->markDueOnRegistration($user);

        // Quota di apertura conto (03/09/2026): la gemella per le AZIENDE.
        // Le due chiamate non si escludono a vicenda qui — ciascun servizio
        // guarda da se' se il profilo lo riguarda (privato / azienda), ed e'
        // li' che quella regola va letta e cambiata, non in questa riga.
        // Anche questa non e' bloccante, e per lo stesso motivo.
        app(\App\Services\CompanyAccountFeeService::class)->markDueOnRegistration($user);

        // Invia email di benvenuto in background (queued)
        Mail::to($user->email)->queue(
            new RegistrationConfirmation($user, $account, $company)
        );

        // Richiesta "voglio diventare agente KNM" spuntata in fase di registrazione:
        // avvisa gli admin che c'e' una nuova richiesta da revisionare.
        if ($becomeAgent) {
            \App\Notifications\Concerns\NotifiesAdmins::notifyAdminsOfMlmAgentRequest($user);
        }

        // Bonus segnalazione "amico" (punto 3, 27/07): NON si eroga piu' qui.
        // Fino al 28/08/2026 usciva in questo punto, cioe' al solo invio del
        // form: bastava registrarsi con un indirizzo inesistente per far
        // uscire 10 KY dal conto dell'agente di riferimento, all'infinito.
        // Ora aspetta l'email verificata, come gli altri due livelli
        // aspettano un evento verificabile — vedi
        // App\Listeners\AwardFriendReferralBonus, agganciato all'evento
        // Verified in AppServiceProvider. ("attivita" scatta
        // all'approvazione KYC in KycController::approve(), "agente" alla
        // firma del contratto in MlmAgentContractController::sign().)

        // Registrazione fatta per pagare una richiesta (portale esterno): dopo
        // la conferma dell'email l'utente deve tornare li', non sulla bacheca.
        // Va letta PRIMA di regenerate(), che tiene la sessione ma e' bene non
        // dipendere da cosa contiene dopo.
        $ritorno = app(PostVerificationReturn::class);
        $ritorno->remember((int) $user->id, $request->session()->get('url.intended'));
        app(RegistrationPrefillService::class)->forget($request->session()->get('registration_prefill_code'));
        $request->session()->forget('registration_prefill_code');

        Auth::login($user);
        $request->session()->regenerate();

        // Invia email di verifica (separata dalla welcome email)
        $user->sendEmailVerificationNotification();

        if ($request->session()->has('url.intended') && $ritorno->sanitize($request->session()->get('url.intended')) !== null) {
            return redirect()->route('verification.notice')
                ->with('portal_success', "Conto KMoney aperto. Conferma l'email dal link che ti abbiamo inviato: poi tornerai al pagamento.");
        }

        return redirect()->route('portal.dashboard')->with('portal_success', "Conto KMoney aperto correttamente. Controlla la tua email per verificare l'indirizzo.");
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        try {
            $authenticated = Auth::attempt(array_merge($credentials, ['is_active' => true]), true);
        } catch (\RuntimeException $e) {
            // Account importati dal vecchio kosmomoney: l'hash salvato in `password` non e'
            // in formato Bcrypt (es. crypt() MD5/SHA-512 del vecchio sistema, riconosciuto da
            // Hash::isHashed() come "gia' hashato" e quindi mai ri-hashato in fase di import).
            // BcryptHasher::check() rifiuta di verificarlo e lancia RuntimeException invece
            // di restituire false, quindi senza questo catch l'utente vedeva un 500 invece
            // di tornare al login. Trattiamo come credenziali non valide e indirizziamo al
            // reset password, l'unico modo sicuro per sbloccare questi account.
            if (! str_contains($e->getMessage(), 'Bcrypt')) {
                throw $e;
            }

            \Illuminate\Support\Facades\Log::warning('Login: hash password legacy non-Bcrypt, richiesto reset', [
                'email' => $credentials['email'],
            ]);

            return back()->withInput()->withErrors([
                'email' => 'Non riusciamo a verificare questo account (proviene dalla migrazione dal vecchio sistema). Usa "Password dimenticata?" per impostarne una nuova.',
            ]);
        }

        if (! $authenticated) {
            return back()->withInput()->withErrors([
                'email' => 'Credenziali non valide o utente disattivato.',
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user()->loadMissing('roles.permissions', 'company.accounts.creditLimits', 'managedAccount');

        if ($user->canAccessBackoffice()) {
            // Operatore ristretto (es. "Gestore Aziende e Prodotti", 2026-08-12): niente bacheca
            // generale (mostra dati su tutte le sezioni), atterra direttamente sulla sua sezione.
            if (! $user->is_super_admin && ! $user->hasPermission('backoffice.full')) {
                return redirect()->route('admin.companies.index');
            }

            return redirect()->route('admin.dashboard');
        }

        return redirect()->intended(route('portal.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
