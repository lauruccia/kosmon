<?php

namespace App\Http\Controllers;

use App\Mail\MlmInvitationMail;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CompanyReport;
use App\Models\KyCardPurchase;
use App\Models\MlmAgentClosure;
use App\Models\MlmInvitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\MlmAgentCreatedByReferrerNotification;
use App\Services\MlmPayoutService;
use App\Services\MlmRankEngine;
use App\Services\MlmTreeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Pagine MLM del portale agente: Struttura (albero), Clienti, Invitati,
 * Prelievi. Tutte riservate agli utenti con mlm_role = 'agente'.
 */
class MlmPortalController extends Controller
{
    private function agentOrAbort(Request $request): User
    {
        $user = $request->user();
        abort_unless($user && $user->isMlmAgent(), 403, 'Sezione riservata agli agenti KNM.');

        return $user;
    }

    /** GET /portale/mlm/struttura — albero della propria struttura. */
    public function struttura(Request $request, MlmTreeService $tree, MlmRankEngine $rankEngine): View
    {
        $agent = $this->agentOrAbort($request);

        // Avviso punti in scadenza (2026-07-13): somma dei punti che scadranno
        // nei prossimi 30 giorni e verifica se, una volta scaduti, i punti
        // residui scenderebbero sotto il requisito della qualifica attuale
        // (=> retrocessione in arrivo se non si generano nuovi punti).
        $activePoints = $agent->mlmActivePoints();
        $expiringPoints = mlm_points_normalize((float) $agent->mlmPointLedgerEntries()
            ->whereDate('valid_from', '<=', now()->toDateString())
            ->whereDate('valid_until', '>=', now()->toDateString())
            ->whereDate('valid_until', '<=', now()->addDays(30)->toDateString())
            ->sum('points'));

        $pointsRequirement = ['start' => 0, 'basic' => 12, 'key' => 24][$agent->mlm_rank] ?? 48;
        $rankAtRisk = $agent->mlm_rank !== 'start'
            && $expiringPoints > 0
            && ($activePoints - $expiringPoints) < $pointsRequirement;

        // Punti/agenti "omaggio" assegnati da un admin (2026-07-14): mostrati
        // distintamente dai punti maturati da clienti reali, su richiesta di
        // Laura ("visibile anche all'agente").
        $grantedPoints = $agent->mlmGrantedPoints();
        $grantedLevel1Basic = $agent->mlmGrantedLevel1Basic();

        // Checklist "cosa mi manca per la prossima qualifica" (2026-07-21,
        // richiesta di Laura): stessa fonte dell'admin (MlmRankEngine::
        // nextRankRequirements), null quando l'agente e' gia' Manager.
        $nextRank = $rankEngine->nextRankRequirements($agent);

        // Requisiti del grado ATTUALE non piu' soddisfatti (2026-07-22):
        // l'agente vede cosa gli manca per MANTENERE la qualifica prima che
        // il ricalcolo lo retroceda.
        $retention = $rankEngine->currentRankRetention($agent);

        // Riepilogo "Colonne / rami" anche lato agente (2026-07-22, richiesta
        // di Laura): stessa fonte dell'admin (MlmTreeService::branchSummaries)
        // con l'avanzamento verso le colonne da 300 punti calcolato in vista.
        $branches = $tree->branchSummaries($agent);

        // Link "diventa cliente di te stesso" (2026-07-27, richiesta di
        // Laura, punto 1): l'agente non puo' essere contemporaneamente
        // cliente del proprio account, ma puo' registrare un secondo
        // account (email diversa, stesso telefono ammesso) come proprio
        // cliente. Il meccanismo esiste gia' in AuthController::register()
        // + MlmTreeService::resolveAgentForNewClient() (se il referrer e'
        // un agente, il nuovo utente diventa client di QUELL'agente): qui
        // generiamo solo il link referral dell'agente, esattamente come
        // ReferralController::index(), cosi' l'agente puo' condividerlo con
        // se stesso per creare il proprio conto cliente.
        $selfClientRegisterUrl = $agent->referralUrl();

        return view('portal.mlm.struttura', [
            'pageTitle'          => 'La mia struttura',
            'tree'               => $tree->subtree($agent),
            'branches'           => $branches,
            'agent'              => $agent,
            'agentCode'          => $agent->agentCode(),
            'selfClientRegisterUrl' => $selfClientRegisterUrl,
            'activePoints'       => $activePoints,
            'expiringPoints'     => $expiringPoints,
            'rankAtRisk'         => $rankAtRisk,
            'grantedPoints'      => $grantedPoints,
            'grantedLevel1Basic' => $grantedLevel1Basic,
            'nextRank'           => $nextRank,
            'retention'          => $retention,
            'activeNav'          => 'mlm-struttura',
        ]);
    }

