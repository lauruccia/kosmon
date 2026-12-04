# CLAUDE.md — kmoney-app

Piattaforma di circuito monetario locale (stile Sardex) basata su Laravel 12.
La valuta interna si chiama **KY** (o KMoney). Gli importi sono sempre **interi** (centesimi di KY).

---

## Stack

| Layer | Tecnologia |
|---|---|
| Backend | PHP 8.2+, Laravel 12 |
| Frontend | Blade + Tailwind CSS v4 + Vite 7 |
| Database dev | SQLite (`database/database.sqlite`) |
| Database prod | MySQL |
| Queue/Cache/Session | Database (dev) → Redis (prod) |
| WebSocket | Laravel Reverb (self-hosted) + Laravel Echo + pusher-js |
| PDF | barryvdh/laravel-dompdf |
| Auth avanzata | WebAuthn/Passkey (`web-auth/webauthn-lib` v5.3), 2FA TOTP |
| Pagamenti esterni | Stripe (KY Card), Web Push (minishlink/web-push) |
| Error monitoring | Sentry (`sentry/sentry-laravel`) |
| QR code | simplesoftwareio/simple-qrcode |
| Test | PHPUnit 11 |

---

## Comandi essenziali

```bash
# Setup iniziale
composer run setup

# Sviluppo (server + queue + log + vite in parallelo)
composer run dev

# Test
composer run test
# oppure direttamente
php artisan test
php artisan config:clear && php artisan test

# Migrations
php artisan migrate
php artisan migrate:fresh --seed   # reset completo

# Asset frontend
npm run dev     # watch
npm run build   # produzione

# Queue worker (manuale)
php artisan queue:listen --tries=1 --timeout=0

# WebSocket Reverb
php artisan reverb:start

# Log real-time
php artisan pail --timeout=0

# Genera chiavi VAPID per Web Push
php artisan webpush:vapid

# Tinker REPL
php artisan tinker
```

---

## Architettura del progetto

```
app/
├── Console/Commands/      # Comandi Artisan (import dati, ricalcolo saldi...)
├── Events/                # PaymentRequestUpdated
├── Http/
│   ├── Controllers/       # Tutti i controller (portale, admin, broker, API v1)
│   │   ├── Admin/         # AdminMenuVisibilityController, AdminNfcCardController
│   │   └── Api/V1/        # AccountController, TransferController
│   └── Middleware/        # onboarding, twofactor, api.token, not.suspended, step.up, contract
├── Jobs/                  # Queue jobs (pagamenti programmati, alert, statement, webhook...)
├── Listeners/             # LogLoginActivity, SendWebPushAfterNotification
├── Mail/                  # Email transazionali (Mailable)
├── Models/                # Eloquent models (vedi sotto)
├── Notifications/         # Laravel Notifications (email + web push + database)
├── Providers/             # AppServiceProvider
├── Services/              # Logica di business (vedi sotto)
└── Support/               # Totp.php
```

### Middleware aliases (bootstrap/app.php)

| Alias | Classe |
|---|---|
| `onboarding` | EnsureOnboardingComplete |
| `twofactor` | TwoFactorChallenge |
| `api.token` | ApiTokenAuth |
| `not.suspended` | EnsureCompanyNotSuspended |
| `step.up` | RequireStepUp |
| `contract` | EnsureContractSigned |
| `oauth.token` | OAuthTokenAuth ("Accedi con KMoney", scope: `oauth.token:orders.write`) |

### Stack middleware portale autenticato

```php
['auth', 'verified', 'twofactor', 'onboarding', 'contract']
```

---

## Modelli principali

