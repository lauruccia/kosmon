# Contesto progetto

Questo progetto è già stato analizzato. **Non rianalizzare tutto il codice: leggi questo file, `PROJECT_MAP.md`, `AGENTS.md` e `CLAUDE.md` prima di iniziare.**

## Cos'è
**KMoney** — piattaforma di circuito monetario locale (stile Sardex). Valuta interna **KY** (KMoney). Gli importi sono **sempre interi in centesimi di KY** (`5000` = 50,00 KY).

## Stack
- Framework: Laravel 12
- Linguaggio: PHP 8.2+
- Database: SQLite in dev (`database/database.sqlite`), MySQL in produzione
- Frontend: Blade + Tailwind CSS v4 + Vite 7 (entry: `app.css`, `app.js`, `ky-payment-request.js`)
- Backend: Laravel monolitico, queue/cache/session su database (dev) → Redis (prod), WebSocket Laravel Reverb + Echo
- Extra: dompdf (PDF), Stripe (KY Card), Web Push, WebAuthn/Passkey, 2FA TOTP, Sentry, QR code, PHPUnit 11

## Struttura principale
- Rotte: `routes/web.php` (~396 route: `portal.*`, `admin.*`, `broker.*`, auth), `routes/api.php` (API v1, middleware `api.token`), `routes/console.php` (scheduler)
- Controller: `app/Http/Controllers/` (~55 controller piatti + `Admin/` + `Api/V1/`) — vedi PROJECT_MAP.md
- Viste: `resources/views/` → `portal/`, `admin/`, `broker/`, `auth/`, `emails/`, layout in `layouts/portal.blade.php`
- Componenti principali: `app/Services/TransferBookingService.php` (motore finanziario — TUTTI i movimenti passano da qui), `app/Models/Account.php` (logica saldi), `app/Models/Transfer.php`, `app/helpers.php` (`ky_format`, `ky_to_cents`, `ky_input`)
- Middleware: `onboarding`, `twofactor`, `api.token`, `not.suspended`, `step.up`, `contract` (alias in `bootstrap/app.php`). Stack portale: `['auth','verified','twofactor','onboarding','contract']`
- Modelli principali: User, Company, Account (KYB/KYP/KY), Transfer, LedgerEntry (partita doppia), AuditLog, CreditLimit, PaymentRequest, PaymentPlan, NettingProposal, ScheduledPayment, KyCard, NfcCard, ApiToken, Webhook, KycDocument, ContractSignature

## Flussi da non rompere
- Login: email/password o Passkey WebAuthn → verifica email → 2FA TOTP → onboarding (3 step) → firma contratto con OTP. Step-up auth per azioni sensibili.
- Registrazione: wizard onboarding (profilo, KYC, attesa approvazione admin)
- Pagamenti: SEMPRE via `TransferBookingService::book()` con `idempotency_key` (Str::uuid). Mai aggiornare `available_balance` direttamente. Ogni Transfer genera 2 LedgerEntry. Kinds: trade_payment, portal_payment, portal_fee, portal_cashback, portal_installment, portal_netting, ecc.
- Dashboard: `portal.dashboard` — saldi via `saldoDisponibile()`, stato commerciale (`isInDebit`, `isAtCeiling`, `allowedKyPercentages`)
- Invio notifiche: Laravel Notifications con concern `RespectsNotificationPreferences`; canali mail, database, broadcast (Reverb), webpush
- API: `routes/api.php`, token custom (NON Sanctum), middleware `api.token`. Gli importi API sono già in centesimi (NO conversione ×100)

## Convenzioni
- Non modificare file core se non necessario.
- Non cambiare nomi di rotte esistenti (sono in italiano, es. `portal.incasso-qr.form`).
- Non rimuovere funzioni senza verificare dipendenze.
- Quando modifichi qualcosa, aggiorna questo file e `CHANGELOG_AI.md`.
- Importi sempre in centesimi interi; input utente → `ky_to_cents()`, output → `ky_format()`, prepopolare input → `ky_input()`.
- `DB::transaction()` + `lockForUpdate()` + `forceFill()->save()` per i saldi; `AuditLog::create()` per ogni evento rilevante.
- Lingua interfaccia: italiano (locale `it`).
- Deploy: Laragon in locale, push su GitHub, cPanel con Git Version Control in prod. **Niente `artisan migrate` in prod**: modifiche DB via SQL su phpMyAdmin. Dopo ogni modifica fornire: commit message, push, migrate locale, SQL per produzione.