    /**
     * GET /portale/mlm/registra-agente — form dedicato con cui l'agente
     * referente registra un nuovo agente sotto di sé (2026-07-28, "gli
     * agenti sotto li registra l'agente referente"). Sostituisce, per chi
     * arriva tramite un agente, il vecchio percorso "spunta la casella in
     * registrazione": quella casella è stata rimossa dalla registrazione
     * pubblica generale (vedi auth/register.blade.php) proprio perché
     * l'unico modo per diventare agente oggi è essere registrati da un
     * agente esistente (questo form) oppure — per chi è già cliente —
     * dal percorso classico richiesta/approvazione admin, invariato.
     */
    public function registraAgente(Request $request): View
    {
        $agent = $this->agentOrAbort($request);

        return view('portal.mlm.registra-agente', [
            'pageTitle'      => 'Registra un nuovo agente',
            'activeNav'      => 'mlm-registra-agente',
            'agent'          => $agent,
            'sponsorOptions' => $this->sponsorOptionsFor($agent),
        ]);
    }

    /**
     * Agenti sotto cui l'agente $agent puo' registrare un nuovo agente:
     * se stesso (default, primo livello sotto di lui) oppure qualunque
     * agente della propria struttura, a qualsiasi profondita' (2026-07-29,
     * richiesta di Laura: "chi lo registra potrebbe decidere di metterlo
     * sotto un agente che lui stesso ha sotto"). Si appoggia alla stessa
     * closure table dell'albero MLM: ogni riga con ancestor_id = $agent->id
     * e' un discendente (o l'agente stesso, depth 0).
     */
    private function sponsorOptionsFor(User $agent): Collection
    {
        $ids = MlmAgentClosure::where('ancestor_id', $agent->id)->pluck('descendant_id');

        return User::whereIn('id', $ids)
            ->where('mlm_role', 'agente')
            ->orderByRaw('id = ? desc', [$agent->id])
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    /** POST /portale/mlm/registra-agente */
    public function registraAgenteStore(Request $request): RedirectResponse
    {
        $agent = $this->agentOrAbort($request);

        // 2026-07-31 (richiesta di Laura): "quando un agente registra un
        // agente sotto di lui, vorrei che inserisse per l'agente che deve
        // registrare tutti i dati utili al contratto" — prima si raccoglievano
        // solo nome/email/telefono. Il contratto di nomina (vedi
        // SystemSetting::defaultAgentContractText()) è ora un vero "modulo di
        // adesione" ex D. Lgs. 114/98 e richiede maggiore età + residenza in
        // Italia (art. 6 del testo): questi dati devono quindi essere
        // obbligatori qui, non compilabili in un secondo momento dal nuovo
        // agente stesso (che li vedrà, già scritti, nel contratto da firmare).
        $minBirthDate = now()->subYears(18)->toDateString();

        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:120'],
            'email'     => ['required', 'email', 'unique:users,email'],
            'phone'     => ['nullable', 'string', 'max:30'],
            'sponsor_id' => ['nullable', 'integer'],
            'fiscal_code' => ['required', 'string', 'max:16', 'regex:/^[A-Za-z0-9]{16}$/', Rule::unique('users', 'fiscal_code')->where(fn ($q) => $q->where('mlm_role', 'agente')->orWhere('mlm_agent_request_status', 'approved'))],
            'birth_date'  => ['required', 'date', 'before_or_equal:' . $minBirthDate],
            'birth_place' => ['required', 'string', 'max:100'],
            'residence_address'  => ['required', 'string', 'max:190'],
            'residence_zip'      => ['required', 'string', 'max:10'],
            'residence_city'     => ['required', 'string', 'max:100'],
            'residence_province' => ['required', 'string', 'size:2'],
        ], [
            'fiscal_code.regex'         => 'Il codice fiscale deve essere di 16 caratteri alfanumerici.',
            'fiscal_code.unique'        => 'Questo codice fiscale risulta già registrato come incaricato di vendita.',
            'birth_date.before_or_equal' => 'Il nuovo incaricato deve avere almeno 18 anni (requisito di legge, art. 6 delle Condizioni Generali).',
        ], [
            'name' => 'nome e cognome', 'email' => 'email', 'phone' => 'telefono', 'sponsor_id' => 'sponsor',
            'fiscal_code' => 'codice fiscale', 'birth_date' => 'data di nascita', 'birth_place' => 'luogo di nascita',
            'residence_address' => 'indirizzo di residenza', 'residence_zip' => 'CAP', 'residence_city' => 'comune di residenza',
            'residence_province' => 'provincia di residenza',
        ]);