| Model | Descrizione |
|---|---|
| `User` | Utente (può essere owner di account o gestore di sottoconto) |
| `Company` | Azienda/ente del circuito |
| `Account` | Conto KY (KYB = business, KYP = personal, KY = sistema) |
| `Transfer` | Movimento finanziario — cuore del sistema |
| `LedgerEntry` | Partita doppia: ogni Transfer genera 2 entry (debit + credit) |
| `AuditLog` | Log immutabile di ogni operazione |
| `CreditLimit` | Fido/scoperto concesso dall'admin |
| `PaymentRequest` | Richiesta di pagamento via QR/NFC/Sonic/codice |
| `TextPaymentRequest` | Richiesta di pagamento testuale (formale) |
| `PaymentPlan` | Piano rateale |
| `NettingProposal` | Compensazione crediti incrociati |
| `ScheduledPayment` | Pagamento programmato |
| `KyCard` | Scheda ricarica KY (Stripe/PayPal/Bonifico) |
| `NfcCard` | Carta NFC fisica |
| `ApiToken` | Token API custom (non Sanctum) |
| `Webhook` / `WebhookDelivery` | Integrazioni esterne |
| `KycDocument` | Documenti KYC per verifica identità |
| `ContractSignature` | Firma digitale del contratto di adesione |
| `WebAuthnCredential` | Credenziali Passkey |

---

## Numeri di conto KY

Il formato è `KYB` + 13 alfanumerici (business), `KYP` + 13 (privati), `KY` + 14 (sistema).
Sono univoci, generati automaticamente nel `booted()` di `Account`.

```php
Account::hasKyAccountNumber($uuid)   // valida il formato
Account::generateKyAccountNumber('company')  // genera nuovo numero
Account::systemAccount()             // Cassa Circuito KMoney (is_system_account = true)
```

---

## Servizi (app/Services/)

### `TransferBookingService` — motore finanziario

**Regola d'oro: tutti i movimenti passano da qui. Mai aggiornare `available_balance` direttamente.**

```php
$svc = app(TransferBookingService::class);

// Trasferimento immediato
$transfer = $svc->book([
    'initiated_by'    => $userId,
    'from_account_id' => $fromId,
    'to_account_id'   => $toId,
    'amount'          => 5000,          // 50,00 KY (centesimi)
    'kind'            => 'trade_payment',
    'description'     => '...',
    'idempotency_key' => Str::uuid(),   // SEMPRE fornire
    'ip_address'      => $request->ip(),
]);

// Richiesta di pagamento (pending, richiede conferma)
$transfer = $svc->requestPayment([...]);

// Conferma / rifiuto richiesta
$svc->confirmRequest($transfer, $userId, $ip);
$svc->rejectRequest($transfer, $userId, $ip);

// Rimborso (merchant → cliente)
$svc->refundMerchant($originalTransfer, $amount, $userId, $description, $ip);

// Nota di credito (libera, opz. legata a un movimento originale)
$svc->issueCreditNote($fromAccountId, $toAccountId, $amount, $userId, $description, $originalTransferId, $ip);
```

**Transfer kinds disponibili:**

| Kind | Descrizione |
|---|---|
| `trade_payment` | Pagamento nel circuito |
| `portal_payment` | Pagamento dal portale |
| `portal_payment_request` | Pagamento via W3C Payment Request API |
| `portal_collection_request` | Incasso richiesto |
| `portal_refund` | Rimborso |
| `portal_credit_note` | Nota di credito |
| `portal_fee` | Commissione di transazione (collegato al transfer padre via `related_transfer_id`) |
| `portal_cashback` | Cashback automatico — mai soggetto a commissione |
| `portal_installment` | Rata piano rateale |
| `portal_netting` | Compensazione (netting) |

**Status trasfer:** `pending` → `booked` (o `rejected`)

### Altri servizi

| Servizio | Responsabilità |
|---|---|
| `CashbackService` | Calcola e applica cashback dopo ogni transfer |
| `NettingService` | Gestione compensazioni incrociate |
| `PaymentPlanService` | Rateizzazione pagamenti |
| `ScheduledPaymentService` | Esecuzione pagamenti programmati |
| `SubAccountService` | Gestione sottoconti e gestori |
| `WebhookService` | Invio webhook ai clienti |
| `WebPushService` | Invio notifiche push browser |
| `MenuVisibilityService` | Visibilità voci menu per ruolo |

---

## Logica saldi (Account)