## Ultima analisi
Data: 2026-06-10
Cosa è stato analizzato: intero codebase + audit statico Codex — tutti i problemi critici verificati su codice reale
Decisioni prese: creati AI_CONTEXT.md, PROJECT_MAP.md, CHANGELOG_AI.md, AGENTS.md; valutati problemi audit Codex (vedi sezione sotto)
File importanti: `app/Services/TransferBookingService.php`, `app/Models/Account.php`, `app/Models/Transfer.php`, `routes/web.php`, `bootstrap/app.php`, `app/helpers.php`, `app/Support/PaymentPin.php`, `CLAUDE.md`

## Stato audit Codex (valutazione reale al 2026-06-10)

### Già risolti / falsi positivi
- **File debug pubblici** (diag.php, clear-cache.php, ecc.) — NON esistono. Solo `index.php` legittimo in `public/`.
- **PIN SHA-256 client-side** — GIÀ migrato: `PaymentPin.php` usa `Hash::make()` (bcrypt), `Hash::check()`, rate limit 5 tentativi / 15 min lockout, migrazione automatica legacy sha256→bcrypt al primo login.
- **QR generato da servizio terzo** — GIÀ usa `SimpleSoftwareIO\QrCode` server-side.
- **Auto-login NFC** — Non esiste nessun `Auth::login` in `NfcCardPaymentController`. Le route pubbliche NFC non creano sessione.
- **PHP mismatch** — Problema dell'ambiente Codex (usava PHP 8.2 da xampp). Il progetto richiede `^8.2`, Laragon usa 8.3. Non è un bug del codice.
- **API idempotency** — L'API v1 richiede `idempotency_key` come campo obbligatorio (validazione in `TransferController` line 100).

### Problemi reali confermati (da risolvere)
- **HMAC NFC troncato a 16 hex (64 bit)** — `NfcCard.php` line 210: `substr($expected, 0, 16)`. Bassa priorità pratica, alta teorica.
- **API espone ID interni DB** — `TransferController` usa `from_account_id` / `to_account_id` (ID numerici) nella risposta. Meglio esporre solo il KY number / UUID.
- **orWhereIn non raggruppato in BrokerController** — line 44-47: `whereIn(...)->orWhereIn(...)->where('status','booked')` — il `where('status')` si applica solo all'ultimo branch. Va wrappato in `where(fn($q)=>...)`.
- **CSP unsafe-inline** — `ContentSecurityPolicy.php` line 69/78: `script-src` e `style-src` contengono `'unsafe-inline'`. Bassa priorità finché non si usa Stripe Inline / CSP Level 3.
- **Route NFC `authorizeForm` pubblica** — by design (carta fisica deve funzionare senza login), ma la route POST che esegue il pagamento è dentro il gruppo auth. Accettabile, da documentare.
- **Wallet mostra `available_balance` nella carta virtuale** — by design (saldo effettivo), fido mostrato separatamente nella sezione sotto. Non è un bug.

### Sprint completati
- Sprint 0 (blocco produzione): completato.
- Sprint 1 (mobile UX): completato.
- Sprint 2 (hardening tecnico, 2026-06-10): HMAC NFC log legacy, API senza raw ID (account_number), indici DB già presenti, SW cache bypass `/api/` e `/health/`.
- Sprint 3 (crescita, 2026-06-10): kit merchant `/kit-merchant`, referral `/invita` (migration users), report merchant `/report-merchant` con Chart.js e CSV.
- Sprint 3b (UX sidebar, 2026-06-10): sidebar portale refactored da lista piatta a 6 gruppi accordion (`layouts/portal.blade.php`). Gruppi: Panoramica, Paga, Incassa, Carte & Conto, Circuito, Strumenti. Stato persistito in `localStorage`.

### Navigazione admin (2026-12-04)
- Il menu admin continua a usare i link e i permessi già presenti in `layouts/portal.blade.php`, ma viene organizzato in sezioni visibili dai partial `partials/admin-navigation-styles.blade.php` e `partials/admin-navigation-script.blade.php`. Ricerca locale, sottomenu a un solo livello, icone SVG e unica selezione attiva; CSS limitato a `body.admin-backoffice`. Il menu portale non cambia.
- Aggiornamento server autonomo: `aggiorna-sidebar-admin.php` (tre viste, patch per blocchi, chiave, backup privato, ripristino, cache viste, AuditLog). Istruzioni in `AGGIORNAMENTO_SIDEBAR_ADMIN.md`. Nessuna migration/SQL/build.