        $validated['fiscal_code'] = mb_strtoupper(trim($validated['fiscal_code']));
        $validated['residence_province'] = mb_strtoupper(trim($validated['residence_province']));

        // Lo sponsor sotto cui viene registrato il nuovo agente: di default
        // l'agente referente stesso, ma puo' essere qualunque agente della
        // sua struttura (mai un agente esterno — verificato contro la
        // closure table, non ci si puo' semplicemente fidare dell'input).
        $sponsor = $agent;
        if (! empty($validated['sponsor_id']) && (int) $validated['sponsor_id'] !== $agent->id) {
            $allowedIds = $this->sponsorOptionsFor($agent)->pluck('id');
            if (! $allowedIds->contains((int) $validated['sponsor_id'])) {
                return back()->withErrors(['sponsor_id' => 'Sponsor non valido: deve essere un agente della tua struttura.'])->withInput();
            }
            $sponsor = User::findOrFail((int) $validated['sponsor_id']);
        }

        $email = mb_strtolower(trim($validated['email']));
        $temporaryPassword = Str::password(14);

        $newAgent = DB::transaction(function () use ($validated, $email, $agent, $sponsor, $temporaryPassword) {
            $defaultRole = Role::query()->where('slug', 'private-member')->firstOrFail();

            // Creato come 'cliente' con richiesta MLM già "approvata": stesso
            // stato in cui si trova chi ha fatto la richiesta classica ed è
            // stato approvato dall'admin (vedi Admin\MlmAgentRequestController
            // ::approve()/promote()) — nessuna coda di revisione admin per
            // questo percorso, perché è l'agente referente stesso a
            // "vouch-are" per il nuovo agente. mlm_role diventa 'agente' solo
            // alla firma del contratto (MlmAgentContractController::sign()),
            // invariato per TUTTI i percorsi.
            // referred_by_user_id determina lo SPONSOR nell'albero MLM (letto
            // da MlmAgentContractController::sign() via resolveAgentForNewClient()
            // al momento della firma) — puo' differire dall'agente che ha
            // materialmente compilato questo form (vedi $agent vs $sponsor).
            $user = User::create([
                'account_holder_type'        => 'private',
                'name'                       => $validated['name'],
                'email'                      => $email,
                'email_verified_at'          => now(),
                'phone'                      => $validated['phone'] ?? null,
                'fiscal_code'                => $validated['fiscal_code'],
                'birth_date'                 => $validated['birth_date'],
                'birth_place'                => $validated['birth_place'],
                'residence_address'          => $validated['residence_address'],
                'residence_zip'              => $validated['residence_zip'],
                'residence_city'             => $validated['residence_city'],
                'residence_province'         => $validated['residence_province'],
                'password'                   => $temporaryPassword,
                'role'                       => 'registered-private',
                'is_active'                  => true,
                'is_super_admin'             => false,
                'referred_by_user_id'        => $sponsor->id,
                'mlm_role'                   => 'cliente',
                'mlm_client_agent_id'        => null,
                'mlm_agent_request_status'   => 'approved',
                'mlm_agent_requested_at'     => now(),
                'mlm_agent_reviewed_at'      => now(),
                'mlm_agent_reviewed_by'      => $agent->id,
            ]);

            Account::create([
                'owner_user_id'          => $user->id,
                'owner_type'             => 'private',
                'type'                   => 'primary',
                'account_name'           => 'Conto personale ' . $user->name,
                'currency_code'          => 'KY',
                'status'                 => 'active',
                'allow_negative_balance' => false,
                'available_balance'      => 0,
                'pending_balance'        => 0,
            ]);

            $defaultRoleModel = $defaultRole;
            $user->roles()->sync([$defaultRoleModel->id]);

            return $user;
        });