```php
// Saldo disponibile reale (include fido)
$account->saldoDisponibile();      // available_balance + massimale()

// Stato commerciale (stile Sardex)
$account->isInDebit();             // saldo < 0 → può vendere solo 100% KY
$account->isAtCeiling();           // saldo >= max_balance → non può vendere
$account->canSell();
$account->allowedKyPercentages();  // [0,25,50,75,100] | [100] | []

// Formattazione importi
ky_format(1234)   // → "12,34" (helper globale in app/helpers.php)
```

---

## Helper globali (`app/helpers.php`)

```php
ky_format(int|float|null $amount): string
// Centesimi → stringa KY con 2 decimali (virgola italiana, punto migliaia)
// Es: ky_format(6) → "0,06"  |  ky_format(80040) → "800,40"  |  ky_format(1234567) → "12.345,67"

ky_to_cents(string|int|float|null $amount): int
// Input utente in KY → centesimi interi (accetta sia virgola che punto)
// Es: ky_to_cents("1,50") → 150  |  ky_to_cents("100") → 10000

ky_input(int|float|null $cents): string
// Centesimi → stringa con punto decimale per pre-popolare <input type="number">
// Es: ky_input(10000) → "100.00"  |  ky_input(null) → ""
```

---

## Autenticazione e sicurezza

Il flusso auth è stratificato:

1. **Login** (email/password o Passkey WebAuthn)
2. **Email verification** (`verified` middleware)
3. **2FA challenge** (TOTP, `twofactor` middleware)
4. **Onboarding wizard** (`onboarding` middleware) — 3 step: profilo, KYC, attesa approvazione
5. **Firma contratto** (`contract` middleware) — firma con OTP
6. **Step-up authentication** (`step.up`) — per azioni sensibili (disattiva 2FA, crea API token)

Per le operazioni sensibili usa `->middleware('step.up')` sulla route.

---

## Routes e naming convention

Le route seguono il prefisso `portal.*` per il portale utente, `admin.*` per il pannello admin, `broker.*` per il pannello operatori.

```php
// Esempi
route('portal.dashboard')
route('portal.pay.submit')
route('admin.kyc.approve', $company)
route('broker.clients.show', $company)
```

---

## API interna (routes/api.php)

Usa il middleware `api.token` (non Sanctum). Token generati dall'utente in `/api-tokens`.

```
POST /api/v1/accounts/{account}/transfer
GET  /api/v1/accounts/{account}
GET  /api/openapi.json   (spec pubblica, no auth)
```

### "Accedi con KMoney" — SSO OAuth2 (fase 1 dello shop esterno)

Server OAuth2 **scritto in casa** (niente Passport: `vendor/` non è nel repo e il
deploy cPanel non lancia `composer install` — vedi `FASE1_MOTORE_OAUTH.md`).
Un solo flusso: `authorization_code` + **PKCE S256 obbligatorio**, con rinnovo a
rotazione.

```
GET  /oauth/authorize            consenso (web, catena middleware del portale)
POST /api/oauth/token            codice -> token, e refresh_token
POST /api/oauth/token/revoke     revoca (spegne l'intera catena)
GET  /api/v1/userinfo            identità dell'utente collegato (mai il saldo)
```

- Client in `config/oauth.php` + `.env` (`OAUTH_KSHOP_*`), **non a database**.
- Scope: `profile`, `account.read`, `orders.write`, `mandate`.
- Codici e token salvati **solo come SHA-256**, come `api_tokens`.
- `chain_uuid`: riusare un codice o un refresh già speso revoca tutta la catena.
- Tabelle: `oauth_authorization_codes`, `oauth_access_tokens`.
- Motore: `app/Services/OAuthService.php` (le regole di sicurezza sono elencate
  in cima al file, e ognuna ha il suo test).

### Mandato di pagamento — "un clic e paghi" (fase 2a)

Il permesso che un utente dà a un'applicazione del circuito di addebitargli KY
senza confermare ogni acquisto. **Non** è un abbonamento e **non** autorizza
addebiti ricorrenti: l'unico limite è il tetto per singola transazione.