### Navigazione utenti (2026-12-04)
- Anche il portale usa una sidebar alleggerita tramite `partials/customer-navigation-styles.blade.php` e `partials/customer-navigation-script.blade.php`, limitati a `body.has-bottom-nav`. I link autorizzati del layout vengono riusati: conto, pagamenti, carte, circuito, strumenti/assistenza. Ricerca, icone uniformi, sottomenu a un livello; preservati badge del carrello, preferenze di visibilità e differenze fra privati/aziende/delegati/agenti. Backoffice invariato da questo secondo intervento.
- Pacchetto server: `aggiorna-sidebar-utenti.php`, stessa chiave del rilascio admin, tre viste e backup privato separato (`storage/app/private/sidebar-utenti-release`). Compatibile con layout con/senza restyling admin. Istruzioni in `AGGIORNAMENTO_SIDEBAR_UTENTI.md`. Nessuna migration/SQL/build.

### Cache webapp e verifica mobile (2026-12-04)
- Verifica live della sidebar e delle pagine principali completata su browser desktop e viewport mobile/tablet. Sul server rilevato `sw.js` ancora v1. Repository aggiornato a v6: tutte le navigazioni HTML sono live (`no-store`), senza memorizzare pagine del conto; offline viene mostrata solo la pagina neutra. All’attivazione si eliminano le cache KMoney precedenti. Asset statici, push e payment handler conservati.
- Per cPanel usare `aggiorna-webapp-cache.php`: aggiorna lo `sw.js` nella cartella pubblica in cui viene caricato, distinta dal repository Laravel. Backup privato, stessa chiave dei rilasci sidebar, controllo dei conflitti, AuditLog e ripristino. Rapporto e istruzioni in `VERIFICA_MOBILE_WEBAPP.md`. Nessuna migration/SQL; non applicato automaticamente al server.

### Correzioni portale confermate (2026-12-04)
- Totale KYCard della dashboard formattato dai centesimi con `ky_format`. Nuovo `App\Support\PortalAccountContext::resolve(Request)` per pagine accessorie: conto assegnato legacy, switcher attivo con `canOperateOnAccount`, poi conto principale proprio. Nessuna modifica globale allo switcher o ai motori finanziari.
- `BalanceAlertController` usa il contesto anche per privati/delegati, passa il conto al layout e registra le modifiche degli avvisi in AuditLog con transazione; soglie tramite `ky_to_cents`. `TwoFactorController::showSetup` passa titolo/menu e conto al layout senza cambiare la logica 2FA. Pacchetto autonomo `aggiorna-correzioni-portale.php`, istruzioni `AGGIORNAMENTO_CORREZIONI_PORTALE.md`; nessuna migration/SQL/build.

### Restyling dashboard (2026-12-04)
- Le dashboard utente e admin caricano `partials/dashboard-presentation-styles.blade.php` tramite lo stack `head`, senza modificare il layout globale. Portale: wrapper `dashboard-overview`, colonne identificate come `--activity`/`--analytics` per conservare le regole mobile dopo il riordino; ordine dei KPI e selettori Echo conservati. Nessun controller modificato. Rilascio e ripristino: `AGGIORNAMENTO_DASHBOARD.md`; non applicato al server. Suite PHPUnit ancora da eseguire con dipendenze dev installate.

### Prossimi sprint
- Restyling portale successivo (2026-12-04): `partials/portal-visual-styles` incluso dai due partial di stile della navigazione, senza modificare il layout globale; dashboard senza duplicati, grafici a schede con `dashboard-presentation-script`; movimenti con `movement-presentation-styles`, `movement-preview-data` e `movement-preview-dialog`. Anteprima di sola lettura con fallback alla pagina esistente. `PortalController` passa solo due aggregati già calcolati (`incomePrevious30`/`expensePrevious30`); query e motore invariati. Notifiche dashboard rileggono il riepilogo del conto autorizzato dal server. Rilascio singolo PHP `aggiorna-restyling-portale.php` con backup/rollback, richiede il primo pacchetto dashboard; istruzioni `AGGIORNAMENTO_RESTYLING_PORTALE.md`. Test dev ora disponibili: 88 test/229 asserzioni e 110 combinazioni browser; non applicato al server. Altri lavori locali (Regali KY ecc.) esclusi.
- Sprint 4 (da pianificare): POS API documentata, notifica referral all'approvazione KYC, cashback regola automatica per referral, ottimizzazioni UX mobile Sprint 1 follow-up.