        // Quota codice agente (31/08/2026): questo percorso crea l'utente
        // gia' con la richiesta 'approved', quindi salta l'approvazione admin
        // ed e' la terza porta da cui si arriva alla firma del contratto.
        $quotaAgente = app(\App\Services\AgentCodeFeeService::class);
        $quotaAgente->markDueOnApproval($newAgent);

        // Quota di iscrizione dei privati (01/09/2026, decisione di Laura).
        // Questo utente e' un privato a tutti gli effetti, ma entra per
        // diventare agente: paga i 480 del codice, non anche i 30. La quota
        // dei privati resta SOSPESA e si accende solo se agente non lo
        // diventa — rinuncia sua o rifiuto dell'admin. Se pero' la quota del
        // codice non e' dovuta (interruttore spento, o gia' agente), allora
        // non c'e' nessuna quota che lo copre e i 30 li deve subito come
        // chiunque altro: altrimenti questa sarebbe la porta per entrare nel
        // circuito senza pagare niente.
        $quotaPrivati = app(\App\Services\RegistrationFeeService::class);

        if ($quotaAgente->isDueFor($newAgent->refresh())) {
            $quotaPrivati->suspendForAgentPath($newAgent);
        } else {
            $quotaPrivati->markDueOnRegistration($newAgent);
        }

        AuditLog::create([
            'actor_user_id'  => $agent->id,
            'event'          => 'mlm.agent_created_by_referrer',
            'auditable_type' => User::class,
            'auditable_id'   => $newAgent->id,
            'context'        => ['referrer_agent_id' => $agent->id],
        ]);

        // 2026-07-31 (richiesta di Laura): il nuovo agente deve ricevere via
        // email il contratto di nomina GIA' COMPILATO con i suoi dati (in
        // allegato, PDF), non solo un link a cui accedere per compilarlo lui
        // stesso. Il contratto non è ancora firmato a questo punto (la firma
        // OTP avviene al primo accesso su /mlm/contratto-agente, invariato) —
        // questo PDF è solo un'anteprima "as compiled", generata con lo stesso
        // renderer usato dalla pagina di firma (SystemSetting::
        // renderAgentContractText()), cosi' i due testi non possono
        // disallinearsi.
        $contractPdf = $this->buildAgentContractPreviewPdf($newAgent);

        $newAgent->notify(new MlmAgentCreatedByReferrerNotification($temporaryPassword, $agent, $contractPdf));