```
GET  /oauth/mandate              schermata di consenso (web, dietro `step.up`)
GET  /api/v1/mandates            i mandati vivi dell'utente per questa app
POST /api/v1/mandates/{uuid}/charge   addebito immediato (scope `mandate`)
GET  /profilo/app-collegate      pagina utente: tetto, storico, revoca in un clic
```

- Motore: `app/Services/PaymentMandateService.php` — **non muove denaro da sé**,
  chiama `TransferBookingService::book()` con `kind = portal_marketplace_order`
  e `order_source = kshop`.
- Esiti dell'addebito: **200** fatto, **402** serve la conferma dell'utente
  (`reason`: `amount_above_limit`, `seller_not_authorized`, `mandate_suspended`,
  `limit_exceeded`…), **422** richiesta non valida.
- Tabelle: `payment_mandates`, `payment_mandate_charges` (idempotenza garantita
  da `UNIQUE(payment_mandate_id, idempotency_key)`).
- Antifurto: oltre 10 addebiti in un'ora il mandato si sospende da solo.
- Configurazione: `config/oauth.php` → blocco `mandate` (tetto di default
  5000 = 50,00 KY, scadenza 12 mesi).
- **Concedere chiede lo step-up, revocare no**: spegnere dev'essere sempre più
  facile che accendere.

### Abbonamenti dei portali — copia e blocco

Il portale (oggi Lamèss) resta padrone dell'abbonamento e ne manda a KMoney una
**copia** a ogni cambiamento; KMoney ci aggiunge una cosa sola, il **blocco**
dell'utente. Il mandato continua a non autorizzare nulla di ricorrente di per
sé: ogni ciclo è un addebito normale, col suo tetto e le sue regole.

```
PUT  /api/v1/subscriptions/{external_id}   copia dell'abbonamento (scope `mandate`, idempotente)
GET  /api/v1/subscriptions                 gli abbonamenti dell'utente per questa app
POST /api/v1/mandates/{uuid}/charge        + campo opzionale `subscription_id` (l'external_id)
GET  /profilo/abbonamenti                  pagina utente: elenco, importi, date, Blocca/Sblocca
```

- Motore: `app/Services/MandateSubscriptionService.php` (non muove denaro).
  Tabella `mandate_subscriptions`; `payment_mandate_charges.mandate_subscription_id`
  lega l'addebito all'abbonamento.
- **Il blocco vale all'addebito**: se il `charge` dichiara un `subscription_id`
  bloccato risponde **403** `subscription_blocked` (mai 402: una conferma al
  checkout non deve poter riaprire ciò che l'utente ha fermato). Il controllo sta
  DOPO l'idempotenza, così il retry di un addebito già riuscito riceve la stessa
  risposta di prima.
- **Il portale non può sbloccare**: `sync()` non tocca mai `blocked_at`.
  **Bloccare è un clic, sbloccare chiede lo step-up** (stessa asimmetria di
  "App collegate").
- Limite noto: il blocco funziona solo se il portale dichiara l'abbonamento
  nell'addebito. Lo strumento che ferma TUTTO resta la revoca del mandato.

---

## Gift card (Shoppy Code)

Rivendita di buoni di terzi nello shop (1 KY = 1 € nominale), venditore sempre Knm srl. Per ogni card l'admin sceglie la % pagata in KY (25/50/75/100, default 100) e un limite d'acquisto per conto.
Manuale completo: `MANUALE_GIFT_CARD.md`.

- Codice in `app/Services/GiftCards/` (driver generico `GiftCardDriver`, `ShoppyDriver`, `GiftCardPurchaseService`, `GiftCardPublisher`, `GiftCardCatalogSync`, `GiftCardPricing`, `GiftCardAlerts`), config in `config/giftcards.php`.
- Tabelle generiche: `gift_card_providers/products/orders/vouchers`. Admin: `/admin/gift-card` (`Admin\GiftCardAdminController`, middleware `backoffice` + `hasFullBackofficeAccess()`).
- **Un solo imbuto**: `OrderService::place()` con `?int $prezzoGiftCardKy` (ammesso solo per un annuncio gift card con `permettiGiftCard: true`). Mai addebitare le card altrove.
- Rimborso automatico SOLO su rifiuto definitivo del fornitore (`!ambiguous && !retryable`); timeout/5xx/409/429 lasciano l'ordine `pending` e `giftcards:reconcile` riprova con la stessa idempotency key.
- **Pagamento misto (20/11/2026)**: con % KY < 100 la card ha una quota in euro, SOLO Stripe sul conto di Knm srl (mai PayPal/bonifico). La regola che regge tutto: **il fornitore si chiama solo a quota in euro incassata**. L'acquisto nasce `awaiting_payment` (KY addebitati, ordine `pending_payment`, `payment_expires_at` = +60 min); `GiftCardPurchaseService::onQuotaPaid()` lo porta a `pending` con un UPDATE atomico e poi `fulfil()`. Scaduto il tempo, `reconcile()` → `controllaPagamento()` chiede a Stripe (`StripeCheckoutDriver::inspect/closeSession`): pagato → consegna, scaduto/chiuso → `fallisci()` (rimborso KY), Stripe che non risponde → si aspetta, MAI annullare al buio. La scadenza è «pigra» (pagina pagamento, voucher, preflight d'acquisto, «Riprova») perché il cron può non girare. Gli euro già incassati di una card non emessa NON si rimborsano da soli: alert `refund_eur:*` → rimborso a mano dalla dashboard Stripe.
- **Limiti d'acquisto**: `GiftCardPurchaseLimits` (colonne `purchase_limit_count/period` su `gift_card_products`; periodi `total|month|semester|year`, calendario solare, per CONTO). Contano tutti gli acquisti non rimborsati (anche `awaiting_payment`). Il controllo vero è dentro la transazione di `buy()` dopo `place()` (lock sulla scheda); `preflight()` lo ripete prima per dirlo subito.
- Impostazioni per card: `POST /admin/gift-card/prodotti/{product}/impostazioni` (`admin.giftcards.product-settings`), aggiorna anche `listings.ky_percentage/desired_ky_percentage`, AuditLog `giftcard.product_settings_changed`. Pubblicare con quota in euro richiede Stripe attivo sull'azienda venditrice.
- Il codice/PIN sta solo nella mail e nella pagina ordine, mai in notifiche `database`, log o pannello admin.
- Scheduler: `giftcards:reconcile` (5 min), `giftcards:check-balance` (ogni 3 ore; il saldo memorizzato evita `GET /balance` a ogni acquisto e a ogni apertura del pannello), `giftcards:sync` (04:10), `giftcards:reconcile-provider` (05:10, conti vs `/transactions`).
- Foto contabile per acquisto su `gift_card_orders` (premi guadagnati/usati, margine, IVA); `GiftCardOrder::marginCents()` = (nominale − costo) + premi. Premi spesi solo con `GIFTCARD_USE_REWARDS=true`. Giacenza controllata prima di addebitare.
- Pannello a 3 schede: catalogo (`GiftCardAdminController`), **report** + dettaglio acquisto + **opzioni** (`GiftCardReportController`, `/admin/gift-card/report|acquisti/{id}|opzioni`). Le opzioni (premi, soglia saldo, silenzio avvisi, giorni riconciliazione) stanno in `gift_card_settings` e si leggono SOLO via `GiftCardSettings::…()` (DB vince, poi `config/giftcards.php`; senza tabella valgono i default). Ogni modifica → AuditLog `giftcard.setting_changed`; ogni CSV → `giftcard.report_exported`.
- Card variabili: `GiftCardPurchaseService::quote()` valida min/max e passo (`variable_step_cents`); il prezzo del listing è quello del minimo.
- Test in `tests/Feature/GiftCards/`. In produzione le tabelle si creano via SQL (`migrazione_prod_2026-11-04_gift_card.sql`).

---

## Jobs in coda