        return redirect()->route('portal.mlm.struttura')->with(
            'success',
            "Nuovo agente registrato: {$newAgent->name}. Ha ricevuto un'email con le credenziali di primo accesso e il contratto di nomina già compilato; diventerà agente attivo dopo averlo firmato con OTP."
        );
    }

    /**
     * Genera il PDF del contratto di nomina ad agente già compilato con i
     * dati di $newAgent (non firmato: è solo un'anteprima allegata all'email
     * di benvenuto, vedi registraAgenteStore()). Stessa impaginazione usata
     * da Admin\ContractController::contractSignatureExportSingle() per i
     * contratti già firmati, cosi' l'aspetto resta coerente in tutto il
     * sistema.
     */
    private function buildAgentContractPreviewPdf(User $newAgent): string
    {
        $settings = \App\Models\SystemSetting::agentContractSettings();
        $contractHtml = $settings->renderAgentContractText($newAgent);

        $html = '<html><head><meta charset="UTF-8">
<style>
body{font-family:Georgia,serif;font-size:13px;line-height:1.7;color:#111;margin:40px 50px;}
h1{font-size:1.2rem;color:#0f766e;margin-bottom:4px;}
.meta{font-size:11px;color:#666;margin-bottom:32px;border-bottom:1px solid #ddd;padding-bottom:16px;}
h2{font-size:.95rem;font-weight:700;margin:20px 0 8px;color:#0f766e;}
p{margin:0 0 12px;}
hr{border:none;border-top:1px solid #ddd;margin:20px 0;}
table{border-collapse:collapse;margin-bottom:16px;}
table td{padding:3px 10px 3px 0;vertical-align:top;}
ol,ul{padding-left:20px;}
li{margin-bottom:6px;}
.footer{margin-top:40px;border-top:2px solid #0f766e;padding-top:16px;font-size:11px;color:#555;}
</style></head><body>
<h1>Contratto di nomina ad Agente Kosmos — bozza da firmare</h1>
<div class="meta">
<strong>Candidato Incaricato:</strong> ' . e($newAgent->name) . ' (' . e($newAgent->email) . ') &nbsp;|&nbsp;
<strong>Generato il:</strong> ' . now()->format('d/m/Y H:i') . '
</div>
' . sanitize_html($contractHtml) . '
<div class="footer">
Documento generato da KMoney — questa è una bozza non firmata. La firma digitale con codice OTP avviene al primo accesso, dalla sezione "Contratto agente" del portale.
</div>
</body></html>';

        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4')->output();
    }

    /** GET /portale/mlm/clienti — clienti collegati con acquisti KYCard. */
    public function clienti(Request $request): View
    {
        $agent = $this->agentOrAbort($request);

        $clients = $agent->mlmClients()
            ->select('id', 'name', 'email', 'created_at')
            ->orderByDesc('created_at')
            ->paginate(25);

        $stats = KyCardPurchase::whereIn('user_id', $clients->pluck('id'))
            ->where('status', 'completed')
            ->selectRaw('user_id, count(*) as purchases, sum(price_eur_cents) as total_eur_cents, max(id) as last_purchase_id')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $lastAmounts = KyCardPurchase::whereIn('id', $stats->pluck('last_purchase_id'))
            ->pluck('price_eur_cents', 'id');

        return view('portal.mlm.clienti', [
            'pageTitle'   => 'I miei clienti',
            'clients'     => $clients,
            'stats'       => $stats,
            'lastAmounts' => $lastAmounts,
            'activeNav'   => 'mlm-clienti',
        ]);
    }

    /** GET /portale/mlm/invitati — inviti email + registrati con il link. */
    public function invitati(Request $request): View
    {
        $agent = $this->agentOrAbort($request);

        $invitations = MlmInvitation::where('agent_user_id', $agent->id)
            ->with('registeredUser:id,name,email,mlm_role')
            ->latest()
            ->paginate(25, ['*'], 'inviti_page');

        $referrals = $agent->referrals()
            ->select('id', 'name', 'email', 'mlm_role', 'created_at')
            ->latest()
            ->paginate(25, ['*'], 'registrati_page');

        return view('portal.mlm.invitati', [
            'pageTitle'   => 'I miei inviti',
            'invitations' => $invitations,
            'referrals'   => $referrals,
            'referralUrl' => $agent->referralUrl(),
            'activeNav'   => 'mlm-invitati',
        ]);
    }

    /** POST /portale/mlm/invitati — invia un nuovo invito email. */
    public function invitatiStore(Request $request): RedirectResponse
    {
        $agent = $this->agentOrAbort($request);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'name'  => ['nullable', 'string', 'max:120'],
        ], [], ['email' => 'email', 'name' => 'nome']);

        $email = mb_strtolower(trim($validated['email']));

        if (User::where('email', $email)->exists()) {
            return back()->withErrors(['email' => 'Questa email risulta gia\' registrata su KMoney.'])->withInput();
        }

        if (MlmInvitation::where('agent_user_id', $agent->id)->where('email', $email)->exists()) {
            return back()->withErrors(['email' => 'Hai gia\' invitato questa email: puoi reinviare l\'invito dalla tabella qui sotto.'])->withInput();
        }

        $invitation = MlmInvitation::create([
            'agent_user_id' => $agent->id,
            'email'         => $email,
            'name'          => $validated['name'] ?? null,
            'status'        => 'pending',
            'sent_at'       => now(),
        ]);

        Mail::send(new MlmInvitationMail($invitation));

        return back()->with('status', 'Invito inviato a ' . $email . '.');
    }

    /** POST /portale/mlm/invitati/{invitation}/reinvia */
    public function invitatiResend(Request $request, MlmInvitation $invitation): RedirectResponse
    {
        $agent = $this->agentOrAbort($request);

        abort_unless($invitation->agent_user_id === $agent->id, 403);

        if (! $invitation->isPending()) {
            return back()->withErrors(['email' => 'Questo invito risulta gia\' registrato.']);
        }

        if ($invitation->sent_at && $invitation->sent_at->gt(now()->subMinutes(15))) {
            return back()->withErrors(['email' => 'Hai reinviato questo invito da poco: attendi qualche minuto.']);
        }

        $invitation->forceFill(['sent_at' => now()])->save();

        Mail::send(new MlmInvitationMail($invitation));

        return back()->with('status', 'Invito reinviato a ' . $invitation->email . '.');
    }

    /** DELETE /portale/mlm/invitati/{invitation} */
    public function invitatiDestroy(Request $request, MlmInvitation $invitation): RedirectResponse
    {
        $agent = $this->agentOrAbort($request);

        abort_unless($invitation->agent_user_id === $agent->id, 403);

        if (! $invitation->isPending()) {
            return back()->withErrors(['email' => 'Non puoi eliminare un invito gia\' registrato.']);
        }

        $invitation->delete();

        return back()->with('status', 'Invito eliminato.');
    }

    /** GET /portale/mlm/prelievi — storico prelievi + maturato disponibile. */
    public function prelievi(Request $request, MlmPayoutService $payouts): View
    {
        $agent = $this->agentOrAbort($request);

        return view('portal.mlm.prelievi', [
            'pageTitle'      => 'Storico prelievi',
            'payouts'        => $agent->mlmPayouts()->latest()->paginate(20),
            'availableCents' => $payouts->pendingWithdrawableCents($agent),
            'hasOpenPayout'  => $payouts->hasOpenPayout($agent),
            'paymentDetail'  => $agent->mlmPaymentDetail,
            // Soglia minima decisa dall'admin (2026-07-29): 0 = nessuna soglia.
            'thresholdCents' => $payouts->payoutThresholdCents(),
            'activeNav'      => 'mlm-prelievi',
        ]);
    }

    /** POST /portale/mlm/prelievi — richiede il prelievo di tutto il maturato. */
    public function prelieviStore(Request $request, MlmPayoutService $payouts): RedirectResponse
    {
        $agent = $this->agentOrAbort($request);

        if (! $agent->mlmPaymentDetail) {
            return redirect()->route('portal.mlm.payment-details.edit')
                ->withErrors(['iban' => 'Prima di richiedere un prelievo devi salvare i tuoi dati bancari (IBAN).']);
        }

        try {
            $payout = $payouts->requestWithdrawal($agent);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['prelievo' => $e->getMessage()]);
        }

        return back()->with('status', sprintf(
            'Richiesta di prelievo di € %s inviata: riceverai il bonifico dopo l\'approvazione dell\'amministrazione.',
            number_format($payout->total_eur_cents / 100, 2, ',', '.')
        ));
    }

    /**
     * GET /portale/mlm/guadagni — report guadagni dell'agente (2026-07-29,
     * richiesta di Laura: "ogni agente deve poter vedere i propri report").
     * A differenza di "Prelievi" (storico delle liquidazioni per periodo),
     * qui si vede il dettaglio riga per riga di ogni commissione/bonus
     * maturato, con i totali maturato/pagato/da pagare.
     */
    public function guadagni(Request $request, \App\Services\MlmWalletService $wallet): View
    {
        $agent = $this->agentOrAbort($request);

        $commissionsTotal = (int) $agent->mlmCommissions()->sum('amount_eur_cents');
        $commissionsPaid = (int) $agent->mlmCommissions()->where('status', 'paid')->sum('amount_eur_cents');
        $bonusTotal = (int) $agent->mlmBonusPayouts()->sum('amount_eur_cents');
        $bonusPaid = (int) $agent->mlmBonusPayouts()->where('status', 'paid')->sum('amount_eur_cents');

        $totals = [
            'commissions_total_eur_cents' => $commissionsTotal,
            'bonus_total_eur_cents' => $bonusTotal,
            'total_earned_eur_cents' => $commissionsTotal + $bonusTotal,
            'total_paid_eur_cents' => $commissionsPaid + $bonusPaid,
        ];
        $totals['total_outstanding_eur_cents'] = $totals['total_earned_eur_cents'] - $totals['total_paid_eur_cents'];

        // Cassetto kmoney (2026-07-30): saldo ancora prelevabile/convertibile
        // in € (gia' spendibile come kmoney da subito) + i 4 contatori
        // informativi per categoria richiesti da Laura.
        $walletBalance = $wallet->withdrawableBalance($agent);
        $walletBreakdown = $wallet->categoryBreakdown($agent);

        $commissions = $agent->mlmCommissions()
            ->with(['sourceClient:id,name', 'run:id,period_month'])
            ->latest()
            ->paginate(20, ['*'], 'commissioni_page');

        $bonuses = $agent->mlmBonusPayouts()
            ->with('event.basiqUser:id,name')
            ->latest()
            ->paginate(20, ['*'], 'bonus_page');

        return view('portal.mlm.guadagni', [
            'pageTitle' => 'I miei guadagni',
            'activeNav' => 'mlm-guadagni',
            'totals' => $totals,
            'walletBalance' => $walletBalance,
            'walletBreakdown' => $walletBreakdown,
            'commissions' => $commissions,
            'bonuses' => $bonuses,
        ]);
    }

    /** GET /portale/mlm/guadagni/esporta — CSV del proprio dettaglio guadagni. */
    public function guadagniExport(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $agent = $this->agentOrAbort($request);

        $filename = 'i_miei_guadagni_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($agent): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tipo', 'Data', 'Descrizione', 'Importo EUR', 'Stato']);

            $agent->mlmCommissions()
                ->with(['sourceClient:id,name', 'run:id,period_month'])
                ->orderBy('created_at')
                ->chunk(200, function ($chunk) use ($out): void {
                    foreach ($chunk as $commission) {
                        fputcsv($out, [
                            'Commissione',
                            $commission->run?->period_month?->format('m/Y'),
                            trim(($commission->type ?? '') . ' — ' . ($commission->sourceClient->name ?? '')),
                            number_format($commission->amount_eur_cents / 100, 2, ',', '.'),
                            $commission->status,
                        ]);
                    }
                });

            $agent->mlmBonusPayouts()
                ->orderBy('week_ending')
                ->chunk(200, function ($chunk) use ($out): void {
                    foreach ($chunk as $bonus) {
                        fputcsv($out, [
                            'Bonus',
                            $bonus->week_ending?->format('d/m/Y'),
                            $bonus->kind,
                            number_format($bonus->amount_eur_cents / 100, 2, ',', '.'),
                            $bonus->status,
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
    /**
     * GET /portale/mlm/segnalazioni-aziende — segnalazioni azienda
     * (feature richiesta da Laura il 29/07/2026, vedi CompanyReportService)
     * assegnate a questo agente: sezione pending (da valutare) + storico
     * chiuse (contratto firmato / non riuscita).
     *
     * AGGIORNAMENTO 30/07/2026: sola visibilità/lettura. La decisione di
     * segnare "contratto firmato" o "non riuscita" ora spetta SOLO
     * all'admin (vedi Admin\CompanyReportController::sign()/reject()) —
     * decisione esplicita di Laura, prima era il contrario (l'agente
     * decideva, l'admin era in copia).
     */
    public function companyReports(Request $request): View
    {
        $agent = $this->agentOrAbort($request);

        $pending = CompanyReport::forAgent($agent->id)
            ->pending()
            ->with('reporter:id,name,email')
            ->latest()
            ->get();

        $closed = CompanyReport::forAgent($agent->id)
            ->whereIn('status', [CompanyReport::STATUS_CONTRACT_SIGNED, CompanyReport::STATUS_REJECTED])
            ->with(['reporter:id,name,email', 'bonusTransfer'])
            ->latest('actioned_at')
            ->paginate(25);

        return view('portal.mlm.company-reports', [
            'pageTitle' => 'Segnalazioni aziende',
            'activeNav' => 'mlm-company-reports',
            'pending'   => $pending,
            'closed'    => $closed,
        ]);
    }
}