| Job | Frequenza consigliata |
|---|---|
| `ProcessScheduledPayments` | ogni minuto |
| `ProcessDueInstallments` | ogni ora |
| `CheckBalanceAlerts` | ogni ora |
| `ExpirePaymentRequests` | ogni 5 minuti |
| `SendMonthlyStatements` | 1° del mese |
| `SendWebhookJob` | on-demand (fire-and-forget) |
| `SendBroadcastMessageJob` | on-demand |

Vedi `routes/console.php` per la schedulazione Artisan.

---

## Notifiche

Le notifiche Eloquent rispettano le preferenze utente via il concern `RespectsNotificationPreferences`.
Canali supportati: `mail`, `database`, `broadcast` (Reverb), `webpush`.

---

## Configurazione ambiente

| Variabile | Dev | Prod |
|---|---|---|
| `DB_CONNECTION` | `sqlite` | `mysql` |
| `QUEUE_CONNECTION` | `database` | `redis` |
| `CACHE_STORE` | `database` | `redis` |
| `SESSION_DRIVER` | `database` | `redis` |
| `BROADCAST_CONNECTION` | `reverb` | `reverb` |
| `MAIL_MAILER` | `log` | `resend`/`mailgun`/`smtp` |

Variabili critiche da impostare in `.env`:
- `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` — genera con `php artisan webpush:vapid`
- `REVERB_APP_KEY`, `REVERB_APP_SECRET` — chiavi WebSocket
- `SENTRY_LARAVEL_DSN` — error monitoring (opzionale)
- `STRIPE_KEY`, `STRIPE_SECRET` — pagamenti KY Card

---

## Convenzioni del codebase

- **Importi sempre in centesimi (interi).** Non usare float per KY. `5000 = 50,00 KY`.
- **Idempotency key obbligatorio** su ogni transfer. Usare `Str::uuid()`.
- **`forceFill()` + `save()`** per aggiornare i saldi (non `update()`), per rispettare i lock pessimistici.
- **`DB::transaction()`** per ogni operazione che tocca più righe finanziarie.
- **`lockForUpdate()`** sugli account all'interno delle transazioni.
- **`AuditLog::create()`** per ogni evento rilevante — non saltare mai il log.
- **La valuta di default è `KY`.** Controllare sempre `currency_code` prima di operare.
- La **lingua dell'interfaccia è italiano** (locale `it`). Le stringhe di errore nel codice PHP sono in italiano.
- I nomi delle route sono in italiano (es. `portal.incasso-qr.form`, `portal.rate.index`).

---

## Struttura view Blade

```
resources/views/
├── layouts/
│   ├── portal.blade.php   # Layout principale portale (nav, sidebar)
│   └── legal.blade.php    # Layout pagine legali
├── admin/                 # Pannello admin
├── auth/                  # Login, register, 2FA, reset password
├── broker/                # Pannello operatori
├── emails/                # Template email transazionali
├── portal/                # (sotto-cartelle per ogni sezione)
└── home.blade.php         # Landing page pubblica
```

---

## File importanti

| File | Descrizione |
|---|---|
| `app/Services/TransferBookingService.php` | Motore pagamenti — leggere prima di toccare i saldi |
| `app/Models/Account.php` | Logica commerciale saldi KY |
| `app/Models/Transfer.php` | Struttura movimento finanziario |
| `routes/web.php` | Tutte le route (portale, admin, broker, auth) |
| `bootstrap/app.php` | Middleware, routing, Sentry |
| `app/helpers.php` | `ky_format()` |
| `vite.config.js` | Entry points: `app.css`, `app.js`, `ky-payment-request.js` |
| `.env.example` | Template configurazione completo con commenti |
| `DEPLOY.md` | Istruzioni deploy produzione |
| `MANUALE_GIFT_CARD.md` | Gift card Shoppy: regole, pannello admin, rollout |
| `REVERB_SETUP.md` | Setup WebSocket Reverb |
| `MYSQL_SETUP.md` | Migrazione SQLite → MySQL |

---

## Health check

```
GET /health
```
Verifica: database, cache, redis (se configurato), failed jobs recenti. Restituisce JSON con status `ok` o `degraded`.
