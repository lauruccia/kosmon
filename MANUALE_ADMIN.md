# Manuale amministratore KMoney

*Backoffice, circuito KY, shop, quote e agenti — come si fa ogni cosa, e cosa fare quando qualcosa non torna.*

**Versione:** 1 — 02/10/2026 · **Ricavato dal codice di `kmoney-app`** (route, controller, servizi, viste), dalle note di progetto e dalle verifiche in produzione fino al 09/09/2026.

---

## Come leggere questo manuale

- **Parte 0** (questa) — le cose da sapere prima di toccare qualsiasi pulsante, il "pronto soccorso" trasversale e la lista delle priorità.
- **Parte I** — Utenti, aziende, conti, **fidi e limiti**, KYC, contratto, ruoli, menu.
- **Parte II** — Movimenti, emissione KY, integrità contabile, audit, report, KY Card, NFC, commissioni, cashback, piani, **quote**, webhook, diagnosi, comunicazioni, scheduler.
- **Parte III** — Shop: prodotti, categorie, attributi, varianti, offerte, **ordini, annullamenti e resi**, pagamenti in euro, integrazioni e-commerce, "Accedi con KMoney".
- **Parte IV** — Agenti (MLM): richieste, albero, impostazioni, punti omaggio, simulatore, liquidazioni, report, segnalazioni, contratto agente, regole di calcolo.

Ogni funzione ha la stessa forma: **Dove** (voce di menu e indirizzo) · **A cosa serve** · **Come si fa** (passi numerati, con i nomi reali di pulsanti e campi) · **Attenzione** · **Se qualcosa non va** (sintomo → causa → rimedio). In fondo a ogni parte c'è l'elenco **"Incongruenze e dubbi trovati"**: sono punti in cui l'app fa una cosa diversa da quella che sembra o che dice a schermo.

**Cosa significa "da verificare".** Il manuale è stato scritto leggendo il codice, non provando ogni pagina nel browser. Dove il codice non basta a essere sicuri c'è scritto *da verificare*: provate prima su un'azienda o un conto di prova.

### Convenzioni

- **KY** è la valuta interna. Nei campi si digita in KY (`1.500` o `1500,00`); il sistema salva in **centesimi interi** (1.500 KY = `150000`). Nei file SQL gli importi sono sempre in centesimi.
- Le pagine stanno sotto `/admin/…`. Per entrare serve un utente con accesso al backoffice (vedi *Chi può entrare*, Parte I).
- Molte etichette della sidebar hanno una sigla accanto (es. "AC Conti", "AZ Aziende"). Nel manuale si usa solo il nome.

---

## Mappa rapida: "devo fare X, dove vado?"

| Voglio… | Menu / indirizzo | Parte |
|---|---|---|
| Cambiare il fido/scoperto di un'azienda | Aziende → scheda azienda → **Limite di credito (Fido)** | I |
| Vedere il massimale che vale davvero | Conti → scheda conto → "Credito e limiti del conto" | I |
| Cambiare limiti giornalieri/per movimento | Scheda conto → **Stato e limiti conto** | I |
| Approvare una nuova azienda | Bacheca → "Verifiche e conformità" → `/admin/kyc` | I |
| Sbloccare un utente che non riceve il codice di firma | Scheda utente → "Contratto di adesione" | I |
| Stornare un pagamento | Movimenti → **Storno** (o, per un ordine shop, Gestione ordini) | II / III |
| Emettere KY | Emissione KY (`/admin/emissione-ky`) | II |
| Controllare che i conti tornino | Integrità (`/admin/integrita`) | II |
| Confermare un bonifico (KY Card, quota, piano, ordine) | KY Card → Bonifici · Quote → scheda pagamenti · Piani → Bonifici · Gestione ordini | II / III |
| Fissare importo e leve delle quote | Quote del circuito (`/admin/quote`) | II |
| Pubblicare un prodotto per conto di un'azienda | Shop → Prodotti → **Crea** | III |
| Annullare un ordine / accettare un reso | Gestione ordini | III |
| Pubblicare / ritirare le gift card, seguire un acquisto fermo | **Gift card** (`/admin/gift-card`) | vedi `MANUALE_GIFT_CARD.md` |
| Approvare un agente | MLM → Richieste agente | IV |
| Pagare le provvigioni | MLM → Liquidazioni | IV |

---

## Le regole d'oro (valgono sempre)

1. **I saldi non si toccano a mano.** Ogni movimento di denaro nasce da un `Transfer` registrato dal motore (`TransferBookingService`), che scrive la partita doppia (due righe: dare e avere) e un audit log. Se un saldo è sbagliato, non si corregge il numero: si **ricalcola dal registro** (Integrità → *Ricalcola*) oppure si fa uno **storno** / un movimento di rettifica.
2. **Storno ≠ eliminazione.** Lo **storno** crea un movimento opposto e lascia la storia leggibile. L'**eliminazione** cancella il movimento e riporta i saldi; è riservata ai casi di prova o di errore palese. Per gli **ordini shop** si usa sempre *Gestione ordini → Annulla / Accetta reso*, non lo storno dei Movimenti (applica anche la regola del fido, chiude la quota euro e avvisa il cliente).
3. **La somma di tutti i conti deve fare zero.** È l'invariante contabile fondamentale. La pagina **Integrità** lo controlla; un controllo rapido gira ogni ora e uno completo alle 02:00 (se il cron di cPanel è vivo).
4. **I fidi in uso si misurano dal saldo negativo**, non dal fido concesso. Chi usa un fido *non* addebita il conto del circuito: il prestito ha un solo debitore, ed è chi lo usa.
5. **Un conto in debito può vendere solo al 100 % KY.** Quando il saldo torna ≥ 0 le percentuali dei prodotti tornano a quelle originali (25/50/75) — ma non per i prodotti creati *mentre* l'azienda era in debito (vedi Parte III).
6. **Sospendere un'azienda congela il commercio (shop, carrello, nuovi ordini), non l'accesso al portale e non i trasferimenti KY diretti.** Per fermare anche quelli: *Disattiva* l'azienda, oppure sospendere il *conto*. Vedi la tabella "I quattro interruttori" qui sotto.
7. **Ogni modifica importante lascia un audit log**… quasi: alcune azioni (modifica utente/limiti, KYC, fido azienda, tetto, ruoli, visibilità menu, svuota cache) **non** lo scrivono. Se è una decisione che potrebbe servire fra un anno, annotatela altrove.

### I quattro "interruttori" che fermano qualcuno

| Interruttore | Dove | Cosa ferma | Cosa NON ferma |
|---|---|---|---|
| Utente **Disattivo** | Scheda utente → Stato account | Nuovo login | Le sessioni già aperte (usare anche *Termina tutte le sessioni*) |
| Azienda **Sospesa** | Scheda azienda → Sospendi account | Catalogo shop, carrello, nuovi ordini, consenso OAuth | Accesso al portale, trasferimenti KY diretti (QR, invio, mandati), ordini già aperti |
| Azienda **Non attiva** | Scheda azienda → Disattiva | Ogni trasferimento KY da/verso i suoi conti | Accesso al portale |
| Conto **Sospeso** | Scheda conto → Stato | Ogni trasferimento da/verso quel conto | Gli altri conti della stessa azienda |

---

## Lavorare in produzione — cose che costano ore se le si scopre tardi

**Il database di produzione non si aggiorna con `php artisan migrate`.** Su kmoney.it il codice arriva con il deploy, ma lo schema si modifica **a mano da phpMyAdmin (cPanel)** incollando un file `.sql`. Conseguenze pratiche:

- **"Unknown column…" / "Table … doesn't exist" in una pagina (errore 500)** significa quasi sempre *schema indietro rispetto al codice*, non un bug. Non cercare nel codice: confrontare le migration del repo con la tabella `migrations` di produzione e applicare l'SQL mancante (cartella `database/sql/` e file `migrazione_prod_*.sql` nella radice).
- **Prima l'SQL, poi il codice.** Su kmoney.it il checkout git è la cartella viva: appena si fa *Update from Remote* il PHP nuovo è online; se la migrazione non è passata, la pagina va in 500 all'istante.
- **phpMyAdmin si ferma al primo errore** e non esegue le query successive. Gli errori `#1050` (tabella esiste), `#1060` (colonna duplicata), `#1061` (indice duplicato), `#1091` (chiave già rimossa) significano "già fatto": **il resto del file però non è stato eseguito** — rieseguire dal blocco successivo.
- **L'utente MySQL di phpMyAdmin non può leggere `information_schema`** (errore `#1044`). Per ispezionare una tabella usare `SHOW COLUMNS FROM x`, `SHOW INDEX FROM x`, `SHOW CREATE TABLE x`.
- **Dopo un `ALTER` manuale si registra la migration** nella tabella `migrations` con un `INSERT … WHERE NOT EXISTS`, altrimenti un futuro `migrate` ritenta e fallisce.
- **I due server hanno motori diversi:** kmoney.it è **MariaDB**, kosmopay.it è **MySQL 8**. kosmopay è solo di prova (nessun movimento reale).
- **Non lanciare `php artisan migrate` finché la tabella `migrations` è disallineata** (duplicati noti: `rename_sectors_to_new_naming` registrata due volte).

**Pubblicare il codice.**
- **kosmopay.it**: due pulsanti diversi in cPanel → Git Version Control. *Update from Remote* aggiorna solo il checkout; **Deploy HEAD Commit** copia i file nel sito vivo. Per sapere cosa gira davvero si guarda **Last Deployed SHA**, non HEAD Commit.
- **kmoney.it**: il checkout *è* il sito. *Update from Remote* basta per il PHP. Il pulsante *Deploy HEAD Commit* è rotto (CageFS) e il "Last Deployed SHA" è fermo al 30/06: **su kmoney si guarda HEAD Commit**. Dopo ogni pull vanno svuotate a mano le cache: cancellare `bootstrap/cache/{config,packages,services,routes-*}.php` e `storage/framework/views/*.php` (lasciando i `.gitignore`), e copiare `public/*` in `public_html` solo se sono cambiati gli asset Vite.
- Stato del deploy di kmoney.it al 31/08: hosting al lavoro sulla registrazione del percorso (`/home` vs `/home2`). Non far ricreare il repository dall'hosting con un nuovo clone: il checkout esistente è il sito in produzione.

**Cron di cPanel.** Una sola riga (`schedule:run` ogni minuto) fa girare **tutto**: coda email/notifiche/webhook, pagamenti programmati, scadenze, controlli di integrità, MLM, resoconti. Se si ferma, l'app sembra "funzionare" ma email, notifiche, scadenze e provvigioni si bloccano in silenzio. Dettaglio in Parte II → *Scheduler*.

---

## Pronto soccorso trasversale

| Sintomo | Causa più probabile | Cosa fare |
|---|---|---|
| Pagina in errore 500 con "Unknown column" / "Base table not found" | Schema di produzione indietro rispetto al codice | Applicare l'SQL mancante da phpMyAdmin (vedi sopra); non toccare il codice |
| 500 dopo **Sospendi / Rimuovi sospensione** azienda | Redirect a rotta inesistente `admin.company.show` (la corretta è `admin.companies.show`): l'azione è già stata salvata | Ricaricare la scheda azienda; segnalare allo sviluppo (correzione di una riga) |
| 500 cliccando **Esporta CSV** in Movimenti o Audit | Il controller dichiara un tipo di ritorno inesistente (`Illuminate\Http\StreamedResponse`) | Da correggere nel codice (usare `Symfony\Component\HttpFoundation\StreamedResponse`); intanto copiare i dati dalla tabella a video |
| Un utente "non riceve il codice di firma" e resta bloccato | Email errata o SMTP in errore | Scheda utente → *Rimanda il codice di firma*; se l'invio fallisce correggere l'email, controllare l'SMTP; come ultima spiaggia *Firma assistita* con motivo scritto |
| Email, notifiche e webhook non partono | Cron fermo (la coda gira dentro lo scheduler) | cPanel → Cron Jobs; guardare `storage/logs/queue-worker.log` e la tabella `failed_jobs` |
| Un'azienda "non può più pagare/ricevere" | Azienda *Non attiva*, conto *Sospeso*, conto bloccato anti-frode, fido esaurito, limite per movimento/giornaliero | Controllare nell'ordine: stato azienda → stato conto (e badge "🔒 Bloccato anti-frode") → saldo disponibile e massimale → limiti. Il messaggio mostrato all'utente dice quale |
| "Il pagamento supera il fido disponibile" | Scoperto esaurito | Alzare il fido (scheda azienda) — vedi Parte I, *Massimale effettivo* |
| "…supera il limite massimo per singola operazione" | Limite per movimento (fallback **2.000 KY**) | Alzare il limite sul conto/utente di chi paga |
| "Hai raggiunto il limite giornaliero di uscita" | Tetto giornaliero del conto (decisione: privati 5.000 KY, aziende 25.000 KY; di fabbrica i nuovi conti nascono con 500 KY) | Alzare *Limite giornaliero conto* nella scheda conto |
| Una quota in KY non si riesce a pagare | Sopra il limite giornaliero di fabbrica (500 KY): le quote non sono esentate dai limiti | Alzare temporaneamente il limite giornaliero del conto, oppure far pagare in euro |
| Integrità mostra "Sbilanciato" | Un saldo non coincide col registro | Integrità → *Ricalcola* sul conto indicato; se il problema resta, guardare gli ultimi movimenti del conto e l'audit |
| Un bonifico confermato "non ha accreditato i KY" | L'accredito può fallire dopo la conferma e il messaggio di successo compare lo stesso (KY Card) | Ordini KY Card → *Riprocessa accredito*; per le quote: *Riprova accredito* |
| Un prodotto sparito dal catalogo | Azienda sospesa, prodotto sospeso/scaduto/bozza, o azienda in debito con % non al 100 | Scheda azienda (stato) e Shop → Prodotti (stato e % KY) |
| Dopo "Salva default" i limiti di tutti sono "congelati" | `/admin/limits` fotografa i default vecchi negli utenti esistenti | Non usare quella pagina per cambiare i limiti degli utenti esistenti: usare i limiti **sul conto** (vedi Parte I) |
| Pagamento con carta non parte | CSP del sito (`form-action 'self'`) o chiavi Stripe | Pagina *Diagnosi Stripe*; vedi Parte II |
| Non vedo una voce che dovrebbe esserci | Utente con ruolo ristretto; oppure voce nascosta in *Menu utenti* | Controllare ruoli (Parte I) — ricordando che *Menu utenti* nasconde solo il link, non blocca la pagina |

---

## Priorità: cosa sistemare per primo

Dall'esame del codice emergono incongruenze di peso molto diverso. Questa è la lista ordinata per effetto sul denaro e sul lavoro quotidiano. Il dettaglio di ognuna è nella sezione "Incongruenze" della parte indicata.

**Da correggere nel codice (piccole, ad alto impatto)**

1. **Export CSV movimenti e audit** (Parte II): tipo `StreamedResponse` sbagliato → probabile 500. Una riga per file.
2. **Sospendi/Rimuovi sospensione azienda** (Parte I): redirect a rotta inesistente → 500 dopo l'azione.
3. **Testi della sospensione azienda** (Parte I): dicono "gli utenti verranno disconnessi", ma la decisione e il codice dicono il contrario. Rischio: promettere un blocco che non c'è.
4. **Riscrittura dei limiti da "Modifica utente"** (Parte I): salvare *qualsiasi* campo stacca l'utente dai default e un massimale vuoto diventa 0.
5. **"Massimale effettivo" mostrato ≠ massimale applicato** (Parte I): la pagina mostra il più alto fra fido e limite intestatario; il motore usa il fido se c'è, altrimenti il limite intestatario.

**Da decidere (non sono bug, sono scelte)**

6. **Revoca del fido dalla UI**: oggi si può solo sostituirlo (aziende) o approvare un'integrazione additiva (richieste). Un fido su un conto *privato* non si abbassa da interfaccia.
7. **Ruolo "Gestore Aziende e Prodotti"** può approvare KYC e quindi far partire bonus in KY: è voluto?
8. **Etichetta interna = permessi nascosti** (Parte I): i valori `backoffice-operator`, `admin`, `owner`… concedono poteri veri.

**Prima del primo uso reale**

9. **Liquidazioni agenti** (Parte IV): il flusso Genera → Approva → Paga non è mai stato eseguito su dati reali: provarlo con un importo piccolo.
10. **Report guadagni agenti** conta anche i bonus annullati (Parte IV).

*(Altri punti aperti noti al 31/08: sicurezza e nodi operativi — deploy di kmoney.it, schema di produzione disallineato, ripristino da backup mai provato, rotazione delle chiavi Stripe — sono nelle note di pre-lancio, non nel codice.)*

---



---

# PARTE I — Utenti, aziende, conti, fidi e limiti, KYC, contratto, ruoli, menu

Fonte: codice di kmoney-app (controller in `app/Http/Controllers/Admin/*` e `KycController`, viste in `resources/views/admin/*`, modello `Account`, `User`, `TransferBookingService`). Ogni "da verificare" indica un punto che dal solo codice non si puo' affermare con certezza.

Convenzioni: gli importi nei campi si digitano in KY (virgola o punto), il sistema li salva in centesimi (1.500 KY = 150000). Le pagine admin stanno dietro il middleware `backoffice` (vedi la funzione "Chi puo' entrare nel backoffice").

---

## 0. Come e' fatto il backoffice (da leggere prima)

### Chi puo' entrare nel backoffice (middleware `backoffice`)

**Dove:** tutte le rotte `/admin/*`; menu laterale "Backoffice bancario" in `layouts/portal.blade.php`.

**A cosa serve:** decide chi vede cosa. Tre livelli di persona:
1. **Super admin** (`is_super_admin`): puo' tutto.
2. **Accesso pieno**: permesso `backoffice.full` (es. ruolo "Backoffice Operator"). Vede tutto il menu.
3. **Operatore ristretto**: ha `backoffice.access` ma NON `backoffice.full` (es. ruolo "Gestore Aziende e Prodotti"). Passa solo per le rotte elencate in `EnsureCanAccessBackoffice::ALLOWED_ROUTES_BY_PERMISSION`; ogni altra rotta risponde 403 anche digitando l'URL. Il menu laterale gli mostra solo Aziende, Prodotti e poco altro; il logo porta a `/admin/companies`, non alla Bacheca.

In piu', molte azioni richiedono un permesso specifico controllato nel controller (non solo il middleware): `users.manage` (crea/modifica utente, verifica email, password, contratto OTP/firma assistita, default limiti, limiti proprietario), `accounts.manage` (stato conto, sblocca), `roles.manage` (crea/modifica ruoli). Il super admin passa sempre.

**Attenzione:**
- Il ruolo seeder "Backoffice Operator" ha `users.read` e NON `users.manage` / `accounts.manage` / `roles.manage`: puo' guardare utenti e conti ma non modificarli (ricevera' 403 sul salvataggio). Puo' invece fare molte altre cose che richiedono solo `backoffice.access` (fidi, tetti, KYC, contratto, menu utenti, sospendere aziende): vedi "Incongruenze".
- Il menu laterale non ha una voce "KYC": ci si arriva dalla Bacheca (modulo "Verifiche e conformita") o dal pulsante "KYC" nella scheda azienda.

**Se qualcosa non va:**

| Sintomo | Causa | Rimedio |
|---|---|---|
| 403 su una pagina admin | l'utente non ha `backoffice.access`, oppure e' ristretto e la rotta non e' nell'elenco, oppure manca `users.manage`/`accounts.manage`/`roles.manage` | controllare i ruoli dell'utente in `/admin/users/{id}`, sezione "Ruoli assegnati" |
| 403 con testo "Solo un super admin puo' eliminare definitivamente dati di test." | eliminazione definitiva riservata ai super admin | usare un super admin |

---

## 1. UTENTI

### Elenco utenti

**Dove:** menu **Utenti** → `/admin/users` ("Utenti e profili operativi").

**A cosa serve:** cercare e filtrare tutti gli utenti (persone che fanno login), vedere saldo aggregato e arrivare alla scheda.

**Come si fa:**
1. Apri **Utenti**. In alto 4 contatori: "Risultati filtro", "Attivi", "Superadmin", "Aziende / Privati".
2. Barra filtri: campo "Nome, email, azienda…" (cerca anche nel telefono e nell'etichetta interna), **Tipologia** (Tutti / Aziende / Privati), **Saldo** (Tutti i saldi, + Positivo, 0 Zero, − Negativo, ▲ Vicino max, ▼ Esiguo, ⚡ Neg. ammesso), **Ruolo**, **Stato** (Tutti / Attivi / Disattivi), **Tutti gli agenti**. Pulsanti **Filtra** e **Reset filtri**.
3. Le intestazioni "Utente", e le altre colonne ordinabili si cliccano per ordinare. Selettore "Per pagina": 10 / 25 / 50 / 100.
4. Su ogni riga: **Dettagli** apre la scheda utente.

**Attenzione:**
- Ordine di default: prima i super admin, poi gli attivi, poi per nome.
- "▼ Esiguo" = saldo complessivo fra 0,01 e 9,99 KY (il codice usa `BETWEEN 1 AND 999` centesimi), non "vicino al fido".
- "▲ Vicino max" = almeno un conto dell'utente ha saldo >= 80% del proprio saldo massimo (solo conti con tetto impostato).
- "⚡ Neg. ammesso" filtra sul flag `allow_negative_balance` del conto, che NON e' quello che il motore dei pagamenti usa davvero (vedi "Incongruenze").
- Il filtro "Tipologia" guarda anche i conti posseduti/gestiti, non solo il campo dell'utente: un utente puo' comparire fra i privati e fra le aziende secondo i conti collegati.

---

### Creare un utente

**Dove:** `/admin/users`, in fondo alla pagina riquadro a scomparsa **Crea utente** ("Provisioning"); anche il pulsante **Nuovo utente** in alto. Richiede `users.manage`.

**A cosa serve:** creare a mano un accesso (operatore backoffice, collaboratore di un'azienda, utente di prova).

**Come si fa:**
1. Compila **Nome completo**, **Email**, **Password iniziale** (minimo 8 caratteri), **Telefono**, **Tipologia** (Azienda / Privato), **Azienda**, **Etichetta interna**, **Tipo accesso** (Utente normale / Superadmin).
2. Nella griglia **Ruoli assegnati** spunta almeno un ruolo.
3. Premi **Crea utente**. Messaggio: "Utente creato correttamente."

**Regole / validazioni:** email unica (`unique:users,email`); se Tipologia = Azienda e non e' superadmin, **Azienda e' obbligatoria**; password min 8; nome max 120.

**Effetti collaterali:**
- Se Tipologia = Azienda: l'utente diventa `owner_user_id` del primo conto principale dell'azienda che non ha ancora un proprietario. Se il conto ha gia' un proprietario non cambia nulla.
- NON viene creato nessun conto (a differenza della registrazione pubblica, che crea utente + conto + ruolo `company-manager` / `private-member`).
- NON viene inviata nessuna email di verifica; NON viene scritta nessuna riga di audit log.

**Attenzione:**
- L'utente nasce **con email non verificata**: non passera' il middleware `verified`. Subito dopo apri la sua scheda e premi **Verifica email e attiva**.
- Senza ruoli spuntati (es. `private-member` o `company-manager`) l'utente non avra' i permessi di pagare/incassare.
- Un utente privato creato da qui non ha nessun conto: serve crearlo/collegarlo altrove (da verificare come: nel codice di questa sezione non c'e' un pulsante "Crea conto").
- Il campo **Etichetta interna** ha come suggerimento `backoffice-operator`. Quella stringa **non e' una semplice etichetta**: `User::legacyPermissions()` le associa permessi veri, compreso `backoffice.full`. Scrivere `backoffice-operator` (o `admin`, `owner`, `treasurer`, `company-manager`, che danno `users.manage`/`accounts.manage`) in quel campo concede poteri a prescindere dai ruoli spuntati. Il codice di `storeUser` lascia l'etichetta vuota apposta per questo motivo; non scriverla a mano se non vuoi dare quei poteri.
- Spuntando "Superadmin" si da' accesso illimitato.

**Se qualcosa non va:**

| Sintomo | Causa | Rimedio |
|---|---|---|
| "The email has already been taken" | email gia' presente | cercare l'utente in elenco |
| "The company id field is required" | tipologia Azienda senza azienda scelta | scegliere l'azienda (o spuntare Superadmin se e' un operatore) |
| L'utente non entra / viene rimandato a verifica email | email non verificata | scheda utente → **Verifica email e attiva** |

---

### Scheda utente (anagrafica, conti, movimenti)

**Dove:** `/admin/users/{id}` ("Dettaglio utente"), dal pulsante **Dettagli** in elenco.

**A cosa serve:** vedere tutto di una persona: saldi, contratto, quote, conti collegati, movimenti filtrabili, sessioni, ultimi accessi; modificarla.

**Contenuto (dall'alto):** 4 riquadri saldo (somma dei conti collegati: disponibile, pending, incassato e speso nel periodo); **Profilo utente** (email con copia e **Verifica email e attiva** se non verificata, telefono, "Ruolo interno", tipologia, azienda, "Segnalato da", "Utenti segnalati"); **Contratto di adesione**; **Conto principale** (panoramica); **Programma agenti KNM** (**Rendi agente KNM** / **Approva richiesta**); riquadri quote (**Quota di iscrizione**, **Quota di apertura conto**, **Quota per il codice agente**); **Massimale, disponibilita commerciale e override** (limiti effettivi e default affiancati); **Conti collegati**; **Registro movimenti** (filtro Periodo / Da data / A data, default "anno in corso"); **Cambio password**; **Sessioni attive**; **Modifica utente**.

**Attenzione:** i saldi in alto sommano TUTTI i conti collegati (compresi sottoconti), non solo il principale.

---

### Modificare un utente ("Modifica utente" → Salva modifiche)

**Dove:** scheda utente, riquadro in fondo **Modifica utente** (form con gruppi: Anagrafica, Classificazione, Stato e accessi, Limiti transazionali personalizzati, Conto principale, Ruoli assegnati). Richiede `users.manage`.

**A cosa serve:** cambiare dati, tipologia, azienda collegata, attivo/disattivo, super admin, ruoli, limiti per utente e flag/tetto del conto principale.

**Come si fa:**
1. Modifica i campi: **Nome completo**, **Indirizzo email**, **Telefono**, **Tipologia**, **Azienda collegata**, **Sottoconto gestito (ID)**, **Etichetta interna**, **Stato account** (Attivo — accesso consentito / Disattivo — accesso bloccato), **Super Admin**, **Massimale / fido**, **Limite giornaliero**, **Limite mensile**, **Limite per movimento**, **Saldo massimo (KY)**, **Consenti saldo negativo**, **Ruoli assegnati**.
2. Premi **Salva modifiche**. Se cambi email, disattivi o dai Super Admin compare una finestra di conferma con l'avviso.

**Regole / validazioni:**
- Coerenza dei limiti: **per movimento <= giornaliero <= mensile**. Altrimenti errore tipo "Il limite giornaliero (X KY) non puo' essere inferiore al limite per singola operazione (Y KY)."
- Email unica; se cambia, `email_verified_at` viene azzerato (messaggio: "Email modificata — la verifica e' stata reimpostata.").
- "Azienda collegata" e' nascosta quando Tipologia = Privato.
- "Sottoconto gestito (ID)" e' l'id numerico di un conto (`accounts.id`) che l'utente opera come delegato.

**Effetti collaterali:** i ruoli vengono **sostituiti** (sync) con quelli spuntati; il flag "Consenti saldo negativo" e il "Saldo massimo" si applicano al conto principale. **Nessuna riga di audit log.**

**Attenzione — TRAPPOLA DEI LIMITI (importante):**
- Il salvataggio imposta SEMPRE `transfer_limits_use_defaults = false`. Le intestazioni dicono "lascia vuoto per usare il default admin" e i campi hanno placeholder "Default admin", ma **dopo il primo salvataggio da questa pagina l'utente non segue piu' i default**: un campo vuoto diventa "nessun limite proprio" (e per il massimale/fido significa **0**, cioe' nessun scoperto, anche se il default di sistema era maggiore). Il form si precompila con i valori propri (non con quelli effettivi): per un utente che seguiva i default tutti i campi sono vuoti e vengono salvati vuoti.
- Salvare la scheda anche solo per cambiare il telefono "stacca" quindi l'utente dai default. Conseguenza pratica: non c'e' modo, da UI, di tornare a "segue i default".
- La casella "Consenti saldo negativo" viene riscritta a ogni salvataggio (se non spuntata → `false`).
- Il campo "Massimale / fido" dell'utente e' ignorato dal motore se il conto ha un fido attivo > 0 (vedi sezione Fidi).
- Disattivare un utente blocca il login (`Auth::attempt` con `is_active = true`) ma **non chiude le sessioni gia' aperte** (non c'e' un controllo `is_active` nei middleware): dopo aver disattivato, premi anche **Termina tutte le sessioni** (da verificare per i token API/OAuth gia' emessi).

**Se qualcosa non va:**

| Sintomo | Causa | Rimedio |
|---|---|---|
| 403 al salvataggio | manca `users.manage` | usare un super admin o aggiungere il permesso al ruolo |
| Errore "Il limite ... non puo' essere inferiore al limite ..." | ordine limiti violato | rispettare per movimento <= giornaliero <= mensile |
| Dopo il salvataggio l'utente non puo' piu' scendere sotto zero | massimale/fido lasciato vuoto → 0 | inserire il valore, oppure impostare il fido dalla scheda azienda |
| Ho tolto il Super Admin a me stesso/ad altri senza volerlo | la casella "Super Admin" deselezionata → `false` | ricontrollare prima di salvare (la conferma compare solo quando la si SPUNTA, non quando la si toglie) |

---

### Verifica email e attiva (singolo utente)

**Dove:** scheda utente, riquadro Profilo, accanto all'email (pulsante **Verifica email e attiva**, visibile solo se non verificata/non attivo). Richiede `users.manage`.

**A cosa serve:** sbloccare chi non riceve la mail di verifica.

**Come si fa:** premi il pulsante e conferma "Verificare manualmente l'email e attivare questo utente?".

**Effetti:** imposta `email_verified_at = ora` (se non c'era) e `is_active = true`; scrive audit `admin.verify_email`. Messaggio: "Email di … verificata e account attivato."

**Attenzione:** riattiva anche chi era stato **disattivato di proposito**: se l'utente e' non verificato E disattivato, questo pulsante lo riattiva. Se e' gia' verificato e attivo risponde "Utente gia' verificato e attivo."

---

### Verifica e attiva tutti gli utenti non verificati

**Dove:** `/admin/users`, pulsante **Verifica e attiva tutti gli utenti non verificati** sopra la tabella. Richiede `users.manage`.

**A cosa serve:** sanare in blocco gli utenti importati/creati senza verifica.

**Come si fa:** premi il pulsante e conferma. Messaggio: "N utenti verificati e attivati." oppure "Nessun utente da verificare: erano gia' tutti verificati."

**Attenzione:** agisce su **tutti** gli utenti con `email_verified_at` nullo in tutto il database (non solo su quelli filtrati a video) e li **forza anche a `is_active = true`**, inclusi quelli disattivati intenzionalmente. Un audit log per utente (`admin.verify_email_bulk`). Usarlo con cautela in produzione.

---

### Cambio password di un utente

**Dove:** scheda utente, riquadro **Cambio password** (Sicurezza). Richiede `users.manage`.

**Come si fa:** inserisci **Nuova password** e **Conferma password** (min 8, devono coincidere), premi **Aggiorna password**, conferma.

**Effetti:** scrive la nuova password; audit `admin.change_password`. Non invia email all'utente e non chiude le sessioni aperte.

**Se qualcosa non va:** errore "The new password field confirmation does not match" → le due password differiscono. Per forzare l'uscita dell'utente usa anche **Termina tutte le sessioni**.

---

### Sessioni attive (termina una / tutte)

**Dove:** scheda utente, riquadro **Sessioni attive**; sotto, ultimi accessi (ultimi 20 login).

**Come si fa:** accanto a ogni sessione il pulsante di terminazione ("Terminare questa sessione?"); in testa **Termina tutte le sessioni** ("Terminare TUTTE le sessioni attive di …?").

**Effetti:** cancella le righe dalla tabella `sessions` (richiede driver sessione `database`). Audit `admin.user.session.terminate` / `admin.user.sessions.terminate-all`. Messaggio "Sessione non trovata o gia' scaduta." se era gia' sparita.

**Attenzione:** questa azione richiede solo `backoffice.access` (non `users.manage`). Se in produzione la sessione e' su Redis (come da CLAUDE.md) la tabella `sessions` non e' quella in uso: da verificare per il vostro server cPanel (nel setup condiviso e' probabile `database`).

---

### Contratto di adesione di un utente: rimanda il codice di firma

**Dove:** scheda utente, riquadro "Contratto di adesione" (compare i pulsanti solo se **Non firmato**): **Rimanda il codice di firma**. Richiede `users.manage`.

**A cosa serve:** chi non riceve l'OTP di firma non entra nel portale. Questo manda un nuovo codice senza toccare l'indirizzo.

**Come si fa:**
1. Apri la scheda. Il riquadro dice "Non firmato" e "conto bloccato alla firma"; sotto: "Ha un codice valido fino alle HH:MM" oppure "Nessun codice valido in questo momento."
2. Premi **Rimanda il codice di firma**.

**Effetti:** genera un OTP a 6 cifre valido **15 minuti** (`ContractController::OTP_MINUTI`), lo salva sull'utente e manda `ContractOtpNotification`; audit `admin.contract_otp_resent`. Messaggio: "Codice di firma inviato di nuovo a …".

**Se qualcosa non va:**

| Sintomo | Causa | Rimedio |
|---|---|---|
| "Questo utente ha gia' firmato: non c'e' nessun codice da mandare." | contratto gia' firmato e nessuna rifirma richiesta | niente da fare |
| "Invio fallito verso … L'errore e' nel log (contract.otp_mail_failed): quasi sempre e' l'indirizzo, o l'SMTP." | email errata o SMTP in errore | correggere l'email nella "Modifica utente", controllare SMTP, leggere `storage/logs`; come ultima spiaggia usare la firma assistita |

---

### Contratto di adesione di un utente: firma assistita ("ultima spiaggia")

**Dove:** scheda utente, dentro "Contratto di adesione", sezione a scomparsa **Firma assistita (ultima spiaggia)**. Richiede `users.manage`.

**A cosa serve:** registrare la firma al posto dell'utente (es. firma raccolta per telefono).

**Come si fa:**
1. Apri "Firma assistita (ultima spiaggia)".
2. Scrivi il **Motivo (resta nel registro)**: obbligatorio, **min 10, max 500 caratteri** (errori: "Scrivi perche' stai firmando al posto dell'utente." / "Il motivo deve essere almeno di 10 caratteri: servira' a chi legge il registro fra un anno.").
3. Premi **Registra firma assistita** e conferma.

**Effetti:** crea una riga in `contract_signatures` con la versione in vigore e lo snapshot del testo; il campo `user_agent` dice "Firma assistita in back-office da <email admin> (utente #id)" (cosi' si distingue da una firma vera); azzera OTP e rinvio; audit `admin.contract_signed_assisted` con il motivo. Messaggio: "Firma assistita registrata per … (versione N)."

**Attenzione:** se l'utente ha gia' firmato la versione in vigore risponde "Questo utente ha gia' firmato la versione in vigore." Il contratto riguarda solo utenti con azienda (i privati non sono bloccati dalla firma).

---

## 2. AZIENDE

### Elenco aziende (directory admin)

**Dove:** menu **Aziende** → `/admin/companies` ("Aziende del circuito").

**A cosa serve:** vedere tutte le aziende, il loro stato, KYC, % Kmoney, e agire in blocco.

**Come si fa:**
1. Filtri: **Cerca** (nome, email, P.IVA, settore), **Piano**, **Stato** (Tutti / Attive / Non attive / Sospese), **KYC** (Approvato / In attesa / In revisione / Rifiutato), **Settore**; pulsanti **Filtra** / **Reset**.
2. La tabella mostra: Azienda, Piano, Stato (Attiva / Non attiva / Sospesa), KYC, Settore, "% Kmoney e stato conto" (con badge "⚡ Sottozero" se saldo < 0), Prodotti, Annunci, Utenti, Azioni.
3. Azioni di riga: **Link NFC** (copia il link di pagamento statico), **Attiva** (se non attiva e non sospesa) o **Disattiva** (se attiva), link alla scheda.

**Attenzione:** 80 aziende per pagina. Il badge di stato: "Sospesa" prevale su tutto (anche se `status` e' active). Per un'azienda sospesa NON compare nessun pulsante Attiva/Disattiva in riga: si agisce dalla scheda.

---

### Scheda azienda (panoramica)

**Dove:** `/admin/companies/{id}` dal link in elenco.

**Contenuto:** riquadri "Stato nel circuito", "Piano abbonamento", "Assegna broker", "Settore azienda", "Dati azienda" (con pulsanti **KYC** e **Conto** e il download Estratto conto), "Indirizzo (mappa directory)", "Link NFC statico (esercente)", "Utenti associati", "Limite di credito (Fido)", "Ultimi movimenti", "Limiti conto — regole commerciali" (tetto), "% Kmoney accettata", "Integrazione e-commerce (plugin WooCommerce)", "Metodi di pagamento EUR", stato account (sospendi), "Zona pericolosa" (solo super admin).

**Attenzione:** l'azienda ha un conto principale: i riquadri fido/tetto/estratto compaiono solo se esiste un conto principale **attivo** senza padre; altrimenti dicono "Nessun conto principale trovato per questa azienda." / "Nessun conto attivo per questa azienda." e la funzione fido restituisce 404 con "Nessun conto principale attivo per questa azienda."

---

### Attiva / Disattiva azienda

**Dove:** scheda azienda, riquadro **Stato nel circuito** (pulsanti **Disattiva** / **Attiva nel circuito**); elenco aziende (pulsanti **Attiva** / **Disattiva**); azione in blocco.

**A cosa serve:** controllare se l'azienda e' operativa nel circuito (`companies.status`: `active` / `pending`).

**Come si fa:** premi il pulsante (per Disattiva compare "Disattivare NomeAzienda?"). Messaggi: "Azienda X attivata nel circuito." / "Azienda X disattivata."

**Effetti:** **Disattiva** porta `status` a `pending`; **Attiva** porta `status` a `active` e, alla prima attivazione, imposta `approved_at`. Audit `admin.company.activate` / `admin.company.deactivate`.

**Attenzione:**
- **Disattivare ha effetto sul denaro:** il motore dei pagamenti (`assertAccountsOperational`) rifiuta qualsiasi trasferimento da/verso un conto aziendale la cui azienda non e' `active` ("L'azienda mittente non e' attiva nel circuito." / "L'azienda destinataria non e' attiva nel circuito."). E' lo strumento forte per congelare tutto, a differenza della sospensione (vedi sotto).
- Il pulsante singolo **Attiva nel circuito NON toglie la sospensione** (`suspended_at` resta). L'azione in blocco "Attiva", invece, la toglie. Se un'azienda e' sospesa, nella scheda compare **Attiva nel circuito** (perche' "non attiva") ma serve **Rimuovi sospensione**.
- L'approvazione KYC porta `status` a `active` da sola.

---

### Sospendere / riattivare un'azienda (decisione: sospendere congela il COMMERCIO, non l'accesso)

**Dove:** scheda azienda, riquadro in basso "🟢 Stato account" / "🔴 Account sospeso": campo **Motivo sospensione (opzionale)** + **Sospendi account**; per togliere: **Rimuovi sospensione** (anche nel riquadro "Stato nel circuito").

**A cosa serve:** fermare il commercio di un'azienda (frodi, KYC scaduto…) senza toglierle l'accesso ai suoi conti.

**Come si fa:**
1. Scrivi eventualmente il motivo (max 500 caratteri), premi **Sospendi account**, conferma.
2. Per riattivare: **Rimuovi sospensione**, conferma "Riattivare questa azienda?".

**Effetti reali (dal codice):** imposta `companies.suspended_at` e `suspension_reason`; audit `admin.company.suspend` / `admin.company.unsuspend`. La sospensione e' letta da: catalogo shop (`Listing::scopeActive`: i prodotti dell'azienda sospesa spariscono dal catalogo senza cambiare il loro stato), carrello (`CartService`), acquisto (`OrderService::place`, sia venditore sia compratore sospesi), schermata di consenso OAuth "Accedi con KMoney" (`not.suspended`). Gli ordini gia' aperti restano vivi. Annuncia anche il cambio di stato commerciale alle app collegate.

**Attenzione:**
- **Non ferma i trasferimenti KY generici** (invio diretto, QR, mandati): "un'azienda sospesa puo' ancora incassare un pagamento QR" (confine lasciato fuori di proposito). Per bloccare anche quelli usa **Disattiva** (stato non attivo) o sospendi il **conto** (`status = suspended`, vedi "Scheda conto").
- **Non disconnette nessuno e non blocca il login.** Il testo del pulsante dice "Gli utenti verranno disconnessi" e il paragrafo "per bloccare l'accesso al portale a tutti gli utenti associati": **sono testi vecchi e non corrispondono alla decisione ne' al codice** (il middleware `not.suspended` e' montato solo sulle rotte OAuth).
- **BUG PROBABILE:** `suspendCompany` e `unsuspendCompany` terminano con `redirect()->route('admin.company.show', …)`, ma la rotta si chiama `admin.companies.show`; nel file delle rotte non esiste `admin.company.show`. La modifica viene salvata ma subito dopo e' molto probabile un errore 500 (`RouteNotFoundException`) invece del messaggio "Azienda sospesa." Da verificare provando su una azienda di test; se e' cosi', ricaricare la scheda: la sospensione risultera' comunque applicata. Il pulsante in blocco "Sospendi" non ha questo problema.
- Non esiste nessuna notifica all'azienda quando viene sospesa.

**Se qualcosa non va:**

| Sintomo | Causa | Rimedio |
|---|---|---|
| Pagina di errore 500 dopo "Sospendi account" / "Rimuovi sospensione" | redirect verso rotta inesistente `admin.company.show` | ricaricare `/admin/companies/{id}`: l'azione e' stata eseguita; segnalare allo sviluppo il nome della rotta |
| L'azienda sospesa riesce ancora a incassare dal QR | la sospensione non tocca il motore KY (decisione documentata) | usare Disattiva o sospendere il conto |
| Dopo "Attiva nel circuito" l'azienda risulta ancora sospesa | il pulsante singolo non toglie `suspended_at` | usare **Rimuovi sospensione** |

---

### Azioni in blocco sulle aziende

**Dove:** `/admin/companies`, barra sopra la tabella (select azione + "N selezionate" + **Applica a selezionate** / **Applica a tutte le filtrate**). Azioni: **Attiva**, **Disattiva**, **Sospendi**, **Cambia piano…** (con select piano: elenco piani o "Nessun piano").

**Come si fa:**
1. Spunta le caselle (o quella dell'intestazione per tutte le righe visibili) e scegli l'azione, poi **Applica a selezionate** (conferma "Azione N aziende selezionate?").
2. Oppure applica a **tutte le aziende che rispettano i filtri correnti** con **Applica a tutte le filtrate** ("Operazione potenzialmente estesa").

**Effetti per azione:** Attiva → `status = active`, toglie `suspended_at` e motivo, imposta `approved_at` se vuoto; Disattiva → `status = pending`; Sospendi → `suspended_at = ora` (motivo vuoto); Cambia piano → `plan_id`. Tocca solo le aziende a cui serve (es. "Nessuna azienda da attivare: erano gia' tutte attive."). Un audit log per azienda con `bulk = true`. Eseguito in transazione.

**Attenzione:** "Applica a tutte le filtrate" agisce su **tutte** le pagine dei risultati (non solo gli 80 a video) e, **senza alcun filtro, su tutte le aziende del circuito**. Errori: "Nessuna azienda selezionata.", "Seleziona un piano da applicare.", "Piano non valido."

---

### Assegnare un broker a un'azienda

**Dove:** scheda azienda, riquadro **Assegna broker**: select **Operatore broker** + **Salva assegnazione**.

**Come si fa:** scegli un nome ("— Nessun broker assegnato —" per togliere) e salva. Messaggi: "Broker assegnato correttamente a X." / "Broker rimosso da X."

**Regole:** l'elenco mostra solo utenti con `role = broker` oppure super admin (etichette [Broker] / [Admin]). Il broker vede poi l'azienda nel pannello `/broker`.

---

### Indirizzo dell'azienda (mappa directory)

**Dove:** scheda azienda, riquadro **Indirizzo (mappa directory)**: campi **Citta / zona** (max 100), **Indirizzo** (max 255), pulsante **Salva indirizzo**.

**Effetti:** salva e geocodifica l'indirizzo (stessa logica del profilo); sotto il form compare "✓ Posizionato sulla mappa" oppure "⚠ Indirizzo non trovato sulla mappa". Audit `admin.company.address_updated`. Utile per le aziende che non compaiono sulla Mappa di `/aziende`.

**Se non va:** "⚠ Indirizzo non trovato" → scrivere via e numero civico piu' completi (es. "Via Roma 10") e citta' corretta.

---

### Settore dell'azienda

**Dove:** scheda azienda, riquadro **Settore azienda**: select + **Salva settore**. L'elenco e' gestito in **Settori** (`/admin/settori`).

**Regole:** valore ammesso solo se fra i settori attivi (o vuoto "— Nessun settore —"). Se il settore salvato non e' piu' attivo compare "(non piu' attivo)". Audit `admin.company.sector_updated`.

**Attenzione:** questa rotta (`admin.companies.sector`) **non e' nell'elenco delle rotte consentite al ruolo ristretto** "Gestore Aziende e Prodotti": quell'operatore vede il riquadro ma ottiene 403 al salvataggio (vedi "Incongruenze").

---

### Piano di abbonamento dell'azienda

**Dove:** scheda azienda, riquadro **Piano abbonamento**: select + **Salva piano** (voce "— Nessun piano —"). Oppure azione in blocco "Cambia piano…".

**Effetti:** imposta `companies.plan_id`; audit `admin.company.plan_updated`. Messaggio "Piano abbonamento aggiornato."

**Attenzione:** cambia solo il piano assegnato: non addebita nulla e non registra pagamenti (i pagamenti piano sono in "Piani di abbonamento"). I piani disattivati compaiono con "(disattivo)". Ordine e caratteristiche dei piani: `/admin/piani`.

---

### % Kmoney accettata (badge directory)

**Dove:** scheda azienda, riquadro **% Kmoney accettata (badge directory)**: select **Percentuale dichiarata (0 / 25 / 50 / 75 / 100)** + **Salva %** ("— Non dichiarata —" per togliere).

**Effetti:** imposta `accepted_ky_percentage`. Il badge in directory mostra automaticamente la migliore fra la % dichiarata e la migliore % (25–100) dei prodotti attivi. Audit `admin.company.ky_percentage_updated`.

**Attenzione:** se il saldo del conto e' negativo il badge vale sempre 100% e l'azienda non puo' cambiarlo (riquadro giallo "⚡ Saldo sotto zero"). Il testo del riquadro "Limiti conto" parla ancora di "0%, 25%, 50%, 75%, 100%", ma nello shop il 0% e' stato tolto il 12/08 (le % consentite per le vendite sono 25/50/75/100, o solo 100 in debito): la % dichiarata puo' comunque essere 0.

---

### Tetto massimo del conto azienda (saldo massimo)

**Dove:** scheda azienda, riquadro "Limiti conto — regole commerciali": campo **Tetto massimo conto (KY)** + **Aggiorna tetto** (vuoto = nessun tetto). La stessa cosa esiste nella scheda conto come **Saldo massimo conto (KY)**.

**A cosa serve:** quando il saldo raggiunge il tetto, l'azienda entra in modalita' "solo acquisto" (non puo' vendere nello shop, neanche al 100% KY).

**Effetti:** salva `accounts.max_balance` sul conto principale; la variazione del tetto avvisa le app collegate (stato commerciale). Messaggio "Tetto massimo impostato a X KY per Azienda" o "…nessun tetto". Nessun audit log su questa rotta.

**Regole commerciali mostrate nel riquadro:** "Tetto raggiunto: l'azienda puo' solo acquistare"; "Saldo negativo: l'azienda puo' vendere solo al 100% KY finche' il saldo torna positivo"; saldo positivo: libera scelta del mix.

---

### Eliminazione definitiva (dati di test) di un'azienda o di un conto privato

**Dove:** scheda azienda → "⚠️ Zona pericolosa" → **Elimina definitivamente (dati di test)**; scheda conto (solo conti privati, senza azienda e non di sistema) → stesso riquadro. Visibile solo ai super admin. URL: `/admin/companies/{id}/purge-test`, `/admin/accounts/{id}/purge-test`.

**A cosa serve:** cancellare fisicamente account, utenti, movimenti e record collegati di prova, ricalcolando i saldi delle controparti reali.

**Come si fa:**
1. Apri la pagina "Eliminazione definitiva": legge CONTI, UTENTI, MOVIMENTI (incl. controparti), SALDO ATTUALE.
2. Se compare "🛑 Soldi reali rilevati" (acquisti KYCard completati o rimborsati) l'operazione e' bloccata: spunta "Forza comunque la cancellazione nonostante i pagamenti reali rilevati" solo se sei certo.
3. Digita **esattamente** il nome mostrato (azienda, o nome utente / numero conto) nel campo: il pulsante **Elimina definitivamente** si abilita solo quando coincide. Conferma l'ultimo avviso.

**Effetti:** transazione unica; ogni movimento eliminato ripristina il saldo di ENTRAMBI i conti coinvolti (anche controparti reali); resta una sola riga di audit log. Il conto di sistema non viene mai incluso; i super admin non vengono eliminati.

**Attenzione:** irreversibile. Per un conto aziendale dalla scheda conto: "Conto aziendale: elimina l'intera azienda dalla sua pagina." (422). Errori: "Conferma non corrispondente: digita esattamente il nome mostrato per procedere." (422); "Cancellazione annullata: <dettaglio>" se la transazione fallisce.

---

## 3. CONTI

### Elenco conti

**Dove:** menu **Conti** → `/admin/accounts` ("Conti e sottoconti").

**A cosa serve:** panoramica di tutti i conti e dello stato del circuito.

**Contenuto:** riquadri "Conti nel circuito", "Saldo netto circolante" (con "Circuito in equilibrio" / "Sbilanciato" e link **Verifica integrita'**), "Saldo positivo (filtro)", "Saldo negativo (filtro)", "Fidi in uso (circuito)" (somma dei saldi negativi), "Aziende / Privati". Filtri: ricerca per nome/numero/azienda, **Stato** (Attivi/Sospesi), **Profilo** (Aziende/Privati), **Saldo** (Positivo, Negativo, Zero esatto, Con massimale attivo, "Vicino al limite minimo (>80% fido usato)", "Vicino al tetto massimo (>80% tetto)", "Sopra il tetto massimo"). Il pulsante **Dettagli** apre la scheda conto.

---

### Scheda conto: stato e limiti del conto

**Dove:** `/admin/accounts/{id}` ("Dettaglio conto"), riquadro **Stato e limiti conto** ("Governance"). Richiede `accounts.manage` per salvare.

**A cosa serve:** sospendere/riattivare il conto, impostare saldo massimo e limiti di spesa sul conto.

**Come si fa:** campi **Stato** (Attivo / Sospeso), **Saldo massimo conto (KY)**, **Limite singolo conto (KY)** (`spending_limit`), **Limite giornaliero conto (KY)** (`daily_outgoing_limit`), **Saldo negativo conto** (Non consentito / Consentito) → **Salva impostazioni**. Messaggio "Conto aggiornato correttamente."

**Regole:** limite singolo e giornaliero min 0,01; limite singolo <= giornaliero (stesso errore "Il limite per singola operazione … non puo' essere inferiore …"). Audit `admin.account.updated` con tutti i valori.

**Effetti:** se il conto e' un sottoconto, lo stato attivo/sospeso viene propagato ai gestori delegati (`is_active` degli utenti gestori). Un conto `suspended` e' rifiutato dal motore per ogni movimento in entrata e uscita ("Entrambi i conti devono essere attivi per procedere.").

**Attenzione:**
- Il limite giornaliero effettivo nel motore e' la prima cosa trovata fra: limite giornaliero dell'UTENTE che opera → `accounts.daily_outgoing_limit` → limite giornaliero della riga fido. Il tetto deciso da Laura (privati 5.000 KY, aziende 25.000 KY) vive su `accounts.daily_outgoing_limit`; vale solo se l'utente che opera non ha un proprio limite giornaliero (che tipicamente e' vuoto o congelato).
- Il suggerimento "Default 500 KY per i nuovi conti" e' coerente con il codice (`Account::creating` mette 50000 centesimi), ma non con il tetto 5.000/25.000 scelto: la cifra mostrata nel campo e' quella reale del conto.
- Il flag **Saldo negativo conto** non e' letto dal motore dei pagamenti (vedi "Incongruenze").
- Il limite singolo di fallback, quando nessuno e' impostato, e' 2.000 KY (200000 centesimi, da `default_per_movement_limit` o codice).

---

### Massimale e disponibilita' commerciale dell'intestatario (dalla scheda conto)

**Dove:** scheda conto, riquadro **Credito e limiti del conto** ("Massimale proprietario"): campi **Massimale / fido (KY)** e **Disponibilita commerciale (KY)** → pulsante **Salva massimale e disponibilita commerciale**. Richiede `users.manage`.

**A cosa serve:** impostare lo scoperto (`users.negative_balance_limit`) e la "capacita' per operazione" (`circuit_capacity_limit`) del PROPRIETARIO del conto, senza passare dalla scheda utente.

**Come si fa:** inserisci i valori (vuoto = nessun limite proprio) e salva. Il messaggio dice sempre il massimale che vale DAVVERO: "Massimale e disponibilita commerciale aggiornati. Massimale effettivo del conto: X KY." con eventuali avvisi ("Vale il fido attivo di … piu' alto del limite dell'intestatario: per abbassarlo davvero intervieni sul fido dell'azienda." / 'Attenzione: sul conto "Saldo negativo" e' su "Non consentito", quindi il massimale non e' utilizzabile.').

**Effetti:** tocca solo due colonne dell'utente; non cambia `transfer_limits_use_defaults`. Audit `admin.account.owner_limits_updated` con valori prima/dopo. Se il conto non ha proprietario: "Questo conto non ha un utente proprietario: collega prima l'intestatario."

**Attenzione:** vedi la guida successiva sul "massimale effettivo". La "Disponibilita commerciale" qui impostata e' nel motore un tetto per SINGOLA operazione (errore "supera la capacita' massima per operazione del circuito"), non un valore di beni/servizi: non aumenta il saldo.

---

### Massimale effettivo e come impostare uno scoperto di 1.500 KY su un conto con fido attivo da 10.000

**Dove:** scheda conto (`/admin/accounts/{id}`): in alto "Saldo attuale", "Saldo disponibile" (= saldo + massimale), "Massimale"; riquadro "Credito e limiti del conto" con il riquadro **"Massimale effettivo: X"** e le etichette "fido attivo …", "limite intestatario …", "+ quote pagate in KY …". Scheda azienda: riquadro **Limite di credito (Fido)**.

**Le tre fonti dello scoperto (da `Account::massimale()` e `TransferBookingService::assertTransferWithinLimits`):**
1. **Fido attivo del conto**: riga attiva in `credit_limits` (ultima per id). Si imposta dalla scheda azienda (**Fido circuito**) o approvando una richiesta fido.
2. **Limite dell'intestatario**: `users.negative_balance_limit` (se l'utente segue i default: il default di sistema). Si imposta dalla scheda conto, dalla scheda utente o in "Limiti".
3. **Quote di iscrizione pagate in KY** (privati, codice agente, apertura conto): si SOMMANO sopra, solo per chi le ha pagate in KY. Il fido aggiuntivo vive finche' vive la quota.

**Cosa conta davvero nel motore (importante):**
- Se il conto ha un **fido attivo > 0**: il limite di scoperto e' **fido + quote**; il limite dell'intestatario viene **ignorato** (lo conferma anche il suggerimento nella scheda utente: "Ignorato se il conto ha gia' un Fido circuito attivo").
- Se **non c'e' fido attivo (o e' 0)**: vale il limite dell'intestatario (+ quote).
- La **scheda conto**, invece, calcola "Massimale effettivo" come `max(fido attivo, limite intestatario) + quote`. Quindi se il limite intestatario e' piu' alto del fido, la pagina mostra il valore piu' alto ma il motore applica il fido (vedi "Incongruenze").

**Procedura: portare lo scoperto a 1.500 KY quando c'e' un fido attivo da 10.000 (conto di un'AZIENDA):**
1. Menu **Aziende** → apri l'azienda → riquadro **Limite di credito (Fido)** (mostra "Fido circuito 10.000,00").
2. Nel campo **Fido circuito (KY) \*** scrivi `1500`. Controlla **Limite giornaliero (KY)** e **Limite per movimento (KY)** (precompilati con i valori della riga attiva: se erano vuoti restano vuoti).
3. Premi **Aggiorna limite**. Il sistema disattiva la riga da 10.000 e ne crea una nuova da 1.500 (messaggio "Limite di credito aggiornato per X.").
4. Apri la scheda conto (**Conto** dalla scheda azienda) e verifica **"Massimale effettivo: 1.500,00 KY"**. Se vedi un numero piu' alto: l'etichetta "limite intestatario" e' piu' alta del fido; riporta anche **Massimale / fido (KY)** a 1500 (o vuoto) e premi **Salva massimale e disponibilita commerciale**.
5. Se il conto e' in quote KY (etichetta "+ quote pagate in KY"), quelle si aggiungono e non si possono togliere da qui.

**Alternativa (azzerare il fido e usare solo il limite dell'intestatario):** in **Fido circuito** scrivi `0` → **Aggiorna limite** (e' ammesso, `min 0`): non c'e' piu' un fido attivo > 0 e il motore usa il limite dell'intestatario. Poi, nella scheda conto, **Massimale / fido (KY)** = `1500`.

**Se il conto e' di un PRIVATO (senza azienda):** non esiste nessun pulsante per abbassare un fido attivo. La rotta "Fido circuito" esiste solo per le aziende e l'approvazione di una richiesta fido e' **additiva** (somma). Nella scheda conto il testo dice di "revocare la concessione in richieste fido", ma in quella pagina **non c'e' nessun comando di revoca**. Rimedio possibile: SQL su phpMyAdmin (in produzione non si lancia artisan), per esempio `UPDATE credit_limits SET credit_limit = 150000 WHERE account_id = <ID> AND status = 'active';` (150000 = 1.500 KY in centesimi). **Da verificare** prima su un conto di test e dopo aver fatto un backup; poi ricontrollare "Massimale effettivo" nella scheda conto.

**Caso "due fonti" (es. Paolo Mercorelli):** conto senza riga in `credit_limits` che scende sotto zero grazie a `users.negative_balance_limit`. Per cambiargli lo scoperto basta **Massimale / fido (KY)** nella scheda conto (o scheda utente). Se in seguito qualcuno gli concede un fido da richiesta/azienda, quel fido prevale nel motore e l'importo dell'utente smette di contare.

**Attenzione:** nel motore i limiti guardano l'utente che OPERA il pagamento (`$initiator->effectiveTransferLimits()`), non il proprietario del conto: per un conto con piu' operatori il limite dell'intestatario modificato qui conta solo se e' lui a pagare (da verificare con un test su un conto con delegati). I super admin che pagano non hanno limiti.

**Se qualcosa non va (messaggi che vede l'utente):**

| Messaggio | Significato | Rimedio |
|---|---|---|
| "Il pagamento supera il fido disponibile. Fido concesso: X KY — Disponibile ora: Y KY…" | scoperto del fido esaurito | alzare il fido (scheda azienda) |
| "Il pagamento porterebbe il saldo oltre il limite di scoperto consentito (X KY)…" | senza fido: scoperto = limite intestatario | alzare "Massimale / fido" |
| "Il pagamento di X KY supera il limite massimo per singola operazione (Y KY)…" | limite per movimento (default 2.000 KY) | alzare il limite per movimento sul conto/utente |
| "Hai raggiunto il limite giornaliero di uscita (X KY)…" | tetto giornaliero | alzare `daily_outgoing_limit` |
| "…supera la capacita' massima per operazione del circuito (X KY)." | "Disponibilita commerciale" impostata troppo bassa | alzarla o svuotarla |

---

### Sbloccare un conto (blocco anti-frode)

**Dove:** scheda conto: se compare il badge "🔒 Bloccato anti-frode fino gg/mm hh:mm", sotto "Stato e limiti conto" c'e' il riquadro rosso **"Conto bloccato automaticamente"** con **Sblocca manualmente**. Richiede `accounts.manage`.

**A cosa serve:** il motore blocca un conto per 30 minuti dopo piu' di 3 tentativi falliti in 5 minuti (`locked_until`). Il pulsante lo toglie subito.

**Come si fa:** **Sblocca manualmente** → conferma "Sbloccare il conto? L'utente potra' effettuare pagamenti immediatamente." Messaggio "Conto sbloccato correttamente." Audit `admin.account.unlocked`.

**Se qualcosa non va:** l'utente vede "Il conto e' temporaneamente bloccato per sicurezza fino alle HH:MM. Contatta l'assistenza se ritieni sia un errore." → verificare nei movimenti/audit i tentativi falliti prima di sbloccare.

---

### Estratto conto di un conto (download admin)

**Dove:** scheda **azienda** → riquadro "Dati azienda" → **Estratto conto** (la scheda conto non ha questo blocco; la rotta e' `/admin/accounts/{id}/statement`).

**Come si fa:** scegli il **Periodo** (Mese corrente, Mese scorso, Trimestre corrente, Trimestre scorso, Anno in corso, Anno precedente, Ultimi 12 mesi) e premi **PDF**, **CSV** oppure **Prima nota**.

**Attenzione:** per i conti dei privati non c'e' pulsante in UI (si puo' solo costruire l'URL a mano). Intervalli personalizzati / mese specifico esistono nella pagina del portale utente, non in questo blocco.

---

## 4. FIDI E LIMITI

### Fido circuito dell'azienda (Limite di credito)

**Dove:** scheda azienda → riquadro **Limite di credito (Fido)** (rotta `admin.companies.credit-limit`). Solo con conto principale attivo. Basta `backoffice.access` (non `users.manage`), ma non e' nell'elenco del ruolo ristretto.

**A cosa serve:** concedere o cambiare il fido (scoperto) del conto aziendale e, volendo, i limiti giornaliero e per movimento legati alla riga fido.

**Come si fa:**
1. Imposta **Fido circuito (KY) \*** (obbligatorio, >= 0), **Limite giornaliero (KY)** e **Limite per movimento (KY)** (facoltativi).
2. Premi **Imposta limite** (se non c'e' fido) o **Aggiorna limite** (se c'e').

**Regole:** limite per movimento <= giornaliero (errore standard). I riquadri sopra mostrano il fido attivo ("Fido circuito", "Limite giornaliero", "Limite singolo", "Impostato il …"). Senza fido: "Nessun limite impostato. Il conto opera con le soglie di default del circuito."

**Effetti:** tutte le righe attive del conto diventano `inactive` e ne viene creata una nuova `active` con `approved_at = ora`: **sostituisce**, non somma. Nessun audit log e nessuna notifica all'azienda (diversamente dall'approvazione di una richiesta).

**Attenzione:** impostare `0` crea comunque una riga attiva a 0 (vale come "nessun fido": il motore passa al limite dell'intestatario). Per abbassare il fido basta rimettere un numero piu' basso: la riga non e' modificata, ne viene creata una nuova (storico conservato).

---

### Richieste di fido (approva / rifiuta)

**Dove:** menu **Richieste Fido** → `/admin/richieste-fido`. Sezioni "Richieste in attesa" e "Ultime richieste evase".

**A cosa serve:** gestire le richieste di aumento fido fatte dagli utenti dal portale.

**Come si fa (approvare):**
1. Leggi importo richiesto, saldo, "Fido attuale" e l'anteprima "Se approvi X KY → totale Y KY".
2. Nel riquadro verde **Approva**: **Importo aggiuntivo (KY)** (precompilato con l'importo richiesto, min 0,01), **Limite giorn. (facolt.)**, **Nota per l'azienda (facolt.)**. Premi **✅ Approva fido**.
3. Messaggio "Fido approvato e attivato sul conto."

**Come si fa (rifiutare):** nel riquadro rosso scrivi la **Motivazione (obbligatoria)** (max 500) e premi **❌ Rifiuta richiesta** (conferma). Messaggio "Richiesta fido rifiutata."

**Effetti:** l'approvazione e' ADDITIVA: nuovo fido = `massimale()` attuale + importo approvato; le righe attive precedenti vengono disattivate e se ne crea una nuova col totale. Notifica `CreditLimitApproved` / `CreditLimitRejected` al proprietario del conto. Audit `admin.credit_limit.approve` / `.reject`. Errore "Richiesta non piu' in stato pending." (422) se gia' evasa.

**Attenzione:**
- Nel form non c'e' il campo "limite per movimento": la nuova riga lo lascia vuoto; il limite giornaliero e per movimento della riga precedente **non vengono ricopiati** (se c'erano, si perdono).
- "Fido attuale" e' `massimale()`, che include limite intestatario e quote KY: il totale scritto nel nuovo fido puo' quindi contenere gia' il limite dell'intestatario e le quote; poiche' le quote il motore le somma di nuovo, per chi ha pagato quote in KY sono contate due volte (da verificare con un caso reale).
- Non esiste nessuna azione di "revoca" del fido da questa pagina.

---

### Limiti di default (`/admin/limits`) e la trappola dei default che congelano

**Dove:** menu **Limiti** (sottovoce **Default**) → `/admin/limits`. Riquadri: "Override utenti", "Massimale / fido default", "Limite mensile default", "Valori effettivi di default", **Aggiorna valori di default**. Salvare richiede `users.manage`.

**A cosa serve:** impostare i valori che si applicano agli utenti che "seguono i default", piu' le due soglie di sicurezza (PIN e step-up) e i tre bonus segnalazione.

**Campi:** **Massimale / fido (KY)**, **Limite per movimento (KY)**, **Limite giornaliero (KY)**, **Limite mensile (KY)**, **Soglia conferma identita' (TOTP/step-up) per pagamento diretto (KY)**, **Soglia PIN di pagamento (KY)**, e sotto "Bonus KY per segnalazione": **Amico (KY)**, **Agente (KY)**, **Attivita' (KY)** (obbligatori; 0 = livello disabilitato). Bottone **Salva default**. Messaggio "Limiti di default aggiornati correttamente."

**Regole:** campi limite vuoti = nessun valore (null); coerenza per movimento <= giornaliero <= mensile; i tre bonus sono obbligatori e >= 0.

**TRAPPOLA (verificata nel codice, `updateLimitDefaults`):**
- Prima di salvare i valori nuovi, il sistema prende **tutti gli utenti che seguono i default** e **scrive nei loro campi i default VECCHI**, mettendo `transfer_limits_use_defaults = false`. Dopo questo passo quegli utenti non seguono piu' i default: i valori nuovi valgono **solo per gli iscritti futuri**.
- Succede **ad ogni salvataggio**, anche se hai cambiato solo la soglia PIN o un bonus segnalazione.
- Il riquadro "Override utenti" conta tutti quelli con `transfer_limits_use_defaults = false` o un limite proprio: dopo un salvataggio salira' a quasi tutti gli utenti.
- Il testo del riquadro lo dice a meta': "I nuovi default valgono per i prossimi utenti. Gli utenti gia' registrati mantengono i valori effettivi attuali." Non dice che anche loro vengono staccati.
- **Conseguenza operativa:** per cambiare un limite a utenti esistenti non usare questa pagina: usare il tetto sul conto (`accounts.daily_outgoing_limit`, scheda conto → **Limite giornaliero conto (KY)**) o la scheda utente/conto. E' la strada scelta da Laura per il tetto giornaliero (privati 5.000 KY, aziende 25.000 KY).
- **Le soglie PIN e step-up sono globali:** `payment_pin_threshold` e `payment_confirm_totp_threshold` non vengono congelate e valgono subito per tutti.

**Attenzione:** la voce "Soglia PIN di pagamento": "Importo sotto cui non viene richiesto il PIN… Lasciare vuoto per disabilitare completamente il PIN per tutti gli utenti." Il **bonus di benvenuto** (`welcome_bonus_amount`, erogato all'approvazione KYC) NON e' modificabile da nessuna pagina admin: si cambia solo a database (default 0 = disabilitato).

**Se qualcosa non va:** errore "Il limite giornaliero (X KY) non puo' essere inferiore al limite per singola operazione (Y KY)." → rispettare l'ordine; 403 → serve `users.manage`.

---

## 5. KYC

### Elenco KYC aziende

**Dove:** Bacheca → modulo **Verifiche e conformita** (con contatore "N in attesa") → `/admin/kyc` ("Verifica KYC aziende"). Non c'e' la voce nel menu laterale.

**Come si fa:** barra con **Cerca** ("Nome azienda o P.IVA…"), **Stato KYC** (Tutti gli stati, In attesa di documenti, Documenti in revisione, Verificata, Rifiutata), **Filtra** / **Reset**; quattro pulsanti-contatore colorati per cambiare stato; **Esamina →** su ogni riga apre l'esame.

**Attenzione:** di default mostra solo **"Documenti in revisione"** (`under_review`). Le aziende "In attesa di documenti" (`pending`, nessun documento caricato) non compaiono finche' non scegli quello stato. Il contatore in Bacheca conta solo `under_review`.

---

### Esame KYC: approvare, rifiutare, chiedere altri documenti

**Dove:** `/admin/kyc/{azienda}` ("Revisione KYC"): sinistra documenti caricati (scaricabili) e anagrafica; destra stato e azioni.

**Come si fa:**
- **Approva KYC** (visibile se non gia' approvato): **Note (opzionali)** → **Approva KYC** → conferma. Messaggio "KYC approvato per X."
- **Richiedi documenti** (visibile se stato "In revisione" o "Rifiutata"): **Messaggio per l'azienda \*** (min 10, max 1000) → **Richiedi documenti**. Riporta lo stato a "In revisione".
- **Rifiuta KYC** (visibile se non gia' rifiutato e non approvato): **Motivazione \* (min. 10 caratteri)** → **Rifiuta KYC** → conferma. Messaggio "Verifica rifiutata. L'azienda e' stata notificata."

**Effetti dell'approvazione:** `kyc_status = approved`, `status = active`, `approved_at`, revisore e data; tutti i documenti "in attesa" diventano "Accettato"; notifica (in-app + email in coda) a tutti gli utenti attivi dell'azienda; poi due cose che muovono KY: (1) **bonus di benvenuto** dal conto sistema all'azienda se `welcome_bonus_amount` > 0 (idempotente: chiave `welcome_bonus_<id azienda>`, tipo `portal_cashback` cioe' senza commissione) — se non c'e' il conto sistema o il bonus e' 0 non succede nulla, senza errore; (2) **bonus segnalazione "attivita'"** al segnalante del primo utente dell'azienda. Un errore sul bonus non blocca l'approvazione (finisce nel log). Rifiuto: documenti pending → "Rifiutato" con la stessa nota, notifica.

**Attenzione:**
- Nessun audit log su approva/rifiuta/richiedi documenti (resta solo `kyc_reviewed_by`/`kyc_reviewed_at` sull'azienda per approva e rifiuta).
- L'approvazione riattiva `status = active` ma non toglie un'eventuale sospensione (`suspended_at`).
- Il ruolo ristretto "Gestore Aziende e Prodotti" **puo' approvare il KYC** (rotte KYC nel suo elenco), e quindi far partire i bonus in KY.
- Se il KYC e' gia' approvato, la pagina non mostra piu' i pulsanti: per rimetterlo in discussione non c'e' un'azione dedicata (il "Richiedi documenti" e' nascosto per lo stato "Verificata").

**Se qualcosa non va:**

| Sintomo | Causa | Rimedio |
|---|---|---|
| Errore "The notes field must be at least 10 characters." | motivazione/messaggio troppo corto | scrivere almeno 10 caratteri |
| Il bonus di benvenuto non e' arrivato | `welcome_bonus_amount` = 0, oppure manca il conto sistema, oppure errore (vedi log "Welcome bonus failed for company N") | impostare l'importo a database; verificare che esista un conto con `is_system_account = true` |
| Non vedo una azienda nuova in elenco | filtro di default "Documenti in revisione" | scegliere "In attesa di documenti" o "Tutti gli stati" |

---

## 6. CONTRATTO

### Impostazioni di firma del contratto di adesione

**Dove:** menu **Contratto** → `/admin/contratto`. In alto 4 contatori ("Firmati", "Da firmare", "Versione", "Firma forzata") e il link **Log firme (N)**.

**Come si fa:** riquadro **Impostazioni firma**: **Data riferimento "nuovi utenti"** (obbligatoria, formato data) e casella **Forza firma per tutti** ("Nessun utente puo' rimandare") → **Salva impostazioni**. Messaggio "Impostazioni contratto aggiornate."

**Regole (`EnsureContractSigned`):** il contratto riguarda solo utenti **con azienda** e non backoffice. Chi e' stato creato da `contract_required_from` in poi e' obbligato alla firma subito; con "Forza firma" tutti gli utenti non firmati sono bloccati al prossimo accesso; per gli altri la pagina di firma ha l'opzione "rimanda" (valida 24 ore). Audit `admin.contract_settings.update`.

**Attenzione:** i contatori confrontano numeri diversi: "Firmati" conta tutti gli utenti con firma (anche privati/agenti), "su N" conta solo gli utenti con azienda, quindi "Da firmare" = N − firmati puo' risultare errato o negativo. Anche "Utenti senza contratto" elenca solo i primi 15.

---

### Testo del contratto e versioni (correzione / revisione / rifirma)

**Dove:** `/admin/contratto`, riquadro **Testo contratto vN** (editor "Visuale" / "HTML" con barra B, I, Titolo, Paragrafo, Elenco, Separatore, Pulisci).

**A cosa serve:** modificare il testo senza far rifirmare tutti, o decidere di farli rifirmare.

**Come si fa:**
1. Modifica il testo (placeholder disponibili, es. `{{ragione_sociale}}`, `{{partita_iva}}`, `{{data_firma}}`).
2. Scegli **"Che tipo di modifica stai salvando?"**:
   - **Correzione di un errore** (refuso, punteggiatura): la versione resta la stessa; chi ha firmato quella versione vede subito il testo corretto con una nota; nessuno rifirma.
   - **Revisione delle condizioni** (default): la versione sale di 1 e vale per chi firma da adesso; chi ha gia' firmato continua a vedere la propria versione.
   - **Revisione + rifirma obbligatoria**: come sopra e le aziende rimaste a una versione precedente vengono riportate alla pagina di firma al prossimo accesso.
3. Premi **Salva testo**. Messaggi: "Correzione salvata. La versione resta la N…", "Pubblicata la versione N. X aziende verranno riportate alla firma al prossimo accesso.", "Pubblicata la versione N. Vale per chi firma da adesso…".

**Effetti:** il testo viene ripulito (`sanitize_html`); audit `admin.contract_text.update` con modo, versione e numero di aziende da rifirmare.

**Attenzione:**
- Il testo "Oggi verrebbero interpellate fino a X aziende" usa il numero totale di firmatari: e' una stima per eccesso.
- **Ripristina default** (pulsante rosso, anche per contratto agente e direttive): carica il testo standard e **riporta la versione a 1**. Se prima eri alla versione 3, chi ha firmato la 3 risulta ora "avanti" rispetto alla 1: attenzione a rifirme e a correzioni. Inoltre l'azione e' una richiesta **GET** (`/admin/contratto?default_text=1`) che modifica i dati senza CSRF.
- Il riquadro "Rifirma richiesta dalla versione N" compare quando una rifirma e' attiva.

---

### Annullare una richiesta di rifirma

**Dove:** `/admin/contratto`, banner giallo "Rifirma richiesta dalla versione N" → **↩ Annulla la rifirma**.

**Come si fa:** premi e conferma ("Annullare la richiesta di rifirma? Nessuna azienda verra' piu' riportata alla firma. Le firme gia' raccolte sulla nuova versione restano valide.").

**Effetti:** porta `contract_resign_from_version` a 0; audit `admin.contract_resign.cancel`. Le firme restano archiviate.

---

### Contratto di nomina Agente KNM e Direttive e Procedure Kosmos

**Dove:** `/admin/contratto`, riquadri **Contratto di nomina Agente KNM vN** (**Salva testo contratto agente**) e **Direttive e Procedure Kosmos (Agente) vN** (**Salva testo direttive**), ciascuno con **Ripristina default**.

**Effetti:** a differenza del contratto di adesione, **ogni salvataggio sale di 1 la versione** (nessuna scelta correzione/revisione); audit `admin.mlm_agent_contract_text.update` / `admin.mlm_agent_directives_text.update`. Le due firme dell'agente si danno insieme con lo stesso OTP.

**Attenzione:** nessuna modalita' "correzione": un refuso corretto produce comunque una nuova versione (da verificare se gli agenti gia' firmati debbano rifirmare — vedi `MlmAgentContractController`, fuori da questa sezione).

---

### Log firme del contratto: consultare, esportare CSV, scaricare PDF

**Dove:** `/admin/contratto/firme` (da **Log firme (N)**).

**Come si fa:** filtri **Cerca azienda / utente** (nome, email, P.IVA), **Versione**, **Dal**, **Al** → **Filtra**. **Esporta CSV** scarica tutte le firme (colonne ID, Azienda, P.IVA, Utente, Email, Data Firma, Versione, IP, User Agent; con BOM UTF-8 per Excel) — l'export ignora i filtri. Cliccando una firma si apre "Contratto Firmato" con i "Dati di firma certificati" e il testo come firmato; **PDF** scarica il contratto firmato in A4 con codice firma.

**Attenzione:** per le firme assistite la colonna User Agent riporta "Firma assistita in back-office da <email> (utente #id)".

---

## 7. RUOLI, PERMESSI, VISIBILITA' MENU

### Ruoli e permessi

**Dove:** menu **Ruoli** (sottovoce **Permessi**) → `/admin/roles`. Vedere la pagina richiede solo backoffice; creare/aggiornare richiede `roles.manage` (o super admin).

**A cosa serve:** definire gruppi di permessi da assegnare agli utenti ("Ruoli assegnati" nella scheda utente).

**Come si fa:**
- **Nuovo ruolo:** riquadro **Crea ruolo**: **Nome ruolo**, **Scope** (testo libero, es. `system`), **Descrizione**, griglia **Permessi** → **Crea ruolo**. Messaggio "Ruolo creato correttamente."
- **Aggiornare:** in "Ruoli esistenti", per ogni ruolo **Descrizione** e permessi → **Aggiorna ruolo** ("Ruolo aggiornato correttamente."). Si vede il numero di utenti per ruolo.
- Poi assegna il ruolo all'utente da `/admin/users/{id}` → Ruoli assegnati.

**Permessi disponibili (seeder `RolesAndPermissionsSeeder`):** `backoffice.access`, `backoffice.full`, `users.read/manage`, `roles.read/manage`, `companies.read/manage`, `accounts.read/manage`, `movements.read/manage`, `payments.send/receive`, `announcements.read/publish`, `marketplace.buy/sell`, `listings.read/manage`.

**Ruoli di serie:** System Superadmin (tutti i permessi), Backoffice Operator (`backoffice.access`, `backoffice.full`, `users.read`, `roles.read`, `companies.read`, `accounts.read`, `movements.read/manage`), Company Member, Company Manager (ha anche `users.manage`, `accounts.manage`, marketplace), Private Member, Delegate Member, Company Viewer, **Gestore Aziende e Prodotti**.

**Attenzione:**
- Il **nome** del ruolo diventa lo `slug` (`Str::slug`) e la creazione usa `updateOrCreate`: creare un ruolo con un nome che da' lo stesso slug di uno esistente **sovrascrive nome, scope e descrizione e riscrive i permessi** di quello esistente, senza avvisare.
- Si possono modificare i permessi di tutti i ruoli, compresi quelli di serie e `system-superadmin` (nessuna protezione). Nessun audit log.
- Il seeder, se rieseguito (`db:seed`), **riporta i ruoli di serie ai permessi originali** (`sync`), cancellando le modifiche fatte dalla UI: in produzione i seeder non girano in automatico, ma tenerne conto.
- Concedere `backoffice.access` + `backoffice.full` = accesso pieno; concedere solo `backoffice.access` = operatore ristretto (vedi sotto).
- Oltre ai ruoli esistono permessi "legacy" legati alla stringa `users.role` (Etichetta interna): vedi "Creare un utente".

---

### Ruolo "Gestore Aziende e Prodotti" (operatore ristretto)

**Dove:** ruolo con slug `company-listings-operator` (seeder), assegnabile da `/admin/users/{id}`.

**A cosa serve:** un operatore che gestisce solo aziende e prodotti shop per conto delle aziende, senza vedere utenti, ruoli, conti, movimenti, MLM, audit, impostazioni.

**Permessi del ruolo:** `backoffice.access`, `companies.read`, `companies.manage`, `listings.read`, `listings.manage` (nessun `backoffice.full`).

**Cosa puo' raggiungere (elenco in `EnsureCanAccessBackoffice`):**
- `companies.read`: elenco e scheda azienda, elenco e esame KYC.
- `companies.manage`: indirizzo, sospendi, riattiva, attiva, disattiva, azioni in blocco, broker, piano, % Kmoney, token/webhook/pairing e-commerce, **approva / rifiuta / richiedi documenti KYC**.
- `listings.read`: elenco prodotti, categorie, offerte. `listings.manage`: crea prodotto, stato prodotto, categorie, offerte.
- **Non** raggiungibili: credenziali di incasso EUR (Stripe/PayPal/IBAN) — escluse di proposito (A9, 31/08): aprirle richiederebbe anche `step.up`; conti, movimenti, utenti, ruoli, limiti, fidi, contratto, menu utenti, audit.

**Come si verifica:** accedi con l'utente, il logo porta a `/admin/companies`; ogni URL non elencato risponde 403.

**Attenzione:**
- La descrizione del ruolo nel seeder cita anche "gateway di pagamento": non e' piu' vero (esclusi).
- La rotta **Settore** (`admin.companies.sector`), il **fido** (`admin.companies.credit-limit`) e il **tetto** (`admin.companies.max-balance`) non sono nell'elenco: nella scheda azienda l'operatore vede i riquadri ma ottiene 403 al salvataggio. Anche il pulsante **Conto** porta a una pagina vietata.
- Questo operatore puo' approvare KYC e quindi far erogare bonus in KY (vedi KYC): valutare se e' voluto.
- Se in `Etichetta interna` di quell'utente c'e' `backoffice-operator`, `backoffice.full` gli viene dato per via "legacy" e il ruolo ristretto non ha piu' effetto.

---

### Visibilita' del menu utenti

**Dove:** menu **Menu utenti** → `/admin/menu-visibility` ("Visibilita' menu utenti").

**A cosa serve:** nascondere o mostrare ogni voce del menu laterale del portale per tutti, per tipo di account, per azienda o per singolo utente.

**Come si fa:** una riga per ogni voce (es. "Conto", "KY Wallet", "Invia KY", "Fido", "Shop", "Carrello", "I miei ordini", voci MLM…). Colonne: **Globale (tutti)**, **Solo privati**, **Solo aziende**, **Azienda specifica**, **Utente specifico**.
- Nelle celle Globale/Privati/Aziende imposti **ON** (visibile) o **OFF** (nascosto) con i controlli della cella.
- Per **Azienda specifica** / **Utente specifico**: scegli "— azienda —" / "— utente —", ON o OFF, premi **+**. Le regole attive hanno **×** per rimuoverle.
- **↺** a fine riga azzera tutte le regole di quella voce ("Rimuovere tutte le regole per '…'?").

**Regole:** vince la regola piu' specifica: Utente > Azienda > Tipo account > Globale > nessuna regola (= visibile). Il tipo account si ricava dal conto gestito/posseduto dall'utente. Il backoffice vede sempre tutto.

**Attenzione:**
- **Nasconde solo il link nel menu laterale; non blocca la pagina**: chi conosce l'URL ci arriva comunque.
- Per le regole "Utente specifico" l'elenco esclude i super admin e gli utenti delegati (con conto gestito).
- Nessun audit log. Messaggi: "Regola salvata.", "Regola rimossa.", "Regole per 'chiave' azzerate."
- Per le voci non elencate nella tabella (chiavi nuove) la visibilita' e' sempre ON: l'elenco e' in `MenuVisibility::menuItems()`; la voce "Il mio profilo (privati)" e "Profilo azienda" sono separate. Sulle differenze fra privati e aziende nel portale vedi il documento delle permission del 01/09 (fuori da questa sezione).

---

## 8. Riepilogo: i quattro "interruttori" che fermano qualcuno (da non confondere)

| Interruttore | Dove | Cosa ferma | Cosa NON ferma |
|---|---|---|---|
| Utente **Disattivo** (`users.is_active`) | scheda utente → Stato account | nuovo login | sessioni gia' aperte (serve "Termina tutte le sessioni") |
| Azienda **Sospesa** (`companies.suspended_at`) | scheda azienda → Sospendi account | shop: catalogo, carrello, nuovi ordini; consenso OAuth | accesso al portale, trasferimenti KY generici (QR, invio diretto, mandati), ordini gia' aperti |
| Azienda **Non attiva** (`companies.status = pending`) | scheda azienda → Disattiva | ogni trasferimento KY da/verso i suoi conti | accesso al portale (da verificare cosa vede l'utente: il portale non e' bloccato da questo stato) |
| Conto **Sospeso** (`accounts.status = suspended`) | scheda conto → Stato | ogni trasferimento da/verso quel conto; sui sottoconti anche i gestori | altri conti della stessa azienda |

---

## Incongruenze e dubbi trovati

1. **Sospendi / Rimuovi sospensione azienda: redirect verso rotta inesistente.** `Admin\CompanyController::suspendCompany` e `unsuspendCompany` reindirizzano a `admin.company.show`; la rotta e' `admin.companies.show` (nel file delle rotte non esiste l'altra). Probabile 500 dopo che la modifica e' gia' salvata. Verificare su un'azienda di test (il solo test esistente, `BackofficeAccessGuardTest`, controlla il 403 e non copre il caso felice). Il pulsante in blocco "Sospendi" non e' coinvolto.
2. **Testi della sospensione contraddicono la decisione di Laura (sospendere congela il commercio, non l'accesso).** Conferma del pulsante "Gli utenti verranno disconnessi" e paragrafo "bloccare l'accesso al portale a tutti gli utenti associati" nella scheda azienda: il codice non disconnette nessuno (il middleware `not.suspended` e' montato solo sul gruppo OAuth in `routes/web.php`). La Bacheca KYC dice anche "sospensioni e riattivazioni circuito".
3. **"Attiva nel circuito" non toglie la sospensione, l'azione in blocco "Attiva" si'.** Due comportamenti diversi per lo stesso nome; in scheda un'azienda sospesa mostra "Non attiva" con il pulsante Attiva che sembra risolvere ma non lo fa.
4. **Massimale mostrato ≠ massimale applicato.** `Account::massimale()` (e la scheda conto, richieste fido, scheda azienda) = `max(fido attivo, limite intestatario) + quote KY`. Il motore (`assertTransferWithinLimits`) usa il fido se > 0 e ignora il limite intestatario, altrimenti usa il limite intestatario; le quote le somma in entrambi. Se limite intestatario > fido, la pagina promette di piu' di quello che il pagamento concede.
5. **Il messaggio "revocando la concessione in richieste fido" non ha un comando corrispondente.** In `/admin/richieste-fido` ci sono solo approva (additiva) e rifiuta (solo richieste in attesa). Un fido attivo su un conto privato non si abbassa da UI (la rotta "Fido circuito" esiste solo per le aziende).
6. **Approvazione richiesta fido: possibile doppio conteggio delle quote KY** (nuovo fido = `massimale()` che gia' contiene le quote; il motore le somma di nuovo) e perdita dei limiti giornaliero/per movimento della riga precedente. Da verificare con un caso reale.
7. **Il flag `allow_negative_balance` e' mostrato come requisito ma non e' letto dal motore dei pagamenti.** La scheda conto dice "il massimale resta scritto ma non e' utilizzabile" se "Non consentito", e il messaggio di `updateOwnerLimits` avverte lo stesso; in `TransferBookingService` (e in netting e rate, che l'hanno tolto apposta) il flag non compare: la registrazione pubblica crea i conti con `false` e 1045 conti usano comunque il fido. Il flag oggi serve solo al filtro "⚡ Neg. ammesso" e all'avviso "aziende vicine al limite di credito" in Bacheca. Meglio non fidarsi del messaggio.
8. **"Salva modifiche" nella scheda utente congela i limiti** (`transfer_limits_use_defaults = false` sempre), contraddicendo la frase "lascia vuoto per usare il default admin". Un massimale lasciato vuoto diventa 0.
9. **`/admin/limits`: "Salva default" congela i default per tutti gli utenti che li seguivano**, anche quando si cambia solo una soglia o un bonus; il testo di avviso minimizza l'effetto (gia' noto, confermato nel codice).
10. **Limiti letti dall'utente che opera, non dal proprietario del conto.** `effectiveTransferLimits()` e' chiamata sull'`$initiator`; "Salva massimale" nella scheda conto e nel form dell'utente modificano solo il proprietario. Su conti con delegati/gestori il limite applicato puo' essere quello di un'altra persona (da verificare).
11. **Etichetta interna = permessi nascosti.** Il campo "Etichetta interna" (`users.role`) con valori `backoffice-operator`, `admin`, `owner`, `treasurer`, `company-manager` concede permessi veri (anche `backoffice.full`); il suggerimento del campo in "Crea utente" e' proprio `backoffice-operator`, in contraddizione con il commento nel codice di `storeUser`.
12. **Verifica email e attiva (singolo e "tutti") riattiva anche gli utenti disattivati di proposito**, e "tutti" agisce su tutto il database ignorando i filtri a video.
13. **Disattivare un utente non chiude le sessioni aperte** (nessun controllo `is_active` nei middleware; solo il login lo verifica).
14. **Nessun audit log su:** creare/modificare utente (limiti, super admin, ruoli), KYC (approva/rifiuta/richiedi documenti), fido azienda, tetto massimo, ruoli, visibilita' menu. L'audit esiste invece per verifica email, password, sospensioni, conto, limiti proprietario, richieste fido, testi contratto.
15. **Ruolo ristretto "Gestore Aziende e Prodotti":** vede riquadri che non puo' usare (settore, fido, tetto, pulsante Conto → 403), puo' approvare KYC e quindi far erogare bonus KY; la descrizione seeder cita ancora i gateway di pagamento, esclusi dal 31/08.
16. **Backoffice Operator ha `users.read` ma non `users.manage`/`accounts.manage`/`roles.manage`**, mentre fidi, tetti, KYC, contratto, menu utenti e sospensioni richiedono solo `backoffice.access`: l'operatore standard puo' alzare un fido a un'azienda ma non cambiare un'email.
17. **Contratto: "Ripristina default" riporta la versione a 1** e agisce con una richiesta GET che modifica i dati; contatori "Firmati / Da firmare" e stima "fino a N aziende" usano insiemi di utenti diversi.
18. **Testo "0%" nel riquadro Limiti conto e nel filtro % Kmoney:** la % dichiarabile include 0, mentre per i prodotti 0 e' stato tolto il 12/08.
19. **Il welcome bonus (`welcome_bonus_amount`) non ha nessuna pagina di configurazione** nel backoffice, pur essendo descritto come "configurabile".
20. **Suggerimento "Default 500 KY" nel campo Limite giornaliero conto**: coerente con il codice di creazione conto, ma ormai fuori dalla linea decisa (5.000 / 25.000 KY): fidarsi del valore reale scritto nel campo.
21. **Creare un utente da admin non crea conto ne' assegna ruoli di default**, a differenza della registrazione pubblica; un privato creato cosi' resta senza conto (da verificare come creargliene uno da UI: non risulta un pulsante).
22. **Stato "Sospesa" nel badge della scheda azienda** confronta anche `company.status === 'suspended'`, valore che il codice non scrive mai (status sono solo `active`/`pending`): e' codice morto, ma inganna chi legge la vista.
23. **Ordine di precedenza dei limiti giornaliero/per movimento:** utente → conto → riga fido → default. Il tetto 5.000/25.000 su `accounts.daily_outgoing_limit` non vale per chi ha un limite giornaliero proprio sull'utente (utenti 'congelati' con valore non vuoto); verificarlo sui pochi (3) utenti con limiti propri indicati dalla fotografia del 09/09.


---

# PARTE II — Movimenti, controlli e configurazione del circuito

> Fonte: solo codice di `kmoney-app` (controller, view, route, `routes/console.php`). Dove un comportamento non è verificabile dal codice è scritto "da verificare".
> Convenzioni: importi in KY con virgola italiana (es. `12,34`); nel database sono centesimi interi. "Super admin" = utente con `is_super_admin`. "Backoffice" = super admin oppure permesso `backoffice.access`; "backoffice pieno" = super admin oppure `backoffice.full`.

## Chi può fare cosa (valido per tutta la sezione)

- Tutte le rotte `/admin/*` hanno il middleware `backoffice`. Un operatore **ristretto** (ha `backoffice.access` ma non `backoffice.full`, es. "Gestore Aziende e Prodotti") passa solo per le rotte di aziende/KYC/shop elencate nel middleware: **tutte le pagine di questa sezione gli danno 403**.
- Alcune pagine/azioni chiedono in più il super admin, controllato dentro il controller (403 se non lo sei): **Emissione KY, Integrità (pagina e correzioni), Elimina movimenti**. Lo **Storno** chiede il permesso `movements.manage` (il ruolo "backoffice-operator" lo ha).
- Nel menu laterale, le voci Audit Log, Analytics, Circuito KY, Brand, Card NFC, Log Webhook, Settori, Richieste fido, Emissione KY e Integrità KY compaiono **solo al super admin**. KYCard, Bonifici KY, Ordini KYCard, Quote del circuito, Cashback, Commissioni, Comunicazioni, Assistenza, Contratto, Menu utenti compaiono al backoffice pieno. Per Audit/Analytics/Circuito/Brand/NFC/Webhook il controller controlla solo "backoffice", quindi un operatore pieno che digita l'URL a mano le apre (da verificare se è voluto).
- Voci **senza link nel menu** (si raggiungono solo con l'URL o da link interni): Piani abbonamento (`/admin/piani`, linkata solo dalla scheda azienda), Bonifici piano (`/admin/piani/bonifici`, nessun link trovato), Moderazione annunci (`/admin/announcements`), Webhook applicazioni (`/admin/webhooks/applicazioni`), Diagnosi Stripe (`/admin/diagnosi-stripe`, linkata solo dalle impostazioni quote).

---

## A. Panoramica e movimenti

### 1. Dashboard / Panoramica
**Dove:** Menu *Bacheca → Panoramica* · `/admin` (route `admin.dashboard`).
**A cosa serve:** colpo d'occhio sul circuito: indicatori, andamento, aziende principali, ultime scritture, scorciatoie.
**Come si fa:**
1. Apri *Bacheca*. In alto trovi i pulsanti **Monitor movimenti**, **Libro conti**, **Report circuito** e **Svuota cache** (vedi funzione 2).
2. Fascia indicatori: **KY in circolazione** ("Somma saldi conti attivi"), **Volume mese corrente** (con variazione % rispetto al mese prima), **Movimento medio** (media dei movimenti contabilizzati nel mese), **Movimenti oggi** (con numero di nuovi utenti negli ultimi 30 giorni).
3. Riquadri "Presidio backoffice": **Anagrafiche e utenti**, **Ruoli e autorizzazioni**, **Conti, massimali e sottoconti**, **Verifiche e conformita** (con il numero di aziende con KYC "in verifica" se maggiore di zero).
4. Grafici: **Andamento transazionale** (ultimi 6 mesi), classifica **Aziende** per volume.
5. Tabella **Ultime scritture e correzioni** (max 30 righe): filtra con **Periodo** (default trimestre corrente), **Da data**, **A data**, **Applica filtri**; **Vista completa** porta a Movimenti.
**Attenzione:**
- I volumi e le liste **escludono** le "correzioni tecniche di apertura ledger" (movimenti tecnici).
- "KY in circolazione" qui è la **somma dei saldi di tutti i conti attivi, sistema compreso e negativi compresi**: in un circuito sano la somma di tutti i conti è 0, quindi il numero tende a essere ~0 e **non coincide** con il "circolante" di Emissione KY/Integrità (= somma dei soli saldi positivi, uguale a |Cassa| + fidi in uso). Per il circolante reale usa Emissione KY o Integrità. (Vedi Incongruenze.)
- Il "movimento medio" e il volume mese sono calcolati sugli importi di tutti i tipi di movimento contabilizzati (commissioni e cashback inclusi).
**Se qualcosa non va:**
- 403 → l'utente non ha accesso al backoffice (o è operatore ristretto) → assegnare `backoffice.full` o usare un super admin.
- Numeri che non tornano con altre pagine → controlla la definizione (vedi sopra) prima di cercare un errore contabile.

### 2. Svuota cache
**Dove:** pulsante **🗑 Svuota cache** in testa alla Dashboard · POST `/admin/cache/clear`.
**A cosa serve:** dopo un deploy, far leggere al server codice/config/viste nuovi (su hosting condiviso l'OPcache può restare "congelato" sulle classi vecchie).
**Come si fa:**
1. Dashboard → **Svuota cache**.
2. Conferma "Svuotare tutta la cache?".
3. Compare "Cache svuotata con successo.".
**Attenzione:** esegue `cache:clear`, `config:clear`, `route:clear`, `view:clear` e `opcache_reset()` se disponibile. In produzione (senza `config:cache`/`route:cache`) la prima richiesta dopo può essere più lenta perché le 600+ rotte vanno ricostruite. Se la cache usa lo stesso Redis delle sessioni, `cache:clear` potrebbe sloggare gli utenti (da verificare; con driver `database`, svuota solo la tabella `cache`, che contiene anche i contatori dei limiti di richiesta). Nessuna riga in Audit Log.
**Se qualcosa non va:** "Undefined constant"/classe non trovata dopo un deploy → premere Svuota cache; se persiste, è l'OPcache: attendere pochi minuti o chiedere a cPanel il riavvio di PHP.

### 3. Movimenti: elenco e filtri
**Dove:** Menu *Movimenti* (sottovoce "Storni") · `/admin/transfers` ("Movimenti registrati" / "Movimenti e correzioni").
**A cosa serve:** vedere ogni movimento del circuito, filtrarlo, stornarlo o eliminarlo.
**Come si fa:**
1. Imposta **Periodo**: Tutti i movimenti, Oggi, Mese corrente, Trimestre corrente (**default**), Anno in corso, Anno precedente, Intervallo personalizzato (compaiono **Da data** / **A data**).
2. **Tipo movimento**: tendina con le etichette dei tipi; la voce "— Correzioni tecniche (apertura ledger)" mostra la vista dedicata a quelle correzioni.
3. **Stato**: Tutti / Contabilizzato / In elaborazione / Respinto.
4. **Cerca utente / azienda**: testo libero ("Nome mittente o destinatario…").
5. Spunta **Mostra movimenti tecnici** per rimettere in elenco le scritture tecniche (storni di bonus MLM annullati col loro accredito, correzioni di apertura ledger), di norma nascoste anche ai clienti.
6. Premi **Filtra**. In alto i totali: movimenti, contabilizzati, volume, storni. Colonne: Data, Riferimento, Da, A, Importo, Tipo (causale), Stato, Operatore (`sistema` se nessuno), Azioni.
7. Il link per l'esportazione CSV (se presente) è la funzione 14.
**Attenzione:**
- La ricerca cerca **solo nei nomi** (conto, titolare privato, azienda) di mittente e destinatario: **non trova** riferimento, UUID, importo o descrizione.
- L'elenco è **senza paginazione** (carica tutte le righe del periodo): con "Tutti i movimenti" su un circuito grande la pagina diventa pesante.
- Il filtro date usa la data di contabilizzazione (`booked_at`): un movimento ancora "in elaborazione" senza data può non comparire con periodi ristretti (da verificare).
- I movimenti tecnici sono marcati "TECNICO · nascosto".
**Se qualcosa non va:**
- Non trovo un movimento che so esistere → il periodo di default è il **trimestre corrente**: passa a "Tutti i movimenti"; cerca per nome, non per codice.
- Pagina lentissima/timeout → restringi il periodo.
- Messaggio "Aggiorna il database per abilitare refund e storni amministrativi." (409) → mancano le colonne `reversed_transfer_id`/`refunded_at`/`admin_action` su `transfers`: va applicata la migration (in produzione via SQL su phpMyAdmin).

### 4. Movimenti: Dettaglio origine
**Dove:** pulsante **Dettaglio** nella riga del movimento · `/admin/transfers/{id}/origine`.
**A cosa serve:** risalire a cosa ha generato il movimento (ordine shop, quota, richiesta, piano, ecc.).
**Come si fa:** in Movimenti, premi **Dettaglio** sulla riga (compare solo se il movimento ha un'origine tracciabile).
**Attenzione:** se i dati collegati sono stati eliminati o mai creati la pagina si apre comunque con un messaggio esplicativo (non un 404).
**Se qualcosa non va:** pagina "vuota" → l'origine non è più risolvibile; usa Riferimento e Audit Log per ricostruirla.

### 5. Storno amministrativo
**Dove:** Movimenti → pulsante **Storna** nella riga → finestra "Motivazione storno" · POST `/admin/transfers/{id}/refund`.
**A cosa serve:** annullare contabilmente un movimento con un **contromovimento** (tipo `admin_refund`, "Storno amm."), conservando lo storico.
**Come si fa:**
1. Trova il movimento; il pulsante **Storna** compare solo se è contabilizzato, non già stornato e **entro 30 giorni** dalla contabilizzazione (altrimenti vedi "finestra scaduta", "↩ stornato" o "⚠ corretto").
2. Premi **Storna**, scrivi la **Motivazione storno** (facoltativa, max 255 caratteri; se vuota: "Storno amministrativo di <riferimento>").
3. **Conferma storno**. Esito: "Movimento stornato correttamente.".
**Attenzione:**
- Lo storno è **sempre totale** e inverte mittente/destinatario: il **destinatario originale** deve avere la capienza (saldo + fido); l'operatore super admin aggira i limiti, un operatore normale no (da verificare).
- Se dietro c'era un **ordine shop**, la merce torna in magazzino e l'ordine passa a "Rimborsato" (ripristino scorte; un errore qui viene solo registrato nei log, non bloccato).
- **Non annulla commissioni e cashback** del movimento originale: restano. (Eliminare invece cancella anche quelli: funzione 6.)
- Non c'è protezione contro lo storno di movimenti di **quota** (quote iscrizione/agente/apertura conto): stornarli a mano lascia la quota segnata "saldata". Per le quote usa **Annulla quota** (funzione 31).
- Si può stornare anche uno storno, e non c'è un blocco esplicito sui movimenti di emissione KY (da verificare).
- Audit: evento `admin.transfer.refunded`.
**Se qualcosa non va:**
- 403 → l'utente non ha `movements.manage` → chiedere il permesso o usare un super admin.
- "Solo i movimenti contabilizzati possono essere stornati." → il movimento è in elaborazione/respinto.
- "Questo movimento e gia stato stornato." → esiste già uno storno figlio.
- "La finestra di storno di 30 giorni e scaduta." → non si storna più; alternativa: una nota di credito/movimento contrario manuale o, solo per prove, l'eliminazione (super admin).
- Pagina di errore 500 durante lo storno → l'eccezione del motore contabile (es. destinatario senza capienza) non viene intercettata: leggi il log; il saldo non è stato toccato (transazione).

### 6. Eliminazione di un movimento (singola)
**Dove:** Movimenti → pulsante **Elimina** (solo super admin) → modale "Elimina definitivamente" · POST `/admin/transfers/{id}/delete`.
**A cosa serve:** cancellare fisicamente movimenti **di prova/test**, ripristinando i saldi. Non è uno storno: il movimento sparisce.
**Come si fa:** riga del movimento → **Elimina** → leggi l'avviso → **Elimina definitivamente**.
**Attenzione:**
- Cancella a cascata: commissioni collegate (`portal_fee`), cashback (chiave `cashback_<uuid>`), storni/rimborsi figli. Per ogni voce di ledger elimina l'effetto sul saldo; la somma dei saldi resta 0.
- Prima riporta a stato coerente richieste di pagamento, rate, pagamenti programmati e sforamenti sub-conto collegati. **Non risulta** che ripristini ordini shop o quote: da verificare prima di eliminare movimenti con ordini dietro.
- **Non eliminabili:** emissioni KY (`ky_emission`: "L'emissione di KY non può essere eliminata da questa pagina."), movimenti di **quota** (messaggio che rimanda ad "Annulla quota"), movimenti che sono il saldo di una **compensazione (netting)** accettata ("Questo movimento è il saldo di una compensazione (netting) accettata e non può essere eliminato da qui.").
- Operazione irreversibile; Audit `admin.transfer.deleted`. Da usare solo su dati di prova.
**Se qualcosa non va:** 403 → solo super admin. Se il saldo di un conto risulta strano dopo l'eliminazione, apri Integrità (funzione 9).

### 7. Eliminazione multipla di movimenti
**Dove:** Movimenti → spunte sulle righe → barra "Elimina selezionati" · POST `/admin/transfers/bulk-delete`.
**A cosa serve:** ripulire più movimenti di prova in un colpo.
**Come si fa:** seleziona le righe → pulsante di eliminazione → conferma ("Eliminare definitivamente N movimenti selezionati (e i loro collegati)").
**Attenzione:**
- Tutto avviene in **una sola transazione**: se una riga fa scattare un errore bloccante (es. il saldo di una compensazione netting), **l'intera selezione viene annullata** (500/422), non solo quella riga.
- Le emissioni KY e i movimenti di quota vengono **saltati** senza bloccare: il messaggio finale lo dice ("N emissioni KY di sistema sono state ignorate per sicurezza.", "N movimenti di quota sono stati ignorati: si annullano dalla pagina della quota.").
- Conta anche i collegati eliminati: "Eliminati N movimenti (collegati inclusi).".
**Se qualcosa non va:** nessun movimento eliminato e pagina d'errore → un movimento della selezione è protetto (netting): deselezionalo e riprova.

---

## B. Emissione e integrità

### 8. Emissione KY
**Dove:** Menu *Emissione KY* (solo super admin) · `/admin/emissione-ky`.
**A cosa serve:** creare moneta: accredita KY su un conto prelevandoli dalla **Cassa (conto di sistema)**, che scende in negativo di pari importo (movimento `ky_emission`).
**Come si fa:**
1. Leggi gli indicatori in alto (KY in circolazione, emessi dalla Cassa, fidi in uso, circolante potenziale, quadratura: somma saldi deve essere 0).
2. Nel riquadro **Accredita KY su un conto**: scegli **Conto destinatario \*** (solo conti attivi in KY, non sottoconti, non di sistema); scrivi **Importo KY \*** (es. `1000,00`; min 0,01, max 10.000.000); **Note / motivazione** (facoltativa, max 500; se vuota: "Emissione KY -- Cassa Circuito KMoney").
3. Premi **🏦 Emetti KY**. Esito: `Emessi X KY su "<conto>" correttamente.`
4. Verifica in fondo: **Ultimi 20 movimenti in uscita dalla Cassa**; tabelle **Emissioni per tipo di operazione** e **Rientri per tipo di operazione**.
**Attenzione:**
- Operazione che **crea moneta**: usarla solo per decisioni del circuito. Registrata in Audit (`admin.ky.emitted`) e nel ledger.
- Il pulsante dovrebbe chiedere conferma ("Confermi l'emissione di …"), ma il codice JavaScript di quel pulsante contiene un errore di sintassi (apici scappati fuori da una stringa): **probabile che il pop-up non compaia e il form parta subito**. Da verificare nel browser; fino ad allora rileggi importo e destinatario **prima** di premere.
- Le quote del circuito pagate in KY e le KYCard usano la Cassa allo stesso modo ma con tipi diversi.
- L'importo è un campo numerico: la virgola decimale dipende dal browser/lingua; il server accetta virgola e punto.
- "Cassa": in produzione il conto di sistema è quello di Knm srl (non esiste una "Cassa KYSYSTEM"); l'etichetta mostrata è il nome conto da database.
**Se qualcosa non va:**
- 403 "Solo il super admin puo emettere KY." → account non super admin.
- 500 "Conto Cassa Circuito non trovato. Esegui le migration." → nessun conto con `is_system_account`.
- 422 "Non e possibile emettere KY verso la Cassa Circuito stessa." / "Il conto destinatario deve essere un conto KY." → conto sbagliato.
- "Errore emissione: <messaggio>" → rifiuto del motore (es. limiti); il messaggio dice il motivo, nulla è stato scritto.
- Quadratura "Δ ≠ 0" nel riquadro → vai a Integrità (funzione 9).

### 9. Integrità contabile (pagina)
**Dove:** Menu *Integrità KY* (solo super admin) · `/admin/integrita`.
**A cosa serve:** verificare che il ledger a partita doppia sia coerente con i saldi.
**Come si fa:**
1. Apri la pagina e guarda **📋 Invarianti del circuito chiuso**: (a) somma di tutti i saldi = 0 (tolleranza 1 centesimo); (b) per ogni conto, saldo attuale = somma delle voci di ledger (credit − debit); (c) per ogni movimento contabilizzato: 1 voce di debito + 1 di credito, entrambe pari all'importo.
2. Indicatori: KY in circolazione (somma saldi positivi), KY emessi dalla Cassa (|saldo Cassa|), fidi in uso (somma saldi negativi): in un circuito chiuso circolante = |Cassa| + fidi in uso.
3. Tabella **Conti disallineati** (max 100): colonne Conto, Nome, Saldo attuale, Saldo ledger, Differenza.
4. Tabella **Movimenti sbilanciati** (max 50): UUID, Da / A, Tipo, Importo, Voce debito, Voce credito, N. voci, Data, e il pulsante **Cerca →** (vedi Attenzione).
**Attenzione:**
- I movimenti con riferimento `KM-MIG-*` (storico importato dal vecchio sistema) sono **esclusi** dai controlli: privi di partita doppia per natura.
- **Cerca →** apre Movimenti con `search=<uuid>`, ma la ricerca lavora solo sui nomi: **non trova nulla**. Per ritrovare il movimento usa l'UUID/ID nel database o l'Audit.
- Conto "Cassa": il nome mostrato è `account_name` del conto di sistema da database (in produzione è Knm srl).
**Se qualcosa non va:**
- Somma ≠ 0 → c'è un movimento unilaterale o un saldo modificato a mano: guarda subito le tabelle sotto; correggere i saldi (funzione 10) **non** ripara un ledger sbagliato.
- 403 → solo super admin.

### 10. Ricalcolo saldi dal ledger (singolo conto / tutti)
**Dove:** pagina Integrità → pulsante di riga per conto, e pulsante globale (POST `/admin/integrita/fix/{accountId}` e `/admin/integrita/fix-all`).
**A cosa serve:** riallineare `available_balance` alla somma del ledger quando i due divergono per più di 1 centesimo.
**Come si fa:**
1. Prima capisci **quale dei due è giusto** (saldo o ledger): guarda l'ultimo movimento del conto e l'Audit.
2. Singolo: pulsante nella riga → conferma "Ricalcolare il saldo di questo conto dal ledger?" (mostra saldo attuale). Esito: "Saldo conto #ID ricalcolato dal ledger.".
3. Globale: conferma "Ricalcolare il saldo di tutti i N conti disallineati dal ledger? L'operazione è irreversibile ma verrà registrata nell'Audit Log." Esito: "Corretti N conti disallineati. Operazione registrata in Audit Log." (oppure "Nessun conto disallineato da correggere.").
**Attenzione:** il ledger è preso come verità: se la **voce di ledger** è quella sbagliata, il ricalcolo propaga l'errore e può rendere la somma dei saldi ≠ 0. Un evento `admin.integrity.fix_account` per conto, con saldo vecchio/nuovo/differenza (e `bulk_fix` per il globale). Il globale corregge anche i conti non mostrati dal limite di 100 righe.
**Se qualcosa non va:** dopo il fix la somma resta ≠ 0 → il problema è nei movimenti (sbilanciati), non nei saldi.

### 11. Controllo automatico `accounting:verify-integrity` e /health
**Dove:** non è una pagina: comando Artisan schedulato (vedi funzione 44) + endpoint pubblico `/health`.
**A cosa serve:** accorgersi da soli dei disallineamenti e dello stop dello scheduler.
**Come funziona:**
1. **Completo**, ogni notte alle 02:00: movimenti sbilanciati + saldi ≠ ledger + somma saldi = 0.
2. **`--quick`**, ogni ora: solo la somma dei saldi = 0.
3. Ogni esecuzione scrive un **heartbeat** (`storage/app/accounting-last-run.txt`). Se trova anomalie: log critico `accounting.integrity_failure`, messaggio Sentry "Accounting integrity failure: N anomalie" (livello fatal) e **email agli admin**.
4. `/health` risponde `ok` (200) o `degraded` (503); con il token `Authorization: Bearer <HEALTH_CHECK_TOKEN>` mostra anche i dettagli: database, cache, redis, `queue_failed_recent` (lavori falliti negli ultimi 5 min), `config_debug` (debug acceso in produzione), `accounting_integrity_freshness` (warning se l'ultimo controllo è più vecchio di 120 minuti).
5. Un secondo comando, `accounting:check-contention`, ogni 15 minuti, segnala (log + Sentry) la contesa sul lock del conto di sistema; sola lettura.
**Attenzione:** se lo scheduler è fermo, l'heartbeat invecchia: `accounting_integrity_freshness` diventa `warning:last_run_NNNmin_ago` (ma `status` resta `ok` perché è solo un warning: un monitor esterno deve guardare i **dettagli**, quindi serve il token). Senza heartbeat: `unknown:no_heartbeat`.
**Se qualcosa non va:** `degraded` → leggi i dettagli col token: `database`/`cache`/`redis` = `error` è un guasto vero; `queue_failed_recent` = warning → guarda la tabella `failed_jobs`.

---

## C. Audit, report, analytics, circuito

### 12. Audit Log
**Dove:** Menu *Audit Log* · `/admin/audit`.
**A cosa serve:** registro non modificabile di ogni operazione rilevante (chi, cosa, quando, da quale IP).
**Come si fa:**
1. Filtri: **Evento** (tendina con tutti gli eventi presenti), **Utente (ID)** (numero id dell'attore), **Da** / **A** (date).
2. Elenco a 50 per pagina con paginazione; filtri conservati nei link.
**Attenzione:** le date devono essere `AAAA-MM-GG`, altrimenti il filtro viene ignorato in silenzio. Il filtro utente è per **ID numerico**, non per nome. Gli eventi tipici di questa sezione: `admin.transfer.refunded`, `admin.transfer.deleted`, `admin.ky.emitted`, `admin.integrity.fix_account`, `admin.branding.update`, `admin.plan.created/updated`, `admin.support.resolved`, `admin.webhook.retry`, `admin.client_webhook.retry`, `admin.payment_plan.cancel`, `admin.netting.cancel`.
**Se qualcosa non va:** un'azione importante non compare → alcune azioni **non scrivono audit** (es. Svuota cache, attivazione/disattivazione KYCard e commissioni, conferme/rifiuti bonifici KYCard e piano, moderazione annunci, invio Comunicazioni): per queste l'unica traccia è nel database/log.

### 13. Esporta Audit in CSV
**Dove:** pulsante di export in Audit Log · `/admin/audit/export-csv` (rispetta gli stessi filtri).
**A cosa serve:** scaricare il registro in Excel (`audit-log-kmoney-AAAAMMGG-HHMMSS.csv`, separatore `;`, UTF-8 con BOM).
**Colonne:** ID, UUID, Data, Ora, Evento, Attore (nome), Attore (email), Tipo riferimento, ID riferimento, IP, Contesto JSON.
**Attenzione / Se qualcosa non va:** nel codice la funzione dichiara come tipo di ritorno `Illuminate\Http\StreamedResponse`, **classe che non esiste in Laravel** (quella vera è di Symfony): è probabile che il download dia **errore 500 (TypeError)**. Da verificare in produzione; se succede va corretto l'`use` nel controller (non c'è un rimedio da interfaccia).

### 14. Report e CSV movimenti
**Dove:** Menu *Movimenti → Rapporti* · `/admin/report`; pulsante **⬇ Esporta CSV** · `/admin/report/export-csv`.
**A cosa serve:** volumi per periodo e classifica aziende; estrazione dei movimenti.
**Come si fa:**
1. Imposta **Periodo** (default **Mese corrente**), eventualmente **Da data**/**A data**, **Applica**.
2. Leggi i totali (Movimenti, contabilizzati, volume, storni), il grafico **Volumi per periodo** (granularità automatica: giornaliera ≤14 giorni, settimanale ≤90, mensile oltre) e **Top 10 aziende per volume**.
3. **Esporta CSV**: colonne ID, Data, Stato, Tipo, Da (azienda), Da (conto), A (azienda), A (conto), Importo KY, Causale, Idempotency key; separatore `;`.
**Attenzione:**
- Il CSV, se non gli passi un periodo, esporta **tutti** i movimenti (periodo "all"), diverso dal default a schermo.
- **Bug del file:** il "BOM per Excel" è scritto come testo `ï»¿` invece che come i tre byte corretti: se il file si apre, la prima cella può mostrare caratteri strani. Inoltre il tipo di ritorno è lo stesso `Illuminate\Http\StreamedResponse` inesistente di cui sopra: l'export può andare in 500 (da verificare). Le correzioni tecniche sono escluse.
**Se qualcosa non va:** primo carattere strano nel foglio → ignora la prima colonna/intestazione "ID"; export che non parte → vedi sopra.

### 15. Analytics
**Dove:** Menu *Analytics* · `/admin/analytics`.
**A cosa serve:** contatori operativi su webhook, token API, piani rateali, pagamenti programmati, richieste testuali, netting.
**Come si fa:** scegli **Periodo**: 7 giorni, 30 giorni, 90 giorni, 6 mesi (influisce su consegne webhook, utilizzo token, programmati recenti). Altri riquadri sono sul totale storico.
**Contenuto:** Webhook (totali, attivi, consegne e fallite nel periodo, **Top eventi**), API token (totali, attivi, usati nel periodo), Piani rateali (totale, attivi, completati, annullati, in attesa di approvazione), Pagamenti programmati (in attesa, eseguiti, falliti, annullati) e **trend ultimi 6 mesi**, Richieste testuali, Netting (totale, in attesa, accettate, rifiutate, volume accettato).
**Attenzione:** il parametro `days` nell'URL non è validato: valori assurdi (negativi/enormi) vengono accettati (il menu però offre solo 4 scelte). La pagina contiene anche le azioni di annullamento (funzione 16).
**Se qualcosa non va:** 403 → serve backoffice.

### 16. Annullare un piano rateale o una proposta di netting (admin)
**Dove:** pagina Analytics → riquadri **Piani annullabili (ultimi 20)** e **Proposte netting in attesa** → pulsante **Annulla** · POST `/admin/payment-plans/{id}/cancel`, `/admin/netting/{id}/cancel`.
**A cosa serve:** forzare l'annullamento da backoffice.
**Come si fa:** trova la riga → **Annulla** → conferma ("Annullare questo piano rateale?" / "Annullare questa proposta netting?"). Esiti: "Piano rateale annullato." / "Proposta netting annullata.".
**Attenzione:**
- Piano: annullabile solo se `pending_approval` o `active`; le rate **ancora pendenti** passano a `cancelled`; le rate già pagate restano pagate (nessun rimborso/storno).
- Netting: solo proposte `pending`; la proposta diventa `rejected` (non "annullata"), con chi e quando. Una proposta pending non ha movimenti: nessun saldo da toccare.
- Il riquadro mostra solo gli **ultimi 20** piani: i più vecchi non sono annullabili da qui. Audit: `admin.payment_plan.cancel`, `admin.netting.cancel`.
**Se qualcosa non va:** 422 "Piano non annullabile in questo stato." / "La proposta non è più in stato pending." → già concluso o già annullato da qualcuno.

### 17. Circuito KY (circolazione, rete, anomalie)
**Dove:** Menu *Circuito KY* · `/admin/circuito` ("Circolazione & Rete KY").
**A cosa serve:** monitorare velocità della moneta, partecipazione e anomalie.
**Come si fa:** scegli **Periodo** (7/30/90/180 giorni; accettati anche valori tra 7 e 365). Leggi: KY in circolazione, volume e numero transazioni del periodo, giorni di rotazione, partecipanti attivi / conti totali / tasso di partecipazione, importo medio, saldo medio, **Trend transazionale — ultimi 6 mesi**, grafo della rete (nodi/collegamenti), elenco **Anomalie**.
**Anomalie rilevate:** "Transazione anomala per importo" (importo > 5 volte la media: severità alta oltre 15×), "Picco di attività insolito", "Conto al limite del fido", "KYC non approvato con attività recente"; ogni riga ha un link al conto/elenco.
**Attenzione:** qui "KY in circolazione" = somma dei saldi (positivi **e** negativi) dei conti attivi **esclusi** quelli di sistema, definizione diversa sia dalla Dashboard sia da Integrità. Volume e conteggio **escludono** commissioni e cashback. Le anomalie sono segnalazioni statistiche, non errori.
**Se qualcosa non va:** nessuna anomalia con poche transazioni → la soglia dipende dalla media del periodo.

---

## D. KYCard, NFC, commissioni, cashback, piani

> **Nota:** tre canali di prelievo/uscita KY (commissioni, quote in KY, ricariche) risultano **fermi** al momento della scrittura; le funzioni sotto descrivono comunque cosa fa il codice.

### 18. KYCard — catalogo (crea, modifica, attiva/disattiva, elimina)
**Dove:** Menu *KYCard* · `/admin/ky-cards` (+ `/create`, `/{id}/edit`).
**A cosa serve:** definire i tagli di ricarica acquistabili in euro (Stripe/PayPal/bonifico) che accreditano KY.
**Come si fa:**
1. **Nuova KYCard**: **Nome card \*** (max 100), **Descrizione** (max 500), **Prezzo in euro \***, **KY nominali** (KY base), **Tipo cashback \*** (Fisso / Percentuale), **Valore bonus \*** (se Fisso: KY extra, nella stessa unità; se Percentuale: numero puro, 25 = 25%), **Ordine**, spunta **attiva**; con MLM attivo anche **Punti MLM per l'agente** e **Durata punti (giorni)**.
2. Salva. Se c'è `STRIPE_SECRET` e non hai indicato un Price ID, il sistema **crea in automatico il prezzo su Stripe**; altrimenti avviso: "Attenzione: creazione automatica del prezzo Stripe non riuscita (controlla i log) — per ora la card è pagabile solo con bonifico.".
3. **Modifica**: se cambi nome o prezzo viene creato un nuovo prezzo Stripe e archiviato il vecchio; se fallisce resta il vecchio ("è rimasto attivo il prezzo precedente").
4. Pulsante di stato: attiva/disattiva ("Card attivata."/"Card disattivata."). **Elimina** chiede conferma ("Eliminare questa KYCard?").
**Attenzione:** nel form importi e bonus fisso sono in **KY/euro umani** (il sistema converte in centesimi). Elimina è bloccato solo se esistono acquisti `pending` o `completed` ("Impossibile eliminare: esistono acquisti associati."): se ci sono acquisti **falliti/rimborsati**, il vincolo di database può dare 500: disattiva la card invece di eliminarla. Nessuna riga in Audit.
**Se qualcosa non va:** card pagabile solo con bonifico → manca il Price ID Stripe: usa Diagnosi Stripe (funzione 39) e poi ri-salva la card.

### 19. Bonifici KY (conferma / rifiuto)
**Dove:** Menu *Bonifici KY* · `/admin/ky-cards/bonifici`.
**A cosa serve:** confermare i bonifici arrivati per le KYCard e accreditare i KY.
**Come si fa:**
1. Controlla sul conto bancario che il bonifico sia arrivato (la pagina elenca gli acquisti in attesa bonifico, con cliente e card).
2. Scrivi eventuali note (max 500) → **Conferma** (chiede conferma) oppure **Rifiuta** ("Rifiutare questo bonifico?").
3. Esito: "Bonifico confermato. X KY accreditati." / "Bonifico rifiutato.".
**Attenzione:**
- Conferma → accredito dalla Cassa al conto del cliente (movimento `kycard_topup`, idempotente: chiave `kycard_<uuid>`; non si accredita due volte).
- **Rifiuta** segna l'ordine `failed`, nota di default "Bonifico non ricevuto o non conforme." e **notifica il cliente**. Un ordine fallito può poi essere "riprocessato" (funzione 20).
- Se l'accredito interno fallisce (es. conto di sistema non trovato) l'ordine passa a `failed` ma il messaggio mostrato è comunque "Bonifico confermato…": **controlla sempre lo stato in Ordini KYCard**.
**Se qualcosa non va:** 422 "Acquisto non in attesa di bonifico." → già gestito da qualcun altro.

### 20. Ordini KYCard e "Riprocessa accredito"
**Dove:** Menu *Ordini KYCard* · `/admin/ky-cards/ordini`.
**A cosa serve:** storico acquisti e recupero di quelli falliti.
**Come si fa:** filtri **Stato** (In attesa, Attende bonifico, Completato, Fallito, Rimborsato) e **Metodo** (Carta (Stripe), PayPal, Bonifico) → **Filtra**. Colonne: Data, Cliente, Card, Metodo, Pagato, KY, Stato, Azioni. In alto statistiche (totale, in attesa, bonifici, completati, falliti, KY e euro totali). Su un ordine **fallito**: **Riprocessa** → conferma "Riprocessare questo accredito?".
**Attenzione:** per Stripe e PayPal il sistema **interroga il fornitore** e accredita solo se risulta incassato l'importo giusto; per bonifico non c'è verifica (decidi tu). L'accredito è idempotente.
**Se qualcosa non va:**
- "Stripe non conferma l'incasso di questo ordine: nessun KY accreditato. Se il cliente ha pagato davvero, la ricevuta Stripe lo dimostra e l'accredito si fa a mano." → non risulta pagato.
- "PayPal non conferma l'incasso di questo ordine: nessun KY accreditato."
- "Accredito ancora fallito. Controlla i log." → problema nel conto di sistema/destinatario.
- 422 "Solo gli ordini falliti possono essere riprocessati.".
- Nota tecnica: l'accredito KYCard scrive saldi e ledger direttamente (non passa da `TransferBookingService`): non applica limiti né commissioni.

### 21. Card NFC — emissione singola
**Dove:** Menu *Card NFC* → **Emetti nuova Card NFC** · `/admin/nfc-cards/create`.
**A cosa serve:** creare una carta fisica NFC intestata a un'azienda o a un privato.
**Come si fa:** cerca il titolare ("Cerca azienda o privato per nome…"), eventuali **Note** (max 500, es. annotazioni sull'emissione) → conferma. Il sistema genera il **seriale** e un **payload NFC firmato** (URL con HMAC) e porta alla scheda con messaggio "Card creata. Ora scrivi il chip NFC.". Stato iniziale: `pending`.
**Attenzione:** il titolare è un'**azienda** oppure un **privato con conto primario**. Il seriale reale ha formato `XXXX-XXXX-XXXX-CCCC` (12 caratteri casuali + 4 di controllo), **diverso** dal "KMY-YYYY-XXXXXX-C" scritto nella scheda (testo informativo errato).
**Se qualcosa non va:** titolare non trovato → solo conti primari di privati e aziende; verifica il nome.

### 22. Card NFC — emissione in blocco
**Dove:** Card NFC → **Emissione bulk** · `/admin/nfc-cards/bulk`.
**Come si fa:** **Titolare (azienda o privato)**, **Numero di card da creare** (1–50), **Note (opzionale)** → **Crea card**. Esito: "N card NFC create correttamente." Tutte `pending`, stesso titolare, in transazione unica.
**Attenzione:** max 50 per volta. Ogni card ha un seriale e un payload propri; i chip vanno poi scritti uno a uno dalla scheda.
**Se qualcosa non va:** errore di validazione → quantità fuori da 1–50 o titolare mancante.

### 23. Card NFC — ciclo di vita (scrivi chip, emessa, spedita, consegnata, revoca)
**Dove:** Card NFC (`/admin/nfc-cards`, filtri "Cerca azienda…" e stato) → riga → scheda `/admin/nfc-cards/{id}`.
**Stati:** `pending` → `issued` → `delivered` → `active` (l'attivazione la fa il cliente) / `revoked`. L'elenco mostra statistiche: totali, in attesa, emesse, consegnate, attive, spedite.
**Come si fa:**
1. **Scrivi chip NFC**: dalla scheda di una card `pending`, **da Chrome su Android** con NFC acceso: premi **Scrivi chip NFC** e avvicina un chip vuoto; la barra dice "Avvicina il chip NFC vuoto al dispositivo..." e poi "✓ Chip scritto con successo! Ora segna la card come emessa.".
2. **Segna come emessa (chip già scritto)** (conferma "Confermi che il chip è stato scritto correttamente?") → `issued`.
3. **Segna come spedita / Aggiorna tracking**: **Codice tracking** obbligatorio (max 100), **Corriere** facoltativo → "Tracking spedizione aggiornato: <codice>". Non cambia lo stato, imposta la data di spedizione.
4. **Segna come consegnata** → `delivered` ("Il cliente può ora attivarla.").
5. **Revoca card definitivamente** con **Motivo revoca (opzionale)** e conferma "Sei sicuro di voler revocare definitivamente questa card?" → `revoked` (irreversibile; il motivo si accoda alle note).
**Attenzione:** il chip riceve un **URL firmato**: se il browser non supporta Web NFC la barra mostra "NFC non disponibile su questo browser. Usa Chrome su Android." Le transizioni sono controllate: "Stato non valido." (403) se la sequenza non è quella prevista (es. segnare consegnata una card `pending`). La ricerca dell'elenco cerca solo nome azienda/titolare, non il seriale. Nessuna riga in Audit.
**Se qualcosa non va:** "Errore: <messaggio>. Riprova." durante la scrittura → chip non scrivibile/protetto o telefono mosso; riprova con un chip nuovo. "Già revocata." (403) → già in stato `revoked`.

### 24. Commissioni sulle transazioni
**Dove:** Menu *Commissioni* · `/admin/fees` ("Commissioni transazioni").
**A cosa serve:** impostare una commissione che il circuito applica ai movimenti, addebitata al **pagante** in aggiunta, accreditata alla Cassa (movimento `portal_fee` collegato al padre).
**Come si fa:**
1. **Nuova commissione**: **Tipo operazione** (Pagamento diretto, Payment Request, Richiesta testo approvata, QR Incasso, NFC, Card NFC fisica, Rata piano rateale, Compensazione, Nota di credito, Pagamento API, oppure **Default (\*)**), **Tipo commissione** (Flat — importo fisso, Percentuale — % sull'importo), **Valore**, **Min KY** e **Max KY** (facoltativi, solo percentuale), **Descrizione interna**.
2. Salva; usa **Attiva/Disattiva** ed **Elimina** (con conferma) dall'elenco.
**Attenzione (trappola importi):**
- Le etichette dicono "KY", ma **Valore (flat), Min e Max sono in CENTESIMI interi**: per una commissione fissa di 1 KY scrivi `100`, non `1`. La percentuale è invece un numero normale (`2,5` = 2,5%). Min/Max accettano solo interi.
- Se esiste una regola attiva per quel tipo vince quella; altrimenti la **Default `*`**. **Non** pagano mai commissione: cashback, commissioni, upgrade piano pagato in KY, accrediti/prelievi cassetto MLM, quote del circuito (iscrizione, codice agente, apertura conto e loro storni).
- La Default `*` si applica a **tutti gli altri tipi**, inclusi quelli non elencati nel menu (es. emissione KY, KYCard, storni amministrativi, rimborsi, ordini shop): dopo averla creata verifica che non scatti dove non vuoi.
- In produzione non c'è alcuna riga attiva: zero movimenti `portal_fee`.
**Se qualcosa non va:** commissione che sembra "mille volte" troppo alta/bassa → unità errata (centesimi); commissione non applicata → regola disattiva o tipo operazione diverso da quello reale del movimento. Nessun audit sulle modifiche.

### 25. Cashback
**Dove:** Menu *Cashback* · `/admin/cashback`.
**A cosa serve:** regole di sconto restituito a chi paga, **a carico del venditore** (dal 31/08 non paga più la Cassa).
**Come si fa:**
1. **Nuova regola**: **Nome regola \***, **Valida dal** / **Valida fino al**, **Soglia minima (KY) \***, **Percentuale (%) \*** (0,01–100), **Cap massimo (KY)** (vuoto = illimitato), **Tipi di trasferimento validi \*** (Pagamento diretto, Richiesta testo, QR Incasso, NFC, Card NFC fisica, Rata piano rateale, Pagamento API, oppure Tutti i tipi), **Applica a \*** (Tutti, Solo aziende, Solo privati, Utente specifico + utente).
2. Salva, poi attiva/disattiva o elimina (conferma "Eliminare questa regola cashback?"). In questo form gli importi sono in **KY umani** (convertiti in centesimi).
**Come viene applicato (per ogni pagamento):** solo se il movimento è contabilizzato; beneficiario = **chi ha pagato**; il venditore (chi ha incassato) deve essere un'**azienda**, non il conto di sistema, e diverso dal pagante. Se più regole valgono si prende **la migliore (non la somma)**; il cashback non supera l'importo del pagamento; il venditore deve avere **capienza entro il fido** (altrimenti il cashback **non viene erogato**, solo log); il pagamento principale non fallisce mai per colpa del cashback. Audit `cashback.paid` + notifica al beneficiario.
**Attenzione:** l'elenco dei tipi **non include** gli ordini shop (`portal_marketplace_order`), né emissione/KYCard: per averlo sugli ordini devi scegliere **Tutti i tipi**. Cashback sui pagamenti tra privati: mai. Ogni regola vale solo nel periodo di validità. Dopo uno **storno**, il cashback già erogato **non** viene restituito.
**Se qualcosa non va:** cashback non arrivato → controlla in ordine: regola attiva e nel periodo, soglia, tipo movimento, che chi incassa sia un'azienda, capienza del venditore (nel log `CashbackService: cashback non erogato, il venditore non ha capienza entro il fido.`).

### 26. Piani di abbonamento (listino)
**Dove:** `/admin/piani` (nessuna voce di menu: link dalla scheda azienda).
**A cosa serve:** definire i piani che le aziende possono sottoscrivere (canone annuale, se possono vendere nello shop, ecc.).
**Come si fa:** per ogni piano modifica **Nome**, **Canone annuale (EUR/KY)**, **Stile card directory**, **Ordine visualizzazione**, **Descrizione**, **Colore badge** (`#RRGGBB`), spunte **Puo' vendere prodotti nello shop**, **Pagabile anche in KY**, **Attivo (proponibile per nuove sottoscrizioni)** → **Salva modifiche**. Per crearne uno: **Aggiungi nuovo piano** → **Crea piano**. **Elimina** con conferma.
**Attenzione:** il canone si inserisce in unità normali (convertito in centesimi; in KY vale alla pari). Disattivare un piano **non toglie** il piano alle aziende che già lo hanno. Eliminare è bloccato se un'azienda lo usa ("Impossibile eliminare "<nome>": e' usato da almeno un'azienda. Disattivalo invece di eliminarlo."). Esiste anche la rotta di attiva/disattiva rapida (`/admin/piani/{id}/toggle`) ma **non c'è un pulsante** per usarla: si disattiva dal form con la spunta *Attivo*. Audit solo su creazione e modifica. Lo slug (identificativo) si genera dal nome se lasci vuoto.
**Se qualcosa non va:** errore validazione su slug → solo lettere, numeri, trattini e underscore, univoco.

### 27. Bonifici per upgrade piano
**Dove:** `/admin/piani/bonifici` ("Bonifici upgrade piano da confermare"; nessun link nel menu).
**Come si fa:** per ogni bonifico in attesa (azienda, piano di partenza e di arrivo) → **Conferma** (note facoltative max 500) oppure **Rifiuta**. Esiti: "Bonifico confermato. Piano "<piano>" attivato per <azienda>." / "Bonifico rifiutato.".
**Attenzione:** conferma = il piano nuovo viene attivato subito per l'azienda. Rifiuta = pagamento `failed`, nota "Bonifico non ricevuto o non conforme.". Sia Conferma sia Rifiuta chiedono conferma a video ("Rifiutare questo bonifico?"). Nessun audit. Controlla l'arrivo sul conto bancario **prima**.
**Se qualcosa non va:** 422 "Pagamento non in attesa di bonifico." → già gestito. Nessuno viene avvisato dell'esistenza di bonifici da confermare: aprire la pagina periodicamente.

---

## E. Quote del circuito

### 28. Quote — pagina unica e impostazioni dei tre riquadri
**Dove:** Menu *Quote del circuito* · `/admin/quote` (parametri `tab=privati|agenti|aziende`, `stato=`).
**A cosa serve:** decidere **quanto costano** e **cosa si riceve in cambio** le tre quote, tutte indipendenti:
- **Quota di iscrizione — privati**: dovuta dai privati che si registrano **da quando è attiva** (chi era dentro non deve nulla). **Blocca il conto** finché non salda: non può pagare, incassare né acquistare (può vedere il conto e ricaricare).
- **Quota per il codice agente**: la paga chi è approvato come agente, **fra approvazione e firma** del contratto di nomina; senza saldo non può firmare. Non ferma il conto.
- **Quota di apertura conto — aziende**: dovuta dalle aziende registrate da quando è attiva; l'admin può chiederla a una alla volta dalla scheda. **Non blocca il conto**: banner e sollecito email.
**Come si fa:** in ogni riquadro:
1. **Importo (euro)** (in KY vale lo stesso numero, alla pari).
2. Spunta **Quota attiva** (da spenta nessun nuovo iscritto la deve; chi la ha già in carico la deve ancora).
3. Le due leve (funzione 29).
4. **Come si può pagare**: Carta (Stripe), PayPal, Bonifico bancario, Saldo KY.
5. **Salva <nome quota>** (ogni riquadro si salva **da solo**; salvarne uno non tocca gli altri).
**Attenzione:**
- Per **attivare** serve un importo > 0 **e** almeno un metodo acceso, altrimenti: "Per attivare la quota serve almeno un metodo di pagamento acceso." / "Per attivare la quota serve un importo maggiore di zero.". Un metodo non configurato (senza chiavi/IBAN) resta **nascosto** agli utenti anche se acceso ("Non configurato: …"). Il badge **Attiva/Non attiva** dice se la quota *sta davvero* chiedendo qualcosa; un avviso rosso segnala "interruttore acceso ma … non sta chiedendo niente a nessuno".
- **Saldo KY** risulta sempre "configurato" nella pagina (nessun controllo): se i canali KY sono fermi, tienilo spento.
- Se l'importo supera **500,00 KY** (limite giornaliero di fabbrica di un conto) compare l'avviso: chi prova a pagare in KY legge «limite giornaliero raggiunto» e non può; **le quote non sono esenti dai limiti**: va alzato il limite sul conto dell'utente dalla sua scheda.
- Accendere "Saldo KY" significa **creare moneta**: il conto va sotto di quell'importo.
- Le modifiche **non sono registrate in Audit** (da verificare per le singole route).
**Se qualcosa non va:**
- Quota "attiva" ma nessuno la paga → manca importo o metodo eseguibile (vedi avviso rosso).
- Il pagamento con carta non si apre → link **Apri la diagnosi Stripe** (funzione 39).

### 29. Le due leve: "KY restituiti" e "Fido aggiuntivo"
**Dove:** dentro ciascun riquadro di impostazioni (sezione **Cosa riceve chi paga**).
**A cosa serve:** cosa riceve chi paga.
- **KY restituiti a chi paga in euro**: moneta **coniata** dal circuito e accreditata a chi paga la quota in euro. **Non è legata all'importo** (puoi dare meno, uguale o più); `0` = nessuna restituzione, la quota resta solo un incasso. Cambiando l'importo, questo numero **non cambia**.
- **Fido aggiuntivo a chi paga in KY** (spunta): se acceso, chi paga in KY va sotto di quell'importo e il massimale sale dello stesso valore (il fido che aveva resta intero); se spento la quota "mangia" il fido che ha già, e chi non ha fido non riesce a pagare in KY.
**Come si fa:** compila e salva il riquadro. Per una persona singola vedi funzione 33.
**Attenzione:** le tre quote concesse in KY **si sommano** nel massimale del conto. La restituzione in KY è denaro creato: dosarla con cura.
**Se qualcosa non va:** pagamento in KY rifiutato → fido mancante o limite giornaliero (vedi funzione 28).

### 30. Quote — elenco pagamenti (tre schede) e conferma/rifiuto bonifici
**Dove:** stessa pagina `/admin/quote`, sezione **Quote registrate**, schede *Quota di iscrizione — privati*, *Quota per il codice agente*, *Quota di apertura conto — aziende*; filtro **Stato**: In corso, Attesa bonifico, Saldata, Fallita, Annullata.
**Come si fa:** colonne: Utente/Aspirante agente/Azienda, Metodo, Importo (in euro; sotto i KY se pagata in euro), Stato, Data, azioni. Per una riga **Attesa bonifico**: **Conferma** (conferma "Confermi di aver ricevuto il bonifico di X euro? La quota risultera saldata.") oppure **Rifiuta** ("Rifiutare questo pagamento?").
**Attenzione:** Conferma accredita (se previsto) i KY restituiti e chiude la quota; esito "Bonifico confermato: i KY sono stati accreditati.". Rifiuta → pagamento `failed` con nota "Bonifico non ricevuto." (e la quota resta da pagare). Le conferme dei bonifici richiedono che tu abbia **visto** l'accredito in banca.
**Se qualcosa non va:** 422 "Questo pagamento non è in attesa di bonifico." → già gestito. Se Conferma non accredita i KY → apri la scheda utente e il log; non esiste verifica automatica per i bonifici.

### 31. Annulla quota
**Dove:** riga **Saldata** nella tabella pagamenti → **Annulla quota**.
**A cosa serve:** disfare una quota pagata (errore, rimborso concordato): è **l'unico modo corretto** (eliminare il movimento da Movimenti non è più possibile).
**Come si fa:** **Annulla quota** → leggi la conferma. Se la quota era in **euro**: "Annullare questa quota? Torna da pagare, e i KY eventualmente restituiti tornano al conto di sistema." con avviso che **i soldi incassati non vengono rimborsati da qui**. Se era in **KY**: "Il movimento viene stornato, la quota torna da pagare e il fido aggiuntivo di X KY viene tolto.". Esito: "Quota annullata: movimento stornato, quota di nuovo da saldare e fido aggiuntivo rimosso.".
**Attenzione:** i soldi veri (carta/PayPal/bonifico) si rimborsano **a mano** dal pannello del fornitore o dalla banca. Se i KY erano già stati spesi, lo storno porta il conto **sotto il fido**. Tutto in un'unica transazione (annulla pagamento, storna movimento, toglie il fido aggiuntivo).
**Se qualcosa non va:** "Questa quota è già stata annullata." / "Si può annullare solo una quota già saldata." → stato non corretto. "Nessun super admin configurato: lo storno non può essere emesso." → manca un super admin attivo.

### 32. "Salda comunque" / "Verifica e salda" (ripescaggio pagamenti falliti)
**Dove:** riga **Fallita** di un pagamento in euro.
**A cosa serve:** recuperare un incasso vero rimasto non registrato.
**Come si fa:**
- **Verifica e salda** (carta/PayPal): conferma "Chiedo a <Stripe/PayPal> se questo pagamento e stato incassato davvero…"; il sistema interroga il fornitore e salda solo se risulta incassato l'importo corretto. Esito: "Incasso verificato: i X KY sono stati accreditati." (se applicabile).
- **Salda comunque** (bonifico): conferma "Il bonifico di X euro e arrivato davvero sul conto? Qui non c'e nessuna banca da interrogare: dando la quota per saldata stai mettendo la tua firma…".
**Attenzione:** **Salda comunque** compare anche sui bonifici che **tu stesso hai rifiutato** (stato Fallita): è usabile per rimediare a un rifiuto sbagliato, ma anche per errore. Il pagamento **annullato** non si ripesca ("retryOnCancelledMessage"); in KY non c'è nulla da ripescare ("Il ripescaggio vale solo per i pagamenti in euro…"). Ogni tentativo scrive audit `<quota>.credit_retried`.
**Se qualcosa non va:**
- "Stripe non risulta aver incassato questo pagamento: non è stato accreditato niente." → non pagato.
- "PayPal non risulta aver incassato questo pagamento per questo importo: …".
- "Questo tentativo PayPal non è mai arrivato a creare un ordine: non c'è niente da verificare."
- "Per accreditare un bonifico devi confermare di averlo ricevuto."
- "Questa quota risulta già saldata." → già fatto.

### 33. Trattamento per singola persona
**Dove:** scheda utente `/admin/users/{id}` → riquadro della quota.
**A cosa serve:** derogare dalle impostazioni generali per **una** persona/azienda.
**Come si fa:** campi **KY se paga in euro** (vuoto = "come da impostazioni"; `0` = nessuna restituzione) e **Fido se paga in KY** (*Come da impostazioni (sì/no)*, *Sì: il fido che ha resta intero*, *No: la quota mangia il fido che ha già*) → **Salva trattamento**. Esito: "Trattamento della quota aggiornato per <nome>.".
**Attenzione:** vuoto e zero/no **non sono la stessa cosa**: i valori espliciti restano fermi anche se il default cambia domani. Se la quota non è applicabile a quell'utente: errore con messaggio specifico ("trattamento non applicabile"). La restituzione non può essere negativa ("La restituzione in KY non puo' essere negativa.").
**Se qualcosa non va:** nessun effetto visibile → l'utente ha già pagato (il trattamento vale per i pagamenti futuri).

### 34. Richiedere o sospendere una quota a una singola persona
**Dove:** scheda utente → riquadri *Quota di iscrizione* e *Quota di apertura conto*.
**Come si fa:**
- **Richiedi la quota di iscrizione** / **Richiedi la quota di apertura conto**: la mette in carico al singolo utente e lo avvisa per email e notifica ("Quota di X € richiesta a <nome>: è stato avvisato per email e in notifica.").
- **Sospendi la quota di iscrizione**: solo per chi è sul percorso agente (paga il codice agente al suo posto); la quota torna dovuta se rinuncia o se la richiesta viene rifiutata.
**Attenzione:** badge di stato nella scheda: *Saldata il …*, *Da saldare — X KY*, *Sospesa — percorso agente*, *Non dovuta*. Per **disfare** una quota già pagata usa **Annulla quota** (funzione 31), non queste azioni.
**Se qualcosa non va:** "Questo utente non è sul percorso agente: la quota di iscrizione si sospende solo a chi al suo posto paga il codice agente." / "Non c'era niente da sospendere: la quota risulta già sospesa, già saldata, o non dovuta." → nessuna azione necessaria.

### 35. Esonero dalla quota codice agente
**Dove:** scheda utente → riquadro *Quota per il codice agente*.
**A cosa serve:** far firmare la nomina a un aspirante agente senza pagare.
**Come si fa:** scrivi il **Motivo dell'esonero (obbligatorio, min 5, max 500)** → **Esonera dalla quota** (conferma). Esito: "<nome> è esonerato dalla quota per il codice agente: può firmare il contratto di nomina senza pagare. È stato avvisato.". Per tornare indietro: **Revoca l'esonero** (conferma; torna da saldare e l'utente viene avvisato).
**Attenzione:** nessun pagamento viene registrato (non compare fra gli incassi); il motivo è nel registro attività. Se l'agente **ha già firmato** con l'esonero, la quota non si rimette più in carico da qui. Una quota già pagata si disfa da *Annulla quota*.
**Se qualcosa non va:** "Il motivo è obbligatorio/minimo 5 caratteri" → il campo non è valido (nome attributo `motivo`).

### 36. Vecchi indirizzi delle quote
**Dove:** `/admin/quote-iscrizione`, `/admin/quote-codice-agente`, `/admin/quote-apertura-conto` (GET).
**Cosa succede:** reindirizzano a `/admin/quote?tab=…` mantenendo il filtro `stato`. Le azioni (POST) mantengono i vecchi indirizzi e dopo l'esito rimandano lì: nessuna perdita di segnalibri.

---

## F. Integrazioni, diagnostica, comunicazione

### 37. Webhook aziende — consegne
**Dove:** Menu *Log Webhook* · `/admin/webhooks/deliveries`.
**A cosa serve:** vedere gli invii ai webhook configurati dalle aziende e rilanciare quelli falliti.
**Come si fa:** filtri **Webhook**, **Evento**, **Solo falliti** → **Filtra**. Colonne: Data, Azienda, URL, Evento, Codice HTTP, Esito, Azione. **Risposta** mostra la risposta ricevuta; **Retry** rimette in coda l'invio dello stesso evento/payload ("Retry inviato alla coda.").
**Attenzione:** i contatori riuscite/fallite sono **solo della pagina** (50 righe), non del totale. Il retry crea una **nuova** consegna, non aggiorna la vecchia; il job tenta 3 volte con 60 secondi di pausa. Serve il **worker della coda** (cron): senza, il retry resta in attesa. Audit `admin.webhook.retry`.
**Se qualcosa non va:** 404 → il webhook è stato eliminato; nessun invio dopo "Retry" → coda ferma (funzione 44).

### 38. Webhook applicazioni (client OAuth, "Accedi con KMoney")
**Dove:** `/admin/webhooks/applicazioni` (nessun link nel menu).
**Come si fa:** filtri **Applicazione**, **Evento**, **Solo falliti** → **Filtra**; riga con Quando, Applicazione, Evento, Esito, **Risposta**, **Riprova** ("Retry inviato alla coda.").
**Attenzione:** riprova rinvia lo stesso corpo (`body`) memorizzato verso l'indirizzo e il segreto **correnti** del `.env`. Audit `admin.client_webhook.retry`. Se il corpo contiene un timestamp, il destinatario potrebbe rifiutarlo come scaduto (da verificare).
**Se qualcosa non va:** "Il canale di questa applicazione non è configurato: controlla OAUTH_..._WEBHOOK_URL nel .env." → manca URL/segreto dell'app nel `.env`.

### 39. Diagnosi Stripe
**Dove:** `/admin/diagnosi-stripe` (link "Apri la diagnosi Stripe" sotto le impostazioni quote).
**A cosa serve:** capire perché il checkout con carta non parte, in una schermata, **senza toccare conti o KY**.
**Come si fa:** aprila e leggi la tabella **Controllo / Esito**: libreria Stripe installata; chiave segreta e pubblica presenti (mostrate parzialmente: ambiente test/live, tipo `sk_`/`rk_`, primi 8 e ultimi 4 caratteri); segreto webhook; stesso ambiente per le due chiavi; il server raggiunge Stripe e l'account può incassare; file di log scrivibile; estensioni cURL e OpenSSL; versione PHP; OPcache. Il pulsante **Prova anche a creare una sessione di pagamento** crea una sessione di prova da 1,00 € ("Prova tecnica KMoney"): non è un incasso e scade da sola.
**Attenzione:** ogni apertura **scrive una riga di errore** nel log ("Diagnosi Stripe: riga di prova…") per provare la scrivibilità: non è un errore vero (e può arrivare a Sentry). Una chiave ristretta `rk_` può non avere i permessi sui Checkout. Test e live non vanno mescolati.
**Se qualcosa non va:** "NO: la cartella vendor/stripe manca sul server." → libreria non caricata col deploy; "NO: la segreta è test e la pubblica è live…" → rifare le chiavi nello stesso ambiente; "account … incassi NON attivi" → completare l'attivazione dal cruscotto Stripe. (Il webhook Stripe e il CSP risultano già sistemati.)

### 40. Brand & Identità
**Dove:** Menu *Brand* · `/admin/branding`.
**Come si fa:** compila **Nome circuito** (obbligatorio, max 80), **Tagline** (max 160), **Email di contatto**, **Telefono**, **Sito web** (URL completo), **Colore primario** e **Colore accento** (formato `#RRGGBB`), **Testo footer email** (max 255), **Logo** (png/jpg/jpeg/svg, max 1 MB) → salva. Esito: "Branding aggiornato con successo.".
**Attenzione:** il nuovo logo **sostituisce e cancella** il precedente. Audit `admin.branding.update`. Se i colori sono sbagliati (non `#` + 6 caratteri esadecimali) la validazione blocca.
**Se qualcosa non va:** logo non visibile → il collegamento `storage` pubblico (file in `storage/app/public`) può non essere attivo sul server (da verificare).

### 41. Comunicazioni (messaggio massivo)
**Dove:** Menu *Comunicazioni* · `/admin/broadcast` ("Comunicazione massiva").
**Come si fa:** scegli **Segmento destinatari** (Tutte le aziende attive; KYC approvato; KYC in attesa di verifica; Saldo negativo (in debito); Aziende sospese), l'anteprima mostra quante aziende e le prime 5; **Canali** (Email e/o Notifica in-app, almeno uno); **Oggetto** (max 200); **Messaggio** (max 5000) → **Invia comunicazione** (conferma "Confermi l'invio del messaggio al segmento selezionato?"). Esito: "Comunicazione avviata per N aziende.".
**Attenzione:** va **solo alle aziende** e **solo al primo utente** di ciascuna azienda (non a tutti gli utenti, non ai privati). L'invio è un job in coda **senza ripetizione** (1 tentativo): se la coda non gira, non parte; le email fallite vengono solo loggate. Il testo email è testo semplice. Nessun audit né storico degli invii.
**Se qualcosa non va:** "Nessuna azienda trovata per questo segmento." → segmento vuoto; mail non consegnate in massa → limite orario del server di posta (il 1 luglio 2026 furono rifiutate 1068 email su 1068); il job delle Comunicazioni non risulta applicare il freno `mail_max_per_hour` usato dai resoconti mensili (da verificare).

### 42. Assistenza (messaggi di supporto)
**Dove:** Menu *Assistenza* · `/admin/support`.
**Come si fa:** elenco paginato a 20 (colonne #, Da, Oggetto, Data, Stato, Azioni) con contatore dei messaggi aperti. **Leggi** apre il testo; **Risolto** chiude il messaggio ("Messaggio #N segnato come risolto."). Audit `admin.support.resolved`.
**Attenzione:** non c'è risposta dal pannello: serve rispondere all'utente per altra via. Non si può riaprire un messaggio risolto.
**Se qualcosa non va:** nessuna notifica di nuovi messaggi → aprire la pagina periodicamente.

### 43. Moderazione annunci
**Dove:** `/admin/announcements` (nessuna voce di menu).
**Come si fa:** filtri **Cerca titolo o azienda…**, **Tipo**, **Stato** → tabella (Annuncio, Azienda, Tipo, Settore, Stato, Evidenza, Data, Azioni). Dalla riga cambi lo **stato** tra `active`, `suspended`, `expired`, `draft` ("Stato annuncio aggiornato."). Esiste anche un pulsante di eliminazione (conferma "Eliminare questo annuncio?").
**Attenzione:** il cambio stato **non scrive audit** e non avvisa l'azienda. **La ricerca testuale combinata con il filtro Stato/Tipo dà risultati sbagliati** (la condizione sul titolo non è raggruppata): con testo + stato può mostrare annunci di qualsiasi stato.
**Se qualcosa non va:** risultati incoerenti → usa **o** la ricerca **o** i filtri, non insieme. Un operatore di solo backoffice che non ha un conto può ricevere "Il tuo profilo di backoffice non ha un conto associato al circuito…" quando prova a creare un annuncio.

### 44. Scheduler (cosa gira e ogni quanto)
**Dove:** `routes/console.php`; lo fa partire una sola riga cron di cPanel (`schedule:run` ogni minuto). Nessuna pagina admin.
**Elenco lavori:**
| Cosa | Quando |
|---|---|
| Coda (`queue:work --stop-when-empty --tries=3 --timeout=60`) | ogni minuto |
| Pagamenti programmati (`payments:run-scheduled`) | ogni minuto |
| Scadenza richieste di pagamento (QR dinamico) | ogni minuto |
| Promemoria scadenza richieste di pagamento | ogni 5 minuti |
| Avvisi saldo | ogni ora |
| Integrità contabile `--quick` | ogni ora |
| Contesa lock conto sistema | ogni 15 minuti |
| Integrità contabile completa | ogni giorno 02:00 |
| MLM: punti | ogni giorno 03:00 |
| MLM: commissioni | il 1° del mese 02:00 |
| MLM: bonus settimanali | mercoledì 04:00 |
| Rate scadute (`ProcessDueInstallments`) | ogni giorno 06:00 |
| Scadenza tentativi quote (carta/PayPal appesi) | ogni giorno 04:30 |
| Scadenza tentativi ricariche KYCard (24 ore carta/PayPal, 60 giorni bonifici) | ogni giorno 04:45 |
| Scadenza richieste di incasso senza risposta (dopo 15 giorni) | ogni giorno 05:00 |
| Solleciti quota euro ordini shop | ogni giorno 09:00 |
| Solleciti quota di iscrizione/apertura conto | ogni giorno 09:15 |
| Resoconti mensili (estratti conto) | il 1° del mese 00:00 |
I lavori MLM girano **solo se `MLM_ENABLED`** è attivo.
**Se il cron di cPanel si ferma (conseguenze):**
1. **La coda non viene più processata** (il worker è parte dello scheduler): email, notifiche, webhook, comunicazioni massive, push restano in attesa nella tabella `jobs`.
2. Pagamenti programmati e rate non vengono eseguiti; le richieste di pagamento QR **non scadono** automaticamente; non partono avvisi saldo, solleciti, resoconti mensili, MLM.
3. Il controllo integrità non gira: `/health` mostra `accounting_integrity_freshness` in warning dopo 120 minuti (solo con token).
4. **Alla ripartenza** i pagamenti programmati e le rate **arretrati partono tutti insieme** (nessuna finestra temporale minima) con KY spostati davvero e una notifica ciascuno: prima di riaccendere conta l'arretrato: `SELECT COUNT(*) FROM scheduled_payments WHERE status='pending' AND scheduled_at <= NOW();` e `SELECT COUNT(*) FROM payment_plan_installments WHERE status='pending' AND due_date <= CURDATE();`.
5. Il resoconto mensile esce a mezzanotte del 1°, con freno orario sulle email (`MAIL_MAX_PER_HOUR`, default 150); un mese saltato **non viene recuperato** da solo.
**Attenzione:** le frequenze reali **non coincidono con CLAUDE.md** (vedi Incongruenze). Lo stato del cron in produzione oggi è **da verificare** (nei documenti di analisi di settembre risultava spento/rotto). I log dei singoli lavori sono in `storage/logs/` (es. `payments-scheduled.log`, `accounting-integrity.log`, `queue-worker.log`).
**Se qualcosa non va:** email/notifiche che non partono → verifica prima che il cron giri (cPanel → Cron Jobs) e guarda `queue-worker.log` e la tabella `failed_jobs`.

---

## Incongruenze e dubbi trovati

1. **"KY in circolazione" ha tre definizioni diverse.** Dashboard: somma di tutti i saldi dei conti attivi (sistema e negativi compresi, quindi vicina a 0); Circuito KY: somma saldi dei conti attivi non di sistema (positivi e negativi); Emissione KY e Integrità: somma dei **soli saldi positivi** (= |Cassa| + fidi in uso). Il numero in Dashboard rischia di essere fuorviante.
2. **Export CSV movimenti**: il BOM è scritto come testo `ï»¿` invece dei byte `\xEF\xBB\xBF` (l'export Audit è corretto).
3. **Export CSV (movimenti e audit): tipo di ritorno inesistente.** `AdminController::exportCsv` e `AuditController::exportAuditCsv` usano `use Illuminate\Http\StreamedResponse;`, classe che non esiste in `vendor/laravel/framework` (le altre classi del progetto usano quella di Symfony). A runtime è probabile un **TypeError / 500**. **Da verificare in produzione**; fix: sostituire l'`use` con `Symfony\Component\HttpFoundation\StreamedResponse`.
4. **Voci mancanti nel menu laterale**: Piani abbonamento, Bonifici piano, Moderazione annunci, Webhook applicazioni, Diagnosi Stripe. I **bonifici di upgrade piano** non hanno link né notifica: rischio di bonifici dimenticati.
5. **Form Commissioni**: etichette "Min KY / Max KY" e "Valore" in KY ma i campi sono **centesimi interi**; il form Cashback invece converte da KY (incoerenza di unità fra pagine gemelle).
6. **Commissione/cashback `*`**: la regola Default si applica anche a tipi non commerciali (emissione KY, KYCard, storno, rimborsi, ordini shop) perché l'elenco di esclusione include solo cashback, fee, upgrade piano, cassetto MLM e quote. Per il cashback, i tipi selezionabili non comprendono `portal_marketplace_order`: per gli ordini shop serve "Tutti i tipi".
7. **Ripescaggio dopo rifiuto bonifico**: un bonifico rifiutato diventa "Fallita" e mostra **Salda comunque** (quote) o può essere **riprocessato** (KYCard). Comportamento comodo ma facile da usare per errore.
8. **Conferma emissione KY**: il `onclick` del pulsante contiene `getElementById(\'amount\')` fuori da una stringa JS: probabile errore di sintassi, conferma non mostrata. **Da verificare** nel browser.
9. **Integrità — "Cerca →"**: cerca per UUID in Movimenti, ma la ricerca copre solo nomi (e il periodo di default è il trimestre): non trova mai il movimento.
10. **Movimenti — ricerca e paginazione**: niente ricerca per riferimento/UUID/importo; lista senza paginazione.
11. **Storno**: pulsante visibile con "backoffice" ma l'azione richiede `movements.manage` (403 se manca); nessuna protezione sui movimenti di quota (solo l'eliminazione li protegge); si può stornare uno storno; eccezioni del motore (`RuntimeException`) non intercettate → 500; commissioni e cashback del movimento originale non vengono stornati.
12. **Eliminazione movimento**: non risulta il ripristino di ordini shop e quote collegati (da verificare); la selezione multipla si annulla per intero se un movimento è il saldo di un netting.
13. **KYCard — elimina**: il controllo copre solo acquisti `pending`/`completed`; con acquisti `failed`/`refunded` il vincolo di chiave esterna può dare 500. L'accredito `creditKy` scrive saldi e ledger **direttamente** (non da `TransferBookingService`, contro la "regola d'oro" di CLAUDE.md) e il messaggio "Bonifico confermato. X KY accreditati." compare anche se l'accredito è fallito.
14. **NFC — formato seriale**: la scheda mostra "KMY-YYYY-XXXXXX-C" ma il generatore produce `XXXX-XXXX-XXXX-CCCC`.
15. **CLAUDE.md — frequenze scheduler non allineate**: `ProcessDueInstallments` è giornaliero alle 06:00 (CLAUDE.md: ogni ora); `ExpirePaymentRequests` ogni minuto (CLAUDE.md: ogni 5 minuti); `payments:run-scheduled` è un comando, non un job `ProcessScheduledPayments`; `RemindPaymentRequests` ogni 5 minuti.
16. **`Schema::hasColumns`** (usato in `supportsTransferRefunds()` ad ogni richiesta alla pagina Movimenti/Dashboard): su MySQL interroga `information_schema`; l'utente cPanel non vi ha accesso (noto per le migration): se la query fallisce la funzione potrebbe restituire sempre `false` e nascondere Storna (da verificare in produzione; il pulsante Storna oggi compare, quindi probabilmente funziona).
17. **Piani — rotta `toggle`** (`/admin/piani/{id}/toggle`) senza pulsante in interfaccia; il form di modifica gestisce l'attivazione con la spunta **Attivo**.
18. **Webhook — contatori solo di pagina**: successi/fallimenti mostrati contano solo le 50 righe visibili. Il job di retry crea una nuova consegna senza aggiornare la vecchia.
19. **Analytics — `days` non validato** (a differenza di Circuito, dove è limitato 7–365).
20. **Moderazione annunci — ricerca + filtri**: `where(title like) ->orWhereHas(company…)` non raggruppato: con filtro Stato/Tipo restituisce risultati fuori filtro.
21. **Diagnosi Stripe**: scrive una riga `Log::error` a ogni apertura; il controllo "versione" usa `defined('\Stripe\Stripe::VERSION')`, che dà sempre falso (mostra "versione ignota").
22. **Quote — "Saldo KY" sempre "configurato"**: nessun controllo reale; con i canali KY fermi va tenuto spento a mano. Il limite giornaliero di fabbrica (500,00 KY) è una costante nel codice (`LIMITE_GIORNALIERO_DI_FABBRICA = 50000`); le quote sopra quel valore non si pagano in KY se il conto ha il limite standard.
23. **Svuota cache**: nessun audit; possibile effetto sulle sessioni se condividono lo store (da verificare); azzera anche i contatori dei limiti di richiesta.
24. **Comunicazioni**: solo aziende e solo il primo utente per azienda; nessuna traccia/storico; 1 tentativo.
25. **Permessi non uniformi**: alcune pagine controllano il backoffice nel controller, altre solo il middleware; il menu mostra a super admin voci le cui rotte sono aperte anche al backoffice pieno.
26. **Opzione `--fix-log`** letta nel comando `accounting:verify-integrity` ma non mostrata nella firma stampata (da verificare nella dichiarazione completa).
27. **Stato del cron in produzione** non determinabile dal codice (documenti di analisi di settembre: cron spento/rotto, backlog da contare prima di riaccenderlo). Da confermare con Laura.


---

# PARTE III — Shop, ordini e integrazioni

Fonte: codice in `routes/web.php`, `ListingController`, `OrderController`, `OrderService`, `CartController`, `CartService`, viste blade e documenti `ECOMMERCE_INTEGRATION.md`, `KMONEY_WOOCOMMERCE_INTEGRATION.md`, `KMONEY_MAGENTO_INTEGRATION.md`, `FASE1_MOTORE_OAUTH.md`. Dove il codice non basta per essere certi c'è scritto "da verificare".

Convenzioni: gli importi sono in centesimi nel database e in KY con due decimali nei form. Il menu admin è nella barra laterale sinistra; la voce principale **Shop** (icona carrello) apre `/admin/listings` e ha sottovoci: **Moderazione**, **Ordini** (solo accesso pieno), **Gestione ordini**, **Categorie**, **Attributi**, **Offerte**. Le **gift card** hanno una voce propria nel menu laterale, **Gift card** (`/admin/gift-card`, solo accesso pieno): per l'uso vedi `MANUALE_GIFT_CARD.md`. I loro ordini compaiono anche in Gestione ordini, ma **non vanno annullati né stornati dopo la consegna**.

---

## A. Prodotti

### 1. Moderazione prodotti (elenco, filtri, cambio stato)

**Dove:** menu **Shop → Moderazione** — `/admin/listings`.

**A cosa serve:** vedere tutti i prodotti dello shop di tutte le aziende, in qualunque stato, e cambiarne lo stato.

**Come si fa:**
1. Apri **Shop → Moderazione**. In alto quattro contatori: *Prodotti totali*, *Attivi*, *Bozze*, *Sospesi* (sono sempre globali, non cambiano coi filtri).
2. Per cercare usa il campo **Cerca titolo o azienda** e la tendina **Stato** (Tutti gli stati / Attivo / Sospeso / Scaduto / Bozza), poi **Filtra**; **Reset** azzera.
3. La tabella mostra: Prodotto (con n. visite), Azienda, Categoria, Prezzo (KY), Stato, In evidenza (★/☆), Pubblicato da, Data (con "scade gg/mm/aaaa" se c'è una scadenza, in rosso se passata), Azioni.
4. Per cambiare stato usa la tendina colorata nella colonna **Stato**: il cambio parte subito (nessun pulsante di conferma).
5. Azioni per riga: **Modifica**, **Varianti** (con ✓ se il prodotto ha varianti), **Elimina** (chiede conferma "Eliminare questo prodotto?").
6. In alto: **+ Nuovo prodotto per azienda**, **🔥 Offerte della settimana**, **Ordini**, **Vista portale** (apre `/shop`).

**Attenzione:**
- Stati possibili: `Attivo`, `Sospeso`, `Scaduto`, `Bozza`. Solo `Attivo` rende il prodotto visibile e acquistabile; un prodotto Attivo con data di scadenza passata e un prodotto di un'azienda sospesa NON compaiono nel catalogo anche se lo stato dice "Attivo".
- Il cambio di stato non scrive nulla nell'Audit Log e non avvisa l'azienda.
- La colonna "In evidenza" è solo in lettura: nel codice non esiste nessun form che imposti `featured` (vedi Incongruenze).

**Se qualcosa non va:**
- *Cerco un testo e filtro anche per stato, ma compaiono prodotti di altri stati* → la query della ricerca non raggruppa le condizioni (OR senza parentesi) → cerca senza filtro stato oppure filtra a mano la colonna Stato.
- *Il prodotto è "Attivo" ma i clienti non lo vedono* → scadenza (`expires_at`) passata, azienda sospesa, o prodotto "Scaduto/Sospeso/Bozza" → controlla la data sotto "Data" e lo stato dell'azienda in **Aziende**.
- *L'utente senza accesso pieno (ruolo "Gestore Aziende e Prodotti") non vede Ordini* → è voluto: la sottovoce Ordini compare solo con accesso pieno al backoffice.

---

### 2. Nuovo prodotto per conto di un'azienda

**Dove:** **Shop → Moderazione → + Nuovo prodotto per azienda** — `/admin/listings/crea`.

**A cosa serve:** pubblicare nello shop un prodotto o servizio al posto di un'azienda che non lo fa da sola. Compare "esattamente come se l'avesse pubblicato lei".

**Come si fa:**
1. In **Azienda *** cerca e scegli l'azienda (si può solo scegliere tra quelle esistenti, non digitare un nome libero). Se il suo saldo è negativo compare un riquadro giallo e il mix pagamento si blocca su 100% KY.
2. Compila **Titolo prodotto / servizio *** (max 160 caratteri) e **Descrizione *** (max 2000).
3. Scegli **Categoria *** e, se vuoi, **Sotto-categoria** (facoltativa; il menu si adegua alla categoria).
4. **Prezzo totale (KY) *** — si scrive in KY (es. `10,50` oppure `10.50`), step 0,01. Massimo 99.999,99.
5. **Mix pagamento KY/EUR *** — pulsanti: `100% KY`, `75% KY + 25% EUR`, `50% KY + 50% EUR`, `25% KY + 75% EUR`.
6. **Disponibilità *** — `Illimitata` oppure `Limitata` con la quantità (0–999999).
7. **Tipo di consegna / erogazione *** — `Prodotto fisico da spedire` (abilita **Costo di spedizione KY**, opzionale), `Ritiro in sede`, `Servizio (online o in sede)`. Facoltativi: **Nota consegna / erogazione** (max 120), **Contatto diretto (email o telefono)** (max 200).
8. **Foto prodotto**: fino a 6 immagini jpeg/png/webp, max 3 MB ciascuna.
9. **Pubblica prodotto** (oppure **Annulla**). Si torna a Moderazione con il messaggio "Prodotto pubblicato per conto di {azienda}."

**Attenzione:**
- Il prodotto nasce subito in stato **Attivo** (non esiste la bozza da questo form).
- L'azienda deve avere un **conto business principale**; altrimenti: "Questa azienda non ha un conto business principale: impossibile assegnarle un prodotto."
- Prezzo minimo lato server: **1,00 KY** (config `kmoney.shop.min_price_ky` = 100 centesimi, variabile `SHOP_MIN_PRICE_KY`), anche se il campo HTML accetta 0,01. Sotto soglia la quota KY arrotondata può diventare zero e il carrello non sarebbe pagabile.
- Il costo di spedizione si somma una volta per ordine e segue lo stesso mix KY/EUR del prodotto; per ritiro/servizio viene ignorato anche se compilato.
- Il form non scrive nell'Audit Log e non notifica l'azienda.
- Il form NON impedisce di pubblicare per un'azienda che ha raggiunto il tetto massimo (vedi Incongruenze), mentre l'azienda da sola verrebbe bloccata.

**Se qualcosa non va:**
- *"Questa azienda non ha un conto business principale…"* → manca/è un sottoconto → controlla in **Conti** che esista un conto KYB principale per l'azienda.
- *Errore sul prezzo (minimo)* → prezzo sotto 1,00 KY → alza il prezzo.
- *Il campo Mix non permette scelte e dice 100% KY* → l'azienda è in debito (saldo < 0) → è la regola del circuito (vedi voce 5); torna libero quando il saldo è ≥ 0.
- *Foto non caricata* → formato diverso da jpeg/png/webp o > 3 MB, o più di 6 file.

---

### 3. Modifica di un prodotto (anche cambio azienda e gestione foto)

**Dove:** tabella di Moderazione → **Modifica** — `/shop/{id}/modifica` (stessa pagina che usa l'azienda; l'admin vede in più il selettore azienda).

**A cosa serve:** correggere dati, foto, prezzo, mix, scorte; spostare il prodotto a un'altra azienda (solo backoffice).

**Come si fa:**
1. Da Moderazione clicca **Modifica** sul prodotto.
2. Cambia i campi (stessi del form di creazione). **Azienda proprietaria *** è modificabile solo dal backoffice.
3. Foto: nuove foto si aggiungono alle esistenti; per togliere una foto usa il pulsante di eliminazione sulla miniatura (chiede "Eliminare questa immagine?").
4. **Salva modifiche** — oppure **Salva e gestisci varianti** / **Salva e aggiungi varianti** (salva prima e poi porta alla pagina Varianti, con link di ritorno al form).
5. Dopo il salvataggio: se il prodotto è Attivo si va alla scheda, altrimenti si resta sul form (la scheda rimbalzerebbe per i prodotti non attivi).

**Attenzione:**
- Cambiando azienda, le regole KY/EUR applicate sono quelle della **nuova** azienda (deve avere un conto business principale: "Questa azienda non ha un conto business principale: impossibile assegnarle il prodotto."). Con il prodotto gli si spostano anche gli incassi futuri.
- Il campo "scadenza offerta" è nascosto (hidden) e riporta la scadenza già presente: vedi Incongruenze (può bloccare il salvataggio di prodotti con scadenza passata).
- Eliminare un prodotto non controlla ordini aperti né carrelli: gli ordini già fatti restano leggibili (snapshot), nel carrello della gente la riga diventa "Questo prodotto non è più nel catalogo.".

**Se qualcosa non va:**
- *Salvando con una foto il prodotto spariva* → era un bug storico del form annidato (12/08), già corretto.
- *Errore di validazione su un campo che non vedo* → quasi certamente il campo nascosto `expires_at` con data passata → vedi Incongruenze; rimedio: far impostare/azzerare la scadenza dal database oppure ricreare il prodotto (da verificare).
- *Prezzo mostrato 100 volte più piccolo/grande* → storico (bug del 24/07, corretto): il form accetta KY, non centesimi.

---

### 4. Sospendere, riattivare ed eliminare un prodotto (bozza, scaduto)

**Dove:** Moderazione (tendina Stato) e pagina "I miei prodotti"/scheda (`/shop/{id}/status`, pulsante **Sospendi / Riattiva**).

**A cosa serve:** nascondere temporaneamente un prodotto senza cancellarlo.

**Come si fa:**
1. Da Moderazione cambia lo stato con la tendina: `Sospeso` lo nasconde, `Attivo` lo ripubblica; `Bozza`/`Scaduto` sono stati manuali disponibili solo all'admin.
2. Oppure sulla scheda prodotto/"I miei prodotti" usa **Sospendi / Riattiva** (propone solo Attivo/Sospeso). Messaggi: "Prodotto sospeso: non è più visibile nello shop pubblico." / "Prodotto riattivato: torna visibile nello shop."
3. Per eliminare: **Elimina** → conferma → "Prodotto rimosso dallo shop." (cancella anche le immagini).

**Attenzione:**
- Un prodotto sospeso resta visibile al proprietario (e a chi naviga con profilo dell'azienda) nella griglia dello shop, per poterlo riattivare; per tutti gli altri sparisce.
- Sospendere l'**azienda** (voce 27) nasconde i suoi prodotti senza toccarne lo stato: alla revoca tornano com'erano.
- Riattivare con la tendina un prodotto con scadenza passata non lo rende visibile.

**Se qualcosa non va:**
- *Sospeso ma ancora acquistabile da chi ha già il link/carrello* → no: in cassa il prodotto risulta "Questo prodotto non è più disponibile." (la guardia sta nell'ordine, sotto lock).

---

### 5. Mix KY/EUR e regola del conto in debito (blocco al 100% KY e ripristino)

**Dove:** campo "Mix pagamento KY/EUR" dei form prodotto; logica in `Account::syncListingsKyPercentage()`.

**A cosa serve:** un'azienda con saldo negativo può vendere solo al 100% KY, così recupera saldo incassando KY. Quando il saldo torna ≥ 0 i prodotti tornano alla percentuale scelta in origine.

**Come si fa:** non c'è un comando manuale: scatta da solo a ogni variazione del saldo del conto business principale.
1. Saldo < 0: tutti i prodotti dell'azienda non già al 100% vanno al 100%, e la percentuale precedente viene salvata in `desired_ky_percentage`.
2. Saldo ≥ 0: ogni prodotto con `ky_percentage` diverso da quella desiderata viene riportato al valore salvato (25/50/75).
3. Nei form (portale e admin) con azienda in debito è disponibile solo 100% KY, con riquadro giallo di spiegazione; il server forza comunque il 100%.

**Attenzione:**
- Percentuali ammesse: 25, 50, 75, 100 (lo 0%/100% EUR è stato tolto il 12/08/2026).
- Se l'azienda è **al tetto massimo** (saldo ≥ max) il sistema non tocca le percentuali: semplicemente non può pubblicare né vendere.
- Un prodotto **creato mentre l'azienda è in debito** nasce con "percentuale desiderata" = 100: al rientro NON tornerà al 25/50/75 (non c'era uno storico).
- La quota in EUR dev'essere incassabile: se la quota EUR di un ordine è inferiore a 0,50 € l'ordine viene rifiutato ("La quota in euro di questo ordine (x €) è troppo bassa per essere incassata: il minimo è 0,50 €…", config `SHOP_MIN_EURO_QUOTA`).
- Se la quota EUR c'è, il venditore deve avere almeno un metodo di pagamento attivo e configurato (voce 20), altrimenti l'ordine è rifiutato: "Questo venditore non ha ancora configurato un metodo di pagamento per la quota in euro…".
- Il cashback, dal 31/08/2026, è a carico del venditore.

**Se qualcosa non va:**
- *Un'azienda con saldo positivo ha ancora prodotti al 100%* → il prodotto è stato creato in debito (vedi sopra) oppure il saldo non ha ancora generato l'evento di salvataggio → riapri e modifica il prodotto scegliendo la percentuale.
- *Un'offerta della settimana resta con la % KY dell'offerta* → l'offerta ha una propria percentuale, non toccata dalla sincronizzazione (vedi voce 9 e Incongruenze).

---

## B. Catalogo: categorie, attributi, varianti, offerte

### 6. Categorie e sotto-categorie dello shop

**Dove:** **Shop → Categorie** — `/admin/listings/categorie`.

**A cosa serve:** definire le categorie in cui le aziende classificano i prodotti. Struttura a 2 livelli (categoria → sotto-categoria).

**Come si fa:**
1. Apri **Shop → Categorie**. La tabella ha colonne **Ord.**, **Nome / gerarchia**, **Stato**, **Azioni**.
2. Aggiungere: riquadro **Aggiungi categoria** → **Nome**, **Categoria principale (opzionale)** (se la scegli diventa sotto-categoria), **Ordine (0 = primo)** → **Aggiungi**.
3. Modificare: cambia nome/ordine/padre direttamente nella riga → **Salva**.
4. **Disattiva / Riattiva**: la disattivata non è più scelta nei nuovi prodotti ma resta sui prodotti che la usano.
5. **Elimina** (conferma "Eliminare «…»?").

**Attenzione:**
- Il nome deve essere unico (max 120). Lo slug si genera alla creazione e **non cambia mai**: rinominare non scollega i prodotti.
- Eliminazione bloccata se: ha sotto-categorie ("Impossibile eliminare: la categoria ha delle sotto-categorie. Eliminale o spostale prima.") oppure è usata da almeno un prodotto ("Impossibile eliminare: la categoria è usata da almeno un prodotto dello shop.") → in quel caso disattivala.
- Messaggi: "Puoi creare sotto-categorie solo sotto una categoria principale, non sotto un'altra sotto-categoria." e "Una categoria non può essere sotto-categoria di sé stessa."
- Esiste una lista di 17 voci allineata anche a **Settori** e alla bacheca annunci, ma sono tre sistemi separati: cambiare una categoria non cambia gli altri due.

**Se qualcosa non va:**
- *Un'azienda non trova la categoria* → è disattivata o è sotto-categoria di un'altra principale.
- *Il ruolo "Gestore Aziende e Prodotti" non salva* → vedi voce 26: per la categoria deve avere `listings.manage`.

---

### 7. Attributi e valori (Taglia, Colore…)

**Dove:** **Shop → Attributi** — `/admin/listings/attributi`.

**A cosa serve:** definire il vocabolario unico con cui i venditori costruiscono le varianti (evita "Taglia", "taglie", "TAGLIA", "Misura").

**Come si fa:**
1. Apri **Shop → Attributi**.
2. Nuovo attributo: riquadro **Nuovo attributo** → **Nome** (es. Taglia, max 60), **Ordine** → **Aggiungi attributo**. Messaggio: "Attributo «…» aggiunto. Ora aggiungici i valori."
3. Nuovo valore: nel riquadro dell'attributo, campo **Nuovo valore (es. XL)** + ordine → **Aggiungi valore**.
4. Modifica nome/ordine in riga → **Salva**. **Disattiva / Riattiva** per attributi e per valori. **Elimina** con conferma.

**Attenzione:**
- Lo slug dell'attributo non cambia mai.
- Disattivare nasconde l'attributo/valore ai venditori per le nuove varianti, ma i prodotti che lo usano non cambiano.
- Cancellare è consentito solo se non usato: "«X» è usato da prodotti già pubblicati: puoi solo disattivarlo." / "«X» è usato da combinazioni già pubblicate: puoi solo disattivarlo."
- Se non esiste nessun attributo il venditore vede: "Non ci sono ancora attributi disponibili (Taglia, Colore…). Li definisce l'amministratore del circuito…" → creali qui.
- Il ruolo "Gestore Aziende e Prodotti" vede il link **Attributi** ma la pagina risponde 403 (vedi Incongruenze).

**Se qualcosa non va:**
- *Venditore dice che non ci sono taglie* → l'attributo/valore è disattivo oppure non è stato creato.

---

### 8. Varianti di un prodotto (prezzo come differenza, scorte)

**Dove:** Moderazione → **Varianti** (o dal form di modifica "Salva e gestisci varianti") — `/shop/{id}/varianti`.

**A cosa serve:** gestire per conto dell'azienda le combinazioni (es. M rosso) con prezzo e giacenze proprie.

**Come si fa:**
1. Sezione **1. Scegli i valori**: spunta i valori per ciascun attributo → **Genera le combinazioni** (prodotto cartesiano; massimo 200 combinazioni: "Sono troppe combinazioni (N): riduci i valori selezionati.").
2. Sezione **2. Prezzo e disponibilità**: per ogni combinazione compila **Prezzo (KY)** (prezzo pieno, es. 22,00: il sistema lo salva come differenza rispetto al prezzo di listino), **Giacenza** (vuota = illimitata, segnaposto ∞), **Codice** (SKU, facoltativo) → **Salva prezzi e giacenze**.
3. Per riga: **Disattiva / Riattiva** (stato "in vendita"/"spenta") ed **Elimina**.

**Attenzione:**
- Il prezzo reale in cassa = prezzo effettivo del prodotto (listino o prezzo offerta) + differenza della variante, mai sotto zero; il mix KY/EUR è quello del prodotto o dell'offerta attiva. Lasciando il prezzo vuoto la differenza resta quella già salvata (0 per le nuove).
- Con un prodotto a varianti le scorte contano **sulla combinazione**; la scorta del prodotto non viene usata.
- Rigenerare con valori diversi **spegne** (non cancella) le combinazioni non più prodotte; già vendute o no, restano nella pagina per riaccenderle o eliminarle. Se una era nel carrello di qualcuno la cassa risponde "Questa combinazione non è più disponibile."
- Cancellate tutte le combinazioni il prodotto torna "semplice".
- Un delta negativo che porta la quota KY a zero rende la riga non acquistabile: "«…» ha un prezzo troppo basso perché la sua quota in KY sia calcolabile…".

**Se qualcosa non va:**
- *"Scegli una variante prima di acquistare." / "Scegli una variante di questo prodotto prima di acquistarlo."* → il cliente non ha scelto la combinazione.
- *"Combinazione esaurita." / "Disponibili solo N pezzi di questa combinazione."* → giacenza della variante insufficiente → alzala.
- *"Questa combinazione non appartiene a questo prodotto."* → richiesta incoerente (id variante di un altro prodotto), ricaricare la pagina.

---

### 9. Offerte della settimana

**Dove:** **Shop → Offerte** — `/admin/listings/offerte` (nuova: `/admin/listings/offerte/crea`). Vista pubblica: `/shop/offerte`.

**A cosa serve:** mettere in offerta un prodotto già pubblicato con prezzo scontato, % KY dedicata e scadenza.

**Come si fa:**
1. **Shop → Offerte → + Nuova offerta**.
2. **Prodotto *** (solo prodotti Attivi). Sotto compare il prezzo pieno come promemoria.
3. **Prezzo in offerta (KY) *** — deve essere **inferiore** al prezzo pieno e ≥ 1,00 KY.
4. **Percentuale Kmoney dell'offerta *** (in genere 100% KY).
5. **Scadenza offerta *** (data e ora, nel futuro).
6. **Crea offerta**.
7. Per chiuderla prima: nell'elenco, riga attiva → **Termina ora** (conferma "Terminare subito questa offerta? Il prodotto tornerà al prezzo pieno.").

**Attenzione:**
- Una sola offerta attiva per prodotto: crearne una nuova termina la precedente (resta nello storico). Stati nell'elenco: `Attiva`, `Terminata`, `Scaduta`.
- Alla scadenza il prodotto torna al prezzo pieno da solo (nessun job).
- Se l'azienda è in debito la % dell'offerta viene forzata al 100% **solo al momento della creazione**.
- Con varianti, la differenza di ogni variante si somma al prezzo dell'offerta.
- Errore: "Il prezzo in offerta deve essere inferiore al prezzo pieno del prodotto (X KY)."
- Eliminare il prodotto lascia la riga offerta con "Prodotto eliminato".

**Se qualcosa non va:**
- *L'offerta non compare nel catalogo* → prodotto non Attivo, scaduto, azienda sospesa, o scadenza dell'offerta già passata.
- *Sul prodotto in offerta il cliente paga ancora una quota EUR nonostante l'azienda sia ora in debito* → vedi Incongruenze (percentuale dell'offerta non risincronizzata).

---

## C. Ordini (lato admin)

### 10. "Ordini" — vista sui movimenti e storno amministrativo

**Dove:** **Shop → Ordini** (solo accesso pieno) — `/admin/listings/ordini`.

**A cosa serve:** vedere i movimenti di tipo "ordine shop" (kind `portal_marketplace_order`) e stornarli. Non è la pagina degli ordini veri (quella è **Gestione ordini**, voce 11).

**Come si fa:**
1. Filtri: **Cerca prodotto, azienda o cliente**, **Stato** (Contabilizzato / In elaborazione / Respinto = stato del *movimento*), **Filtra**/**Reset**.
2. Colonne: Data, Prodotto (titolo snapshot dell'ordine), Cliente, Azienda venditrice, Importo, Stato, Pagamento EUR (con **Conferma bonifico** se è un bonifico non ancora pagato), Consegna (indirizzo di spedizione), Azioni.
3. **Storna** (appare solo se il movimento è Contabilizzato, non già stornato e entro **30 giorni**): apre il riquadro "Storno ordine" → **Motivazione storno** → **Conferma storno**. Dopo: "Movimento stornato correttamente." e lo stato mostra "↩ stornato".

**Attenzione:**
- Lo storno richiede il permesso `movements.manage` (o super admin). Fuori dai 30 giorni compare "finestra scaduta".
- Lo storno crea un contro-movimento `admin_refund` per l'importo **intero**; se dietro c'è un ordine, le scorte tornano in magazzino e l'ordine passa a "Rimborsato" (`ripristinaScorteDopoRimborso`).
- Lo storno da qui **non** chiude la quota in euro ancora da incassare, **non** avvisa il cliente e non scrive `refund_transfer_id` sull'ordine: per annullamenti e rimborsi con tutti gli effetti usa **Gestione ordini → Annulla ordine / Accetta il reso** (voci 12-13). Vedi Incongruenze.
- Non vengono stornate commissioni né cashback legati al movimento (da verificare).

**Se qualcosa non va:**
- *Aggiornamento database richiesto* ("Il database non ha ancora le colonne per lo storno amministrativo…") → mancano le colonne di storno → applicare lo SQL di aggiornamento su phpMyAdmin.
- *"Questo movimento è già stato stornato." / "La finestra di storno di 30 giorni è scaduta."* → già stornato o troppo vecchio → usare le altre vie (annullamento/reso) se applicabili.

---

### 11. Gestione ordini (stato di consegna, per conto del negozio)

**Dove:** **Shop → Gestione ordini** (e voce **Circuito → Ordini dei negozi** per i profili admin) — `/vendite`; dettaglio `/vendite/{ordine}`.

**A cosa serve:** vedere e far avanzare gli ordini dei negozi come farebbe il venditore.

**Come si fa:**
1. Apri **Gestione ordini**. Con profilo backoffice vedi tutti gli ordini; la tendina **Negozio** (Tutti i negozi) filtra per azienda. Gli ordini aperti stanno in alto (i vecchi per primi), quelli conclusi (Consegnato/Annullato/Rimborsato) in fondo.
2. In alto, riquadri di avviso: "N ordini aspettano di essere preparati" e "N richieste di reso aspettano una risposta".
3. Apri un ordine. Sezione **Stato dell'ordine** ("Correggi"): per ogni stato disponibile c'è un pulsante **Porta a «Stato»**. Se scegli "Spedito" compaiono **Corriere** e **Codice di tracciamento** (facoltativi).
4. Messaggio finale: "Ordine XXXXXXXX: ora è «Stato»."

**Attenzione:**
- Stati: *In attesa del pagamento in euro* → *Pagato* → *In preparazione* → *Spedito* → *Consegnato*; più *Annullato* e *Rimborsato*.
- Il **venditore** può solo avanzare: Pagato → In preparazione / Spedito; In preparazione → Spedito; Spedito → Consegnato. L'**admin** può anche tornare indietro fra Pagato/In preparazione/Spedito/Consegnato (tornando indietro azzera data di spedizione/consegna) e resta scritto nel registro (Audit Log, evento `order.status.changed`, con "per conto del negozio").
- Annullamenti e rimborsi non passano da qui. Un ordine "In attesa del pagamento in euro" non si può spostare a mano: si sblocca confermando il pagamento (voce 14) o annullandolo.
- Quando l'ordine diventa **Spedito** il cliente riceve la notifica "Ordine XXXXXXXX spedito".
- Il numero ordine mostrato è l'inizio (8 caratteri maiuscoli) dell'uuid.
- Gli ordini nati prima della fase B (25/08/2026) sono "ricostruiti" dai movimenti: il prezzo unitario è dedotto, non registrato.

**Se qualcosa non va:**
- *Errore: «Da "X" non si può passare a "Y". Annullamenti e rimborsi non passano da qui: muovono denaro.»* → passaggio non ammesso → usa il pulsante giusto (Annulla) oppure conferma prima l'incasso EUR.
- *Ordine fermo "In attesa del pagamento in euro" ma il cliente dice di aver pagato con Stripe/PayPal* → l'admin non ha un pulsante di forzatura per Stripe/PayPal (solo per bonifico) → fai ricaricare al cliente la pagina del pagamento (il ritorno verifica) e controlla i log (da verificare).

---

### 12. Annullare un ordine (rimborso KY automatico)

**Dove:** dettaglio ordine in **Gestione ordini** → riquadro **Annulla / Annullare questo ordine** — `POST /vendite/{ordine}/annulla`.

**A cosa serve:** annullare per conto del negozio un ordine non ancora partito, restituire i KY al cliente e rimettere la merce in magazzino, tutto in un'unica operazione.

**Come si fa:**
1. Apri l'ordine (deve essere *In attesa del pagamento in euro*, *Pagato* o *In preparazione*).
2. Nel riquadro scrivi **Motivo (lo legge il cliente)** (min 3, max 300 caratteri).
3. Clicca il pulsante di annullamento (bordo rosso).
4. Risultato: ordine "Annullato", messaggio "Restituiti X KY al cliente, merce di nuovo in magazzino."; il cliente riceve notifica "Ordine XXXXXXXX annullato"; Audit Log `order.cancelled`.

**Attenzione:**
- Da *Spedito* in poi non si annulla: "Un ordine già partito non si annulla: il pacco è in viaggio. Se il cliente non lo vuole più, deve aprire un reso quando lo riceve." Il compratore non può annullare da solo (decisione di Laura, 27/08).
- Il rimborso esce dal conto del negozio. Chi lo esegue deve essere super admin o avere `payments.send` su quel conto: altrimenti "Non hai il permesso di muovere denaro dal conto di questo negozio: serve il permesso "pagamenti" oppure un profilo di super admin."
- Regola del fido: il venditore deve avere saldo + fido sufficiente; altrimenti "Per restituire X KY al cliente servono Y KY in più di quelli disponibili (saldo più fido). Ricarica il conto o chiedi un aumento del fido, poi riprova." (nessuna modifica viene salvata: è un'unica transazione).
- La quota in euro non passa dal circuito: se è ancora da incassare viene chiusa ("Annullato"); se era già stata pagata compare l'avviso "Attenzione: la quota di X € era già stata incassata fuori dal circuito — va restituita separatamente." → va restituita a mano dal negozio.
- Commissioni e cashback del movimento originale non risultano stornati dal codice di rimborso (da verificare).

**Se qualcosa non va:**
- *"Questo ordine è già stato annullato o rimborsato."* → già concluso, nessuna azione.
- *"Il conto del venditore di questo ordine non è più raggiungibile: serve l'assistenza del circuito."* → conto non trovato → verifica in **Conti**.
- *Mancano KY al venditore* → vedi sopra: ricarica o aumenta il fido da **Richieste Fido** / scheda azienda e riprova.

---

### 13. Resi (richiesta del cliente, accetta/rifiuta)

**Dove:** dettaglio ordine in **Gestione ordini**, riquadro "Il cliente ha chiesto un reso" — `POST /vendite/{ordine}/reso/{richiesta}`. Il cliente la apre da **I miei ordini** (`/ordini/{ordine}`).

**A cosa serve:** gestire la restituzione di un ordine già spedito/consegnato.

**Come si fa:**
1. Il cliente invia **Invia la richiesta di reso** con **Perché vuoi restituirlo** (min 10, max 500 caratteri). Il venditore (proprietario del conto business principale) riceve la notifica "Richiesta di reso sull'ordine XXXXXXXX".
2. Dall'admin apri l'ordine, leggi la richiesta, scrivi la **Nota per il cliente** (obbligatoria se rifiuti, max 500).
3. **Accetta il reso e rimborsa** → KY restituiti al cliente, merce in magazzino, ordine "Rimborsato". Oppure **Rifiuta** → nessun movimento di denaro.
4. Il cliente riceve "Reso accettato/rifiutato — ordine XXXXXXXX". Audit Log `order.return.decided` (con flag "per conto del negozio").

**Attenzione:**
- Il cliente può chiedere il reso solo se l'ordine è Spedito/Consegnato ed entro **14 giorni** dalla consegna (se la consegna non è registrata: dalla spedizione + 5 giorni di stima). Una sola richiesta aperta alla volta. Errori mostrati: "Il tempo per chiedere un reso su questo ordine è scaduto il gg/mm/aaaa. Puoi comunque scrivere al venditore." / "Puoi chiedere un reso solo dopo che l'ordine è stato spedito." / "Hai già una richiesta di reso aperta su questo ordine: aspetta la risposta del venditore."
- Valgono le stesse regole di permesso e di fido dell'annullamento (voce 12). Una richiesta già chiusa dà "Questa richiesta di reso è già stata chiusa."
- Anche qui la quota EUR già incassata fuori circuito va restituita a parte.

**Se qualcosa non va:**
- *Il cliente non vede il pulsante di reso* → finestra di 14 giorni scaduta, ordine non spedito o reso già aperto.
- *Accettazione bloccata per saldo* → stesso messaggio "servono Y KY in più…" (voce 12).

---

### 14. Quota in euro di un ordine misto (conferma bonifico, solleciti)

**Dove:** **Shop → Ordini**, colonna **Pagamento EUR**; pagina cliente `/shop/ordini/{pagamento}`.

**A cosa serve:** per i prodotti con % KY < 100 la parte in euro si paga fuori dal circuito, sul conto del venditore. L'ordine resta "In attesa del pagamento in euro" finché non è incassata.

**Come si fa:**
1. Il cliente completa l'ordine (i KY escono subito) e va su "Paga € X": sceglie **Stripe**, **PayPal** o **Bonifico** tra quelli configurati dal venditore.
2. Stripe/PayPal: al ritorno il sistema verifica il pagamento e segna "Pagato".
3. Bonifico: il cliente vede le coordinate; il venditore o l'admin, quando i soldi arrivano, clicca **Conferma bonifico** (conferma "Confermi la ricezione di questo bonifico?"). Messaggio: "Bonifico confermato come ricevuto."
4. Quando la quota passa a "Pagato" l'ordine passa da solo a **Pagato** e il venditore può prepararlo.

**Attenzione:**
- Stati della quota: `In attesa di scelta metodo`, `In attesa di conferma`, `Pagato`, `Fallito`, `Annullato`.
- Il pulsante **Conferma bonifico** compare solo quando il cliente ha già scelto il bonifico (altrimenti la conferma risponde errore 400).
- Un comando giornaliero (`shop:solleciti-quota-euro`, ore 09:00) manda **un solo** sollecito email ai clienti con quota ancora "In attesa di scelta metodo" da più di 3 giorni. Richiede che il cron di Laravel (`schedule:run`) sia attivo sul server (da verificare su cPanel).
- Non esiste scadenza automatica: un ordine misto non pagato resta in attesa e tiene bloccate le scorte finché non lo annulli (voce 12).
- La conferma del bonifico non controlla che l'ordine non sia stato nel frattempo annullato (da verificare).

**Se qualcosa non va:**
- *"Bonifico non disponibile per questo venditore."* → metodo disattivato o incompleto (voce 20).
- *"Ordine già pagato."* → già segnato.
- *"Il pagamento non risulta ancora confermato. Se hai completato il pagamento, attendi qualche istante e ricarica la pagina."* → ritorno Stripe/PayPal non ancora verificato → riprovare dopo qualche secondo.
- *"Questo metodo di pagamento non è al momento disponibile per questo venditore." / "Non è stato possibile avviare il pagamento. Riprova o scegli un altro metodo."* → credenziali errate o gateway disattivato → controllare la scheda azienda.

---

### 15. Cosa vede il cliente: carrello, cassa, "Compra ora" (per capire le segnalazioni)

**Dove:** `/shop` (catalogo), `/shop/carrello`, `/shop/carrello/cassa`, `/shop/{prodotto}/acquista/cassa`, `/shop/carrello/grazie`; menu **Circuito → Shop / Carrello (con numerino) / I miei ordini / Offerte della settimana**.

**A cosa serve:** diagnosticare i problemi che l'utente racconta.

**Come si fa (lato cliente):**
1. Dal prodotto: **Aggiungi al carrello** oppure **Acquista** (porta alla stessa cassa con un solo prodotto). Nel carrello: **Aggiorna** quantità, **Rimuovi** (poi **Sì, togli**), **Svuota il carrello**, **Vai alla cassa — X KY**.
2. In cassa: scelta indirizzo (se c'è merce da spedire), **Nota** per il venditore (max 500), casella **Ho letto e accetto i termini di servizio e l'informativa privacy…** (obbligatoria), pulsante **Paga X KY (+ quota EUR)**.
3. Il carrello con più venditori genera **un ordine per venditore** nella stessa transazione: o passano tutti o nessuno.
4. Dopo il pagamento: pagina di conferma, notifica "Ordine XXXXXXXX confermato" al cliente, notifica "Nuovo ordine ricevuto nello shop" al **titolare del conto business principale** del venditore.

**Attenzione:**
- Chi acquista deve essere autorizzato a spendere dal proprio conto (`payments.send`): non serve `marketplace.buy` (vedi voce 26).
- Non si può comprare dalla propria azienda; l'azienda sospesa non compra né vende.
- La spedizione si paga una volta per ordine (la più cara tra i prodotti da spedire).
- Se il saldo non basta il carrello propone "Ricarica" (KY Card) e poi riporta al carrello.
- Le scorte si scalano all'acquisto, non all'inserimento nel carrello.
- Sul bordo, ordine = un solo venditore; la quota KY del movimento è registrata con snapshot (titolo, indirizzo, importi) sull'ordine e sul movimento.

**Se qualcosa non va (messaggi reali che il cliente può riportare):**
- *"Questo prodotto non è più disponibile."* → prodotto sospeso/scaduto/eliminato → verifica stato (voce 1).
- *"Non puoi acquistare un prodotto pubblicato dalla tua stessa azienda."* → acquisto dal proprio negozio → voluto.
- *"Questo venditore non è al momento operativo nel circuito: riprova più tardi."* → venditore sospeso (voce 27).
- *"La tua azienda è sospesa: non puoi effettuare acquisti finché la sospensione è attiva. Contatta il supporto."* → compratore sospeso.
- *"Prodotto esaurito." / "Disponibili solo N pezzi." / "Ne restano solo N."* → scorta insufficiente.
- *"Saldo insufficiente: ti mancano X KY per completare l'ordine."* → saldo + fido inferiore al totale KY.
- *"Questo prodotto va spedito: prima di acquistarlo, completa il tuo indirizzo di spedizione…"* → serve un indirizzo (voce 16).
- *"Per completare l'ordine devi accettare le condizioni di vendita."* → casella non spuntata.
- *"Questo carrello è già stato trasformato in ordine: controlla i tuoi movimenti prima di riprovare."* → doppio clic: l'ordine esiste già, controlla **I miei ordini**.
- *"{Azienda}: {motivo}"* → in un carrello multi-venditore il messaggio nomina l'azienda che ha fatto fallire tutto.
- *Errori da limiti del conto*: "Il pagamento supera il fido disponibile…", "Il pagamento porterebbe il saldo oltre il limite di scoperto consentito…", "Hai raggiunto il limite giornaliero/mensile di uscita…", "…supera il limite massimo per singola operazione…", "Non sei autorizzato a operare su questo conto.", "Entrambi i conti devono essere attivi per procedere.", "L'azienda destinataria non è attiva nel circuito.", "Troppi tentativi falliti in poco tempo. Il conto è stato bloccato temporaneamente per 30 minuti." → si risolvono da **Limiti**, **Richieste Fido**, **Conti**, **Aziende**.

---

### 16. Rubrica indirizzi di spedizione

**Dove:** lato cliente `/profilo/indirizzi` ("I tuoi indirizzi di spedizione"); in cassa.

**A cosa serve:** ogni conto ha fino a **10** indirizzi salvati; uno è il predefinito. L'ordine ne conserva una copia fissa (snapshot).

**Come si fa (cliente):**
1. **Aggiungi** un indirizzo: **Etichetta**, **Nome del destinatario**, **Indirizzo**, **Città**, **CAP** obbligatori; **Provincia**, **Telefono** facoltativi.
2. **Modifica**, **Rendi predefinito**, **Elimina** (messaggio: "Indirizzo eliminato. Gli ordini già fatti restano invariati.").
3. In cassa si può scegliere un indirizzo, oppure compilarne uno nuovo e spuntare il salvataggio in rubrica / predefinito.

**Attenzione:**
- Il primo indirizzo diventa predefinito. Eliminando il predefinito, il più recente prende il suo posto; se non ne restano il profilo si svuota.
- Il predefinito è copiato anche sul conto (campi `shipping_*`), che è ciò che vede il resto del sistema.
- Tetto: "Hai già 10 indirizzi salvati: eliminane uno prima di aggiungerne un altro."
- In cassa per spedire servono almeno "nome del destinatario, via, città e CAP": "Per spedire servono almeno nome del destinatario, via, città e CAP."
- Indirizzi altrui: "Questo indirizzo non appartiene alla tua rubrica." / "L'indirizzo scelto non è nella tua rubrica."
- Cambiare l'indirizzo dopo l'ordine non modifica l'ordine già fatto: la pagina ordine lo dice ("È l'indirizzo scelto al momento dell'ordine e non cambia più").

**Se qualcosa non va:**
- *Il cliente non riesce a ordinare un prodotto da spedire* → indirizzo mancante → deve crearne uno in rubrica.
- *Il cliente ha sbagliato indirizzo dopo l'ordine* → l'admin non ha un campo per correggerlo dall'ordine; va comunicato al venditore (da verificare se serve una procedura SQL).

---

## D. Aziende e bacheca

### 17. Settori azienda

**Dove:** menu **Settori** (solo accesso pieno) — `/admin/settori`.

**A cosa serve:** l'elenco dei settori tra cui le aziende scelgono il proprio nel profilo (e dell'admin nella scheda azienda → settore). Può avere più livelli.

**Come si fa:**
1. Apri **Settori**. Tabella: **Ord.**, **Nome / gerarchia**, **Stato**, **Azioni**.
2. **Aggiungi settore**: **Nome settore**, **Settore padre (opzionale)**, **Ordine (0 = primo)** → **Aggiungi**.
3. Modifica in riga → **Salva**; **Disattiva/Riattiva**; **Elimina** (conferma "Eliminare il settore «…»?").
4. Assegnare il settore a un'azienda: scheda azienda `/admin/companies/{id}` → blocco settore (vale solo l'elenco dei settori attivi foglia).

**Attenzione:**
- Sono selezionabili solo i settori **foglia** e attivi; quelli con figli fanno da raggruppamento.
- Errori: "Impossibile eliminare: il settore ha dei sotto-settori. Eliminali o spostali prima." / "Impossibile eliminare: il settore è usato da almeno un'azienda." / "Un settore non può essere figlio di sé stesso o di un proprio sotto-settore."
- Le aziende conservano il settore **come testo (nome)**, non come id: rinominare un settore non aggiorna le aziende che lo usano (vedi Incongruenze).
- Disattivare un settore lo lascia sulle aziende che lo hanno già, ma non è più scelto da altre.

**Se qualcosa non va:**
- *Un'azienda non ha più il suo settore nei filtri* → il settore è stato rinominato/disattivato → riassegnalo dalla scheda azienda.

---

### 18. Directory aziende (admin), pulsante SHOP, attiva/disattiva

**Dove:** menu **Aziende → Directory** — `/admin/companies`; scheda `/admin/companies/{id}` (**Gestisci**). Lato cliente `/aziende`, dove il pulsante **SHOP** apre `/shop?company={id}`.

**A cosa serve:** controllare chi è in directory (e quindi chi può pubblicare prodotti) e passare ai prodotti di una singola azienda.

**Come si fa:**
1. Filtri: **Cerca** (nome, email, P.IVA, settore), **Piano**, **Stato** (Attive / Non attive / Sospese), **KYC** (Approvato / In attesa / In revisione / Rifiutato), **Settore** → **Filtra**.
2. Colonne utili: Stato (Attiva/Non attiva/Sospesa), KYC, **% Kmoney e stato conto** (badge "⚡ Sottozero" se saldo < 0, "⛔ Massimale" se al tetto), **Prodotti** (conteggio), Annunci, Utenti.
3. Azioni per riga: **Gestisci**, **🔗 Link NFC**, **Attiva** o **Disattiva**. Azioni in blocco: **Attiva / Disattiva / Sospendi / Cambia piano…** su righe selezionate o su tutte le filtrate (richiede conferma).
4. Dalla scheda azienda: **Salva %** (percentuale Kmoney dichiarata: 25-100 o vuota).

**Attenzione:**
- Per pubblicare nello shop l'azienda deve essere **in directory**: stato Attivo **e** KYC Approvato (non guarda la sospensione). Altrimenti: "Per pubblicare prodotti nello shop del circuito la tua azienda deve essere presente nella directory (attiva e con KYC approvato). Contatta l'amministrazione se pensi sia un errore."
- **Attiva** (bulk o singola) azzera anche la sospensione.
- **Disattiva** (stato "Non attiva") impedisce nuovi pagamenti da/verso l'azienda ("L'azienda destinataria non è attiva nel circuito.") ma i suoi prodotti restano nel catalogo (il catalogo controlla solo la sospensione): da verificare e valutare se preferire "Sospendi".
- Il pulsante SHOP lato cliente mostra solo i prodotti di quel venditore, con banner per tornare al catalogo completo.

**Se qualcosa non va:**
- *"Mi dice che non posso pubblicare"* → l'azienda non è Attiva o il KYC non è Approvato → completare KYC in **Verifiche KYC** e attivare.
- *Nel catalogo compaiono prodotti di un'azienda "Non attiva"* → vedi sopra (comportamento da verificare).

---

### 19. Annunci bacheca (moderazione)

**Dove:** `/admin/announcements` (**Moderazione Annunci**). Nel menu non ho trovato un link diretto: si raggiunge scrivendo l'indirizzo (da verificare). Lato utenti: **Circuito → Annunci** (`/annunci`).

**A cosa serve:** moderare gli annunci "Offerta"/"Richiesta" pubblicati dalle aziende.

**Come si fa:**
1. Filtri: **Cerca titolo o azienda**, tendina **Tutti i tipi** (Offerta / Richiesta), tendina **Tutti gli stati** → pulsante di filtro; link di reset.
2. Colonne: Annuncio, Azienda, Tipo, Settore, Stato, Evidenza, Data (e scadenza), Azioni.
3. Cambia lo stato con la tendina nella colonna **Stato** (Active / Suspended / Expired / Draft): parte subito.
4. **Modifica** apre il form del portale; **Elimina** (conferma "Eliminare questo annuncio?").

**Attenzione:**
- Gli stati nella tendina sono mostrati in inglese grezzo ("Active", "Suspended"…).
- Settori degli annunci: elenco fisso di 17 voci nel codice, separato da **Settori** e da **Categorie**.
- Come per i prodotti, la ricerca + filtro stato ha il problema delle condizioni non raggruppate.
- **Elimina** è consentito solo ai super admin (o all'azienda proprietaria): un admin di backoffice non-super riceve 403 (da verificare).

**Se qualcosa non va:**
- *Annuncio sospeso ancora visibile* → ricaricare; la tendina Stato salva solo dopo il cambio.

---

## E. Pagamenti EUR e integrazioni

### 20. Metodi di pagamento EUR per azienda (Stripe, PayPal, Bonifico)

**Dove:** scheda azienda `/admin/companies/{id}` → blocco **💠 Metodi di pagamento EUR**. Lato azienda: `/azienda/pagamenti` (richiede permesso `marketplace.sell`).

**A cosa serve:** ogni azienda incassa la quota in euro sul **proprio** conto/credenziali, mai su un conto Kosmopay. L'admin può configurarli per suo conto.

**Come si fa:**
1. Apri la scheda azienda, scorri a **Metodi di pagamento EUR**: tre card (Stripe, PayPal, Bonifico bancario) con stato **Attivo / Disattivato / Incompleto / Non configurato**.
2. Compila **Etichetta** (opzionale) e i campi del metodo:
   - Stripe: **Chiave segreta Stripe (secret key)** (`sk_live_…` o `sk_test_…`).
   - PayPal: **Client ID PayPal**, **Client Secret PayPal**, **Ambiente** (`Sandbox (prova)` / `Live (reale)`).
   - Bonifico: **IBAN**, **Intestatario conto**, **Banca (opzionale)**, **Note per il pagatore (opzionale)**.
3. **Salva**. Messaggio: "{Metodo} configurato per {azienda}."
4. **Disattiva / Riattiva** per sospendere il metodo senza perdere i dati; **Rimuovi** (conferma) per cancellarlo.

**Attenzione:**
- I campi sensibili (secret key, client secret) non vengono mai ripresentati: lasciando il campo vuoto resta il valore già salvato ("•••• lascia vuoto per non modificare"). Alla **prima** configurazione sono obbligatori. Le credenziali sono salvate cifrate.
- Un metodo è utilizzabile solo se attivo **e** completo (Stripe: secret key; PayPal: client id + secret; Bonifico: IBAN + intestatario). L'IBAN non viene validato nel formato.
- PayPal: la tendina Ambiente parte da **Sandbox**: se la dimentichi su Sandbox i pagamenti non sono reali.
- Gli ordini con quota EUR sono rifiutati finché il venditore non ha almeno un metodo attivo e completo.
- Nessuna voce di Audit Log per la configurazione dei metodi di pagamento (da tenere presente per la tracciabilità).
- Il ruolo "Gestore Aziende e Prodotti" non può usare questo blocco (403, vedi voce 26).

**Se qualcosa non va:**
- *"Questo venditore non ha ancora configurato un metodo di pagamento per la quota in euro…"* → nessun metodo attivo/completo → configurarlo qui.
- *Badge "Incompleto"* → manca una credenziale obbligatoria.
- *Errore "Questo campo è obbligatorio."* su una chiave segreta → prima configurazione senza chiave.

---

### 21. Integrazioni e-commerce: token API

**Dove:** scheda azienda `/admin/companies/{id}` → blocco **🛒 Integrazione e-commerce (plugin WooCommerce)** → sezione **Token API**.

**A cosa serve:** dare a un sito esterno (WooCommerce, Magento) un token per creare richieste di pagamento KY a nome dell'azienda, senza accedere col profilo del negozio.

**Come si fa:**
1. Nel campo **Nome nuovo token (ability read+write)** (precompilato "WooCommerce gg/mm/aaaa") → **Genera token**.
2. Compare un riquadro verde con il token in chiaro: **visibile solo ora**, da copiare nel campo "Token API KMoney" del plugin.
3. Per annullare un token: riga del token → **Revoca**. Il plugin che lo usava smette di funzionare.
4. L'URL base API da incollare nel plugin è mostrato nel blocco: `{app.url}/api/v1`.

**Attenzione:**
- I token creati dall'admin sono `read`+`write`, senza scadenza. L'elenco mostra prefisso (`km_xxxx…`), abilità, data di creazione, ultimo uso, scaduto sì/no.
- Audit Log: `admin.company.api_token_created` / `admin.company.api_token_revoked`.
- Dal token si ricava solo l'hash: se lo si perde bisogna crearne un altro.
- Rate limit documentato: 60 richieste/minuto in generale, 10/minuto su `POST /payment-requests`.

**Se qualcosa non va:**
- *Il plugin riceve 401* → token revocato, copiato male o ability `write` mancante → generarne uno nuovo.
- *Il token non si vede più* → è mostrato una sola volta.

---

### 22. Webhook dell'azienda e log delle consegne

**Dove:** stesso blocco della scheda azienda (sezione **Webhook (payment_request.paid)**) e menu **Log Webhook** (`/admin/webhooks/deliveries`, solo accesso pieno).

**A cosa serve:** KMoney avvisa il sito del cliente quando una richiesta di pagamento è pagata (evento `payment_request.paid`), con firma HMAC.

**Come si fa:**
1. Campo **URL webhook del sito del cliente** (es. `https://sito-cliente.it/?wc-api=wc_gateway_kmoney` per WooCommerce) → **Crea webhook**.
2. Compare il **Secret webhook** in un riquadro verde (solo ora) → incollarlo nel plugin.
3. Per riga: pallino verde/rosso, URL, eventi, n. consegne, errori; pulsanti **Disattiva / Riattiva** (riattivando si azzera il contatore errori) ed **Elimina**.
4. **Log Webhook**: filtri **Webhook**, **Evento**, spunta **Solo falliti**, **Filtra/Reset**. Per ogni consegna: data, azienda, URL, evento, **Codice HTTP**, Esito, e pulsanti **Retry** (rimette l'invio in coda, "Retry inviato alla coda.") e **Risposta** (mostra il corpo della risposta).

**Attenzione:**
- L'unico evento gestito dal form è `payment_request.paid`. Il sito deve rispondere 2xx; con risposte diverse KMoney riprova (fino a 3 volte, secondo la documentazione).
- La firma è l'header `X-KMoney-Signature: sha256=…` calcolata sul corpo con il secret.
- Audit: `admin.company.webhook_created / _enabled / _disabled / _deleted`; `admin.webhook.retry`.
- Solo `http`/`https` validi (campo `url`, max 500 caratteri).

**Se qualcosa non va:**
- *Webhook rosso con errori in crescita* → URL irraggiungibile o secret diverso → verificare nel log il Codice HTTP e il corpo "Risposta"; correggere e fare **Retry**.
- *Webhook disattivato da solo* → troppi errori → correggere e **Riattiva** (azzera il contatore).
- *Il plugin risponde 401 al webhook* → secret non corrisponde a quello generato.

---

### 23. Collegamento WooCommerce / Magento col solo numero di conto (pairing)

**Dove:** scheda azienda → riquadro giallo **🔗 Richieste di collegamento in attesa** (e riga "Collegamenti recenti").

**A cosa serve:** il negoziante inserisce nel plugin solo il numero di conto (`KYB`/`KYP` + 13 caratteri); l'admin approva e token API + webhook vengono consegnati automaticamente al plugin.

**Come si fa:**
1. Il plugin invia la richiesta (endpoint pubblico `POST /api/v1/ecommerce/pairings`, rate limit 10/min). Compare nel riquadro: host del sito, numero di conto, piattaforma, data e URL.
2. Verifica che sito e conto siano quelli giusti e clicca **Approva** (conferma "Approvare il collegamento di {host}? Verranno creati token API (read+write) e webhook per questa azienda.") oppure **Rifiuta**.
3. Alla successiva apertura/salvataggio della pagina impostazioni del plugin, questo ritira da solo token e secret (consegna una tantum protetta da claim secret). Stato nelle righe "Collegamenti recenti": `approvato (in attesa del plugin)` poi `collegato ✔`, oppure `rifiutato`.

**Attenzione:**
- La richiesta è accettata solo se il numero di conto ha formato valido e appartiene a un conto di un'azienda (non conto di sistema).
- Una nuova richiesta per lo stesso sito+conto sostituisce quella ancora in attesa.
- Approvare crea il token `Plugin {Piattaforma} — {host}` (read+write) e un webhook su `payment_request.paid`; resta traccia in Audit Log (`admin.company.ecommerce_pairing_approved / _rejected`; il plugin scrive `ecommerce.pairing_requested / _claimed`).
- Il token/secret sono ritirabili **una sola volta**: se il plugin non li salva, serve revocare tutto e rifare il collegamento (o generare token e webhook a mano, voci 21-22).
- Moduli: WooCommerce plugin v2.2.0 (cartella `integrations/woocommerce/kmoney-payment/`); modulo Magento 2 (`Kmoney_Payment`, `platform: "magento"`), stesso flusso.
- Il rimborso di ordini WooCommerce/Magento va fatto a mano lato KMoney (non automatico, da documentazione).

**Se qualcosa non va:**
- *"Numero di conto non valido: il formato è KYB (o KYP) seguito da 13 caratteri."* → il negoziante ha scritto male il numero.
- *"Nessun conto KMoney trovato con questo numero. Controlla il numero di conto o contatta l'assistenza del circuito."* → conto inesistente/di sistema.
- *"Questa richiesta di collegamento è già stata gestita."* → hai già approvato/rifiutato; ricarica la pagina.
- *Il plugin resta "in attesa"* → apri e salva le impostazioni del plugin per far partire il ritiro.
- *Il cliente non può pagare in KY dal sito perché il conto del venditore è in debito* → il plugin forza il 100% KY (campo `is_in_debit`, cache 5 minuti).

---

### 24. "Accedi con KMoney" (SSO OAuth2) e mandati di pagamento

**Dove:** nessuna pagina admin dedicata. Configurazione in `config/oauth.php` + `.env` (`OAUTH_KSHOP_*`). Lato utente: consenso `/oauth/authorize`, mandato `/oauth/mandate`, gestione in **`/profilo/app-collegate`**.

**A cosa serve:** permettere a un'applicazione esterna del circuito (kshop, **oggi in pausa**: lo shop è dentro kmoney-app) di identificare l'utente e, se concesso, addebitargli KY "con un clic" entro un tetto.

**Come si fa (amministrazione):**
1. Per attivare un client: valorizzare nel `.env` `OAUTH_KSHOP_CLIENT_ID`, `OAUTH_KSHOP_CLIENT_SECRET`, `OAUTH_KSHOP_REDIRECT_URIS` (separati da virgola), e per i webhook `OAUTH_KSHOP_WEBHOOK_URL` / `OAUTH_KSHOP_WEBHOOK_SECRET`. Lasciando vuoto il Client ID il client non esiste.
2. Valori principali: codice autorizzazione 60 s, token di accesso 1 ora, refresh token 30 giorni, flusso `authorization_code` con PKCE S256 obbligatorio, scope `profile`, `account.read`, `orders.write`, `mandate`.
3. Mandato: tetto di default 50,00 KY (minimo 1,00, massimo 1.000,00 KY), scadenza 12 mesi, conferma pagamenti in sospeso 30 minuti, antifurto: oltre 10 addebiti in un'ora il mandato si **sospende da solo**.
4. L'utente può **Revocare** (senza step-up), **cambiare il tetto** e **riattivare** (con step-up di sicurezza): "spegnere dev'essere sempre più facile che accendere".

**Attenzione:**
- Niente Passport: motore scritto in casa; codici e token salvati solo come SHA-256; riusare un codice o un refresh già speso revoca l'intera catena.
- Il mandato non è un abbonamento: non autorizza addebiti ricorrenti, solo un tetto per singola transazione.
- Esiti dell'addebito: 200 fatto; 402 serve la conferma dell'utente (motivi: `amount_above_limit`, `seller_not_authorized`, `mandate_suspended`, `limit_exceeded`…); 422 richiesta non valida.
- Il consenso richiede tutta la catena del portale e `not.suspended`: un utente di un'azienda sospesa non può collegarsi.
- Con kshop in pausa non è prevista operatività: nulla da fare finché non si riattiva.

**Se qualcosa non va:**
- *"Il canale di questa applicazione non è configurato: controlla OAUTH_..._WEBHOOK_URL nel .env."* (da Retry in Webhook applicazioni) → manca URL/secret nel `.env`.
- *L'utente non vede il consenso* → non ha completato verifica email/2FA/onboarding/contratto, oppure l'azienda è sospesa.
- *Mandato "sospeso"* → antifurto (più di 10 addebiti/ora) → l'utente lo riattiva da App collegate.

---

### 25. Webhook applicazioni (consegne verso kshop)

**Dove:** `/admin/webhooks/applicazioni` ("Webhook applicazioni"). Non l'ho trovato nel menu laterale: URL diretto (da verificare).

**A cosa serve:** vedere le consegne di eventi (es. cambio stato commerciale di un'azienda) verso le applicazioni del circuito, e rilanciarle.

**Come si fa:**
1. Filtri per **client**, **evento**, **Solo falliti**, **Reset**.
2. Per ogni consegna riprova con **Retry** (rimette in coda lo stesso corpo con firma HMAC-SHA256).

**Attenzione:**
- Il rilancio richiede che il canale sia configurato nel `.env` (vedi voce 24).
- Audit: `admin.client_webhook.retry`.
- Gli eventi nascono, tra l'altro, quando cambiano saldo, massimale o stato del conto (es. `company.trading_status_changed`): serve a tenere allineati i cataloghi esterni.

**Se qualcosa non va:**
- *Tante consegne fallite* → endpoint dell'app non raggiungibile (kshop in pausa) → ignorare finché kshop non è attivo, oppure svuotare il canale nel `.env`.

---

## F. Permessi e sospensioni

### 26. Permessi comprare/vendere e ruolo "Gestore Aziende e Prodotti"

**Dove:** **Ruoli → Permessi** (`/admin/roles`).

**A cosa serve:** capire chi può pubblicare, vendere e gestire lo shop.

**Come si fa / cosa dice il codice:**
1. `marketplace.sell` → può **pubblicare prodotti** e **configurare i metodi di pagamento EUR** dell'azienda (anche dalla pagina `/azienda/pagamenti`). I ruoli `owner`, `admin`, `treasurer`, `company-manager` lo ricevono dal ruolo; i profili privati no.
2. `marketplace.buy` → conta solo per far comparire alcune voci (es. "Il mio piano", "Ordini ricevuti" insieme a un'azienda). **Non è il permesso che consente di comprare**: sfogliare lo shop, riempire il carrello e passare in cassa è aperto a chiunque sia nel portale; per pagare serve il permesso di inviare dal conto (`payments.send`).
3. Gestione completa del backoffice: `backoffice.access` + `backoffice.full` (o super admin). Il ruolo ristretto "Gestore Aziende e Prodotti" ha solo `backoffice.access`.

**Attenzione:**
- Il ruolo ristretto può usare solo queste rotte admin: con `companies.read` elenco e scheda azienda e KYC; con `companies.manage` indirizzo, sospensione/attivazione, broker, piano, % Kmoney, **token e webhook e-commerce**, pairing, approvazione KYC; con `listings.read` Moderazione, Categorie, Offerte; con `listings.manage` creazione prodotto, stato, categorie, offerte.
- **Non** gli sono aperti: Attributi, Settori, Annunci, Metodi di pagamento EUR della scheda azienda, Ordini (movimenti), Log Webhook. Il link **Attributi** però compare nel menu e dà 403 (vedi Incongruenze).
- Modifica/elimina/sospendi prodotto e **Gestione ordini** (`/vendite`) usano il solo controllo "può accedere al backoffice": il ruolo ristretto li usa. Per annullare/rimborsare però servono super admin o `payments.send` sul conto del negozio (altrimenti il messaggio "Non hai il permesso di muovere denaro…").

**Se qualcosa non va:**
- *Un utente "non vede il pulsante Pubblica prodotto"* → mancano `marketplace.sell`, oppure azienda fuori directory, oppure conto al tetto massimo ("Il tuo conto ha raggiunto il tetto massimo: per ora puoi solo acquistare, non vendere…").
- *"Non hai i permessi per pubblicare prodotti."* → manca `marketplace.sell`.
- *403 su una pagina admin* → il ruolo non include quella rotta (vedi elenco).

---

### 27. Sospensione di un'azienda e ordini già aperti

**Dove:** scheda azienda `/admin/companies/{id}` → blocco **Stato account** → **Sospendi account** / **Rimuovi sospensione**; in blocco da **Directory → Sospendi**.

**A cosa serve:** fermare il commercio di un'azienda (es. verifica frode) senza bloccarle l'accesso.

**Come si fa:**
1. Apri la scheda azienda, campo **Motivo sospensione (opzionale)** → **Sospendi account** (conferma). Per riattivare: **Rimuovi sospensione** (conferma "Riattivare questa azienda?").
2. In blocco: Directory → seleziona aziende → azione **Sospendi** (non ha campo motivo).

**Attenzione:**
- Decisione di Laura (26/08/2026): la sospensione **congela il commercio, non l'accesso**. L'azienda può ancora entrare nel portale, vedere conti e movimenti e **onorare gli ordini già presi**; non vende e non compra più nulla di nuovo. I suoi prodotti spariscono dal catalogo, dalle offerte e dagli "in evidenza" senza cambiare stato: alla revoca tornano com'erano.
- Gli ordini già aperti restano vivi (si possono spedire, annullare, gestire i resi) e le quote in euro già aperte restano saldabili.
- Messaggi ai clienti: "Questo venditore non è al momento operativo nel circuito: riprova più tardi." / "La tua azienda è sospesa: non puoi effettuare acquisti finché la sospensione è attiva. Contatta il supporto."
- Audit Log: `admin.company.suspend` / `admin.company.unsuspend`.
- Il blocco dell'**accesso** (disconnessione) esiste solo sulle pagine "Accedi con KMoney" (middleware `not.suspended`). Il testo del riquadro ("bloccare l'accesso al portale… Gli utenti verranno disconnessi") non corrisponde al comportamento (vedi Incongruenze).

**Se qualcosa non va:**
- *Dopo "Sospendi account" compare una pagina d'errore* → il redirect punta a una rotta che non esiste (`admin.company.show`); la sospensione **è stata salvata comunque** → ricarica `/admin/companies/{id}` per verificare lo stato (da verificare in produzione; vedi Incongruenze).
- *L'azienda sospesa dice di non poter più vendere/comprare* → è il comportamento voluto.
- *Ordine aperto di un'azienda sospesa non si completa* → controlla se serve annullarlo (voce 12) o far saldare la quota EUR (voce 14).

---

### 28. Notifiche e tracce create dallo shop (riepilogo per l'assistenza)

**Dove:** non è una pagina: riepilogo utile quando un utente dice "non mi è arrivato nulla" o l'admin cerca chi ha fatto cosa.

| Evento | Chi riceve | Traccia |
|---|---|---|
| Ordine completato in cassa | Cliente: "Ordine XXXXXXXX confermato"; venditore (titolare del conto business principale): "Nuovo ordine ricevuto nello shop: {prodotto}" | movimento + ordine |
| Ordine spedito | Cliente: "Ordine XXXXXXXX spedito" | Audit `order.status.changed` |
| Ordine annullato | Cliente: "Ordine XXXXXXXX annullato" (con motivo) | Audit `order.cancelled` |
| Reso richiesto | Venditore (titolare): "Richiesta di reso sull'ordine XXXXXXXX" | Audit `order.return.requested` |
| Reso deciso | Cliente: "Reso accettato/rifiutato — ordine XXXXXXXX" | Audit `order.return.decided` |
| Quota EUR ferma da 3 giorni | Cliente: un solo sollecito email | colonna `euro_reminder_sent_at` |
| Creazione/modifica/stato/eliminazione prodotti, categorie, attributi, offerte, settori | nessuno | nessun Audit Log |

**Attenzione:**
- Gli avvisi vanno solo al **titolare del conto business principale** del venditore, non a tutti gli utenti dell'azienda. Se non c'è un titolare, l'avviso non parte (nessun errore visibile).
- Gli errori di invio notifica non bloccano l'operazione: finiscono nel log (`order.placed.notify_failed`, `marketplace_order.notify_failed`, `order.cancelled.notify_failed`…).
- Le notifiche rispettano le preferenze dell'utente (email, web push, ecc.).

**Se qualcosa non va:**
- *Il venditore dice di non aver ricevuto la notifica* → controllare chi è il titolare del conto business principale e la sua email; vedere il log degli errori.

---

## Incongruenze e dubbi trovati

1. **Sospendi/Rimuovi sospensione: redirect verso rotta inesistente.** `CompanyController::suspendCompany()` e `unsuspendCompany()` finiscono con `route('admin.company.show', …)`, ma la rotta si chiama `admin.companies.show`. Dopo il salvataggio dovrebbe comparire un errore 500 (RouteNotFoundException), anche se la sospensione è già stata scritta. In più il messaggio usa la chiave di sessione `success` invece di `portal_success`. L'azione dall'elenco in blocco, invece, usa `back()`. Da verificare in produzione.
2. **Testo del riquadro "Stato account" non allineato alla decisione.** Dice che sospendere blocca l'accesso al portale e disconnette gli utenti; il codice non lo fa (il middleware `not.suspended` è sulle sole rotte OAuth). Il comportamento corretto è quello "congela il commercio, non l'accesso".
3. **Ricerca + filtro stato in Moderazione prodotti e Moderazione annunci.** La clausola `where(titolo) OR whereHas(azienda)` non è raggruppata e il filtro Stato viene aggiunto con AND: la precedenza degli operatori fa uscire risultati non coerenti col filtro.
4. **Pubblicare "per conto" di un'azienda al tetto massimo.** `adminStore` non blocca (le percentuali ammesse vuote ricadono su tutte); il commento nel codice dice "vendita bloccata". Il portale invece blocca l'azienda.
5. **Campo nascosto `expires_at`** nel form di modifica prodotto: viene rimandato col valore salvato e validato `after:today`. Un prodotto con scadenza passata (o di oggi) dovrebbe non poter essere salvato senza un errore su un campo invisibile. Da verificare.
6. **"In evidenza" non impostabile da interfaccia.** Il campo `featured` è validato e mostrato (★) ma non esiste input nei form né pulsante in Moderazione: si imposta solo via database. L'ordinamento del catalogo e la fascia "in primo piano" lo usano.
7. **Prezzo minimo.** Il server richiede ≥ 1,00 KY (`SHOP_MIN_PRICE_KY`=100), mentre i campi HTML dichiarano `min=0.01`: l'errore compare solo all'invio.
8. **Due modi di rimborsare lo stesso ordine con effetti diversi.** Lo "Storna" di **Ordini** (movimenti, finestra 30 giorni, permesso `movements.manage`) chiude solo movimento + scorte + stato; **Annulla/Accetta reso** da Gestione ordini applica anche la regola del fido, chiude la quota EUR, registra `refund_transfer_id`, avvisa il cliente. Consiglio operativo: usare sempre Gestione ordini.
9. **Commissioni e cashback non stornati.** `refundMerchant()` e lo storno amministrativo non invertono commissioni (`portal_fee`) né cashback del movimento originale (il cashback dal 31/08 lo paga il venditore). Da verificare l'effetto contabile.
10. **Offerta e debito.** `syncListingsKyPercentage()` aggiorna solo `ky_percentage` dei prodotti; l'offerta usa la propria `offer_ky_percentage` (forzata a 100 solo alla creazione). Se l'azienda va in debito dopo, l'offerta potrebbe restare con quota EUR. Da verificare.
11. **Prodotto creato in debito → % "desiderata" = 100.** Al rientro del saldo non torna a 25/50/75: va riscelta a mano.
12. **Settori salvati come testo.** Rinominare un settore lascia le aziende col vecchio nome (poi il nome non esiste più tra i selezionabili); il controllo "usato da un'azienda" in cancellazione funziona sul nome.
13. **Ruolo ristretto: link visibili ma rotte negate.** Nel menu Shop il link **Attributi** non dipende dall'accesso pieno, ma `admin.listing-attributes.*` non è fra le rotte consentite al ruolo "Gestore Aziende e Prodotti" → 403. Lo stesso per Settori/Metodi di pagamento EUR della scheda azienda.
14. **Permesso `marketplace.buy`.** Non governa l'acquisto (nessuna rotta shop lo richiede; conta `payments.send`). Nel menu il blocco "Ordini ricevuti" usa `marketplace.buy` OR `marketplace.sell` insieme alla presenza di un'azienda.
15. **Azienda "Disattiva" ≠ "Sospendi".** "Non attiva" blocca i pagamenti da/verso l'azienda a livello di motore ("L'azienda destinataria non è attiva nel circuito.") ma il catalogo nasconde solo le aziende **sospese**: i prodotti di un'azienda "Non attiva" restano visibili e acquistabili solo fino al momento del pagamento. Da verificare.
16. **Annunci: voce di menu e stati.** `/admin/announcements` e `/admin/webhooks/applicazioni` non risultano linkate nel menu laterale; gli stati annuncio sono mostrati in inglese (`ucfirst`); l'eliminazione è riservata ai super admin.
17. **Conferma bonifico** (`PaymentController::confirmBankTransfer`) non verifica che il pagamento non sia annullato e non ha una controparte per Stripe/PayPal: se l'ordine è stato annullato la quota può risultare "Pagato" e l'ordine resta "Annullato"; se Stripe/PayPal non conferma, l'admin non ha un pulsante di forzatura.
18. **Solleciti quota EUR.** Il comando è programmato alle 09:00 (`routes/console.php`); su hosting condiviso dipende da un cron `schedule:run` attivo (non verificabile da codice). Non esiste scadenza automatica degli ordini in attesa del pagamento in euro: le scorte restano impegnate.
19. **Termini di vendita.** La casella in cassa rimanda ai termini di servizio e alla privacy generali, non a condizioni di vendita del singolo venditore (il messaggio d'errore però parla di "condizioni di vendita").
20. **Scorte con varianti.** Se un prodotto ha varianti, `stock_quantity` del prodotto è ignorata (conta la giacenza di ogni combinazione; vuota = illimitata). Chi imposta "Limitata" sul prodotto e poi crea le varianti può credere di avere un limite che non c'è.
21. **Eliminazione prodotto** senza controllo su ordini aperti, carrelli, offerte attive; gli ordini sopravvivono con snapshot, ma le righe nei carrelli diventano "Questo prodotto non è più nel catalogo.".
22. **Modifica indirizzo di un ordine già creato.** Non esiste una funzione admin: l'indirizzo dell'ordine è uno snapshot. Se serve correggerlo, procedura SQL su phpMyAdmin (campi `shipping_*` della tabella `orders` e del movimento) — da verificare/valutare con attenzione.
23. **Produzione e migrazioni.** Eventuali nuove colonne (es. storno amministrativo, `euro_reminder_sent_at`, tabelle ordini) si applicano via SQL su phpMyAdmin; se la pagina Ordini avvisa "Il database non ha ancora le colonne per lo storno amministrativo…" manca l'aggiornamento schema.


---

# PARTE IV — Agenti (MLM)

Tutto ricavato dal codice di `kmoney-app` (controller `app/Http/Controllers/Admin/Mlm*.php`, servizi `app/Services/Mlm*.php`, viste `resources/views/admin/mlm/`, `routes/web.php`, `routes/console.php`). Dove il codice non basta a stabilire il comportamento in produzione e' scritto "da verificare".

---

## 0. Prerequisiti e dove si trova l'area MLM

### Interruttore MLM e permessi

**Dove:** variabile `.env` `MLM_ENABLED` (config `config/kmoney.php` → `kmoney.mlm_enabled`); menu laterale del backoffice, voce **MLM Agenti**.

**A cosa serve:** l'area MLM esiste solo dove il flag e' acceso. In produzione: **kosmopay.it ON, kmoney.it OFF**.

**Come si fa:**
1. Su kosmopay.it apri il menu laterale: la voce **MLM Agenti** ha sotto: **Albero**, **Assegna clienti** (con numerino dei clienti senza agente), **Richieste agente** (numerino delle richieste in attesa), **Liquidazioni**, **Report guadagni**, **Segnalazioni aziende** (numerino delle segnalazioni in attesa).
2. **Impostazioni qualifiche**, **Simulatore compensi**, **Albero agenti**, **Liquidazioni EUR** e **Assegna clienti** si raggiungono anche dai pulsanti in alto nella pagina **MLM — Agenti** (`/admin/mlm`). Le impostazioni e il simulatore NON hanno voce propria nel menu: si arriva solo da quella pagina.

**Attenzione:**
- Con `MLM_ENABLED` spento tutte le rotte `/admin/mlm*`, `/admin/mlm-*` e `/admin/segnalazioni-aziende` rispondono **404** (non 403) e la voce di menu sparisce. I job schedulati MLM non girano.
- Il blocco di menu MLM e' mostrato solo a `is_super_admin` (vedi `layouts/portal.blade.php`). Le rotte pero' accettano chiunque abbia accesso pieno al backoffice (`canAccessBackoffice()` + middleware `backoffice`): un "Backoffice Operator" non super admin raggiunge le pagine digitando l'URL ma non vede la voce di menu.
- Il ruolo ristretto **Gestore Aziende e Prodotti** (ha `backoffice.access` ma non `backoffice.full`) riceve 403 su tutto l'MLM: le rotte non sono nell'elenco `ALLOWED_ROUTES_BY_PERMISSION` di `EnsureCanAccessBackoffice` (A7 chiuso il 31/08).
- Quote codice agente e bonus segnalazione NON dipendono dal flag MLM (le rotte portale `/mlm/quota-codice` sono fuori dal gruppo `mlm.enabled`; `ReferralBonusService` e' indipendente).

**Se qualcosa non va:**
- "Non vedo MLM nel menu" → sei loggato su kmoney.it (flag spento) oppure non sei super admin → usa kosmopay.it / un super admin.
- 404 su `/admin/mlm` → flag spento su quell'installazione.

---

## 1. Panoramica agenti

### MLM — Agenti (elenco)

**Dove:** menu **MLM Agenti** → `/admin/mlm`.

**A cosa serve:** elenco di tutti gli utenti con `mlm_role = agente`, ordinati per data di attivazione (piu' recenti prima), 30 per pagina; punto di partenza per quasi tutte le azioni MLM.

**Come si fa:**
1. In alto tre riquadri: **Agenti totali**, **Clienti totali**, **Clienti senza agente** (cliccabile: porta a **Assegna clienti** gia' filtrato su "non assegnati"; rosso se > 0).
2. Filtro: campo **Cerca** (nome o email) e menu **Qualifica** (Start…Manager) → pulsante **Filtra**; **Azzera** per togliere i filtri.
3. Colonne: Agente, Qualifica, **Punti attivi** (con "(di cui +N omaggio)" se ci sono punti omaggio), Clienti, Attivato il, link **Dettaglio →** (scheda agente).
4. Pulsanti in alto: **Assegna clienti**, **Albero agenti**, **Liquidazioni EUR**, **Simulatore compensi**, **Impostazioni qualifiche**.
5. In fondo c'e' il riquadro **Assegna punti/agenti omaggio agli agenti selezionati** (vedi sezione "Punti omaggio").

**Attenzione:** le spunte valgono solo per gli agenti visibili nella pagina corrente (30). "Richieste agente", "Report guadagni" e "Segnalazioni aziende" non hanno pulsante qui: si usano dal menu laterale.

**Se qualcosa non va:** un agente non compare → il suo `mlm_role` non e' ancora `agente` (la firma del contratto di nomina e' l'atto che lo rende agente: vedi "Richieste agente").

### Scheda agente

**Dove:** `/admin/mlm/{utente}` (link **Dettaglio →**, oppure dal popup dell'albero **Scheda agente**, oppure da Utenti → scheda utente → "Vai al dettaglio agente →").

**A cosa serve:** diagnosi completa di un agente: sponsor, codice agente (`Kxxxxx`), qualifica, stato BasiQ, requisiti, colonne, ledger punti, omaggio, bonus, clienti.

**Come si fa (cosa leggere):**
1. Intestazione: email, **Sponsor** (o "— (radice albero)"), **Codice agente**, pulsanti **Albero**, **Sposta sponsor**, **Promuovi agente**, pillola qualifica e pillola BasiQ (**BasiQ ✓ data** / **Non ancora BasiQ — entro il …** / **Non BasiQ — finestra scaduta il …** / **Non BasiQ — non attivato**).
2. Riquadri: Punti attivi, Clienti diretti, Colonne (1° livello), Attivato il.
3. **Requisiti prossima qualifica: X** → checklist ✓/✗ con "N reali + M omaggio".
4. **⚠ A rischio retrocessione — per restare X** → compare solo se l'agente non soddisfa piu' i requisiti del proprio grado: al prossimo ricalcolo scendera'.
5. **Colonne / rami**: per ogni invitato diretto, qualifica, agenti nel ramo, **Punti ramo** (reali + omaggio), barra "Verso i 300 pt", distribuzione rank.
6. **Ultimi movimenti ledger punti** (origine Registrazione/Deposito, validita', Attivo/Scaduto), **Punti/agenti omaggio assegnati da admin** (con pulsante **Revoca**), **Bonus ricevuti** (struttura / Bonus diretto / Extra Bonus, settimana, stato), **Clienti diretti** (con link **Riassegna**), **Storico qualifiche**.

**Attenzione:**
- "Punti attivi" = punti del ledger ancora nella finestra di validita' + omaggio netto (mai < 0).
- La tabella **Bonus ricevuti** mostra solo gli ultimi 20; i clienti 20 per pagina; ledger e omaggio ultimi 20.
- "Storico qualifiche" resta vuoto per un agente rimasto Start dal giorno dell'attivazione.

**Se qualcosa non va:**
- Pagina 404 → l'utente non e' agente (`abort_unless isMlmAgent`).
- Qualifica "bloccata" nonostante i requisiti soddisfatti → la qualifica cambia solo al ricalcolo (notturno o **Ricalcola ora**), non in tempo reale.

---

## 2. Richieste agente e percorso di nomina

### Richieste agente (approva / rifiuta)

**Dove:** menu **MLM Agenti → Richieste agente** → `/admin/mlm/richieste`.

**A cosa serve:** coda delle richieste "voglio diventare agente KNM" fatte dagli utenti da `/mlm/richiedi-agente` (portale). L'approvazione apre il percorso: **quota codice (480) → firma contratto + Direttive con OTP → agente attivo**.

**Come si fa:**
1. Filtro **Stato** → **Filtra**: **In attesa** (default), **Approvate (contratto non firmato)**, **Rifiutate**, **Tutte**. Badge "N in attesa" in alto.
2. Colonne: Utente, Richiesta il, Messaggio (tagliato a 120 caratteri), Stato (**Approvata — attesa firma** / **Rifiutata** / **In attesa**), Revisionata da, Azioni.
3. **Profilo →** apre la scheda utente.
4. Per una richiesta in attesa: **Approva** (conferma) oppure **Rifiuta** → compare il campo **Motivo del rifiuto** (obbligatorio, min 5 caratteri) → **Conferma rifiuto**.

**Cosa succede (effetti collaterali):**
- **Approva** (`AdminMlmAgentRequestController::approve`): stato → `approved`, notifica **MlmAgentRequestReviewedNotification** (email + in-app) all'utente, audit `mlm.agent_request.approved`. Poi (`quoteAllApprovazione`): nasce il debito dei **480** (`agent_code_fee_due_cents` = importo corrente, "scatto"), e se i 30 euro della quota privati erano dovuti e non pagati vengono **sospesi** (l'agente paga una quota sola). Il messaggio di conferma ti avvisa: "La quota di iscrizione da X € e' stata sospesa…" oppure "ATTENZIONE: aveva gia' saldato la quota di iscrizione… quei soldi NON sono stati toccati".
- **Rifiuta**: stato → `rejected`, motivo salvato e inviato all'utente nella notifica. In piu': i 480 non pagati vengono tolti (`dropUnpaidDebt`), i tentativi di pagamento ancora aperti vengono **chiusi** (cosi' un pagamento fatto dopo non viene incassato), il fido aggiuntivo eventualmente dato per pagare in KY viene **tolto**, e i 30 dei privati, se erano sospesi, **tornano dovuti**. Audit `mlm.agent_request.rejected` (con `quota_gia_pagata`).
- Il rifiuto **non restituisce mai** soldi gia' incassati: se aveva pagato i 480 il messaggio dice "ATTENZIONE… NON sono stati toccati. Se vanno restituiti, annulla la quota da Quote codice agente."

**Attenzione:**
- Approvare **non** rende agente: `mlm_role` diventa `agente` solo alla firma OTP del contratto (`MlmAgentContractController::sign`).
- Se la quota codice agente e' **spenta** quando approvi, non nasce nessun debito; se la accendi dopo, chi e' gia' "approvato" non la deve (il debito nasce solo all'approvazione).
- Chi e' in stato `pending`/`approved` non puo' ripresentare la richiesta (`canRequestMlmAgent`); non esiste un pulsante admin per riportare un "approvato" a "non richiesto" (l'utente puo' uscire con la **rinuncia** dal portale; l'admin puo' esonerare/annullare la quota).
- La colonna **Revisionata da** mostra anche il nome dell'**agente** quando l'utente e' stato creato da un agente con "Registra agente" (in quel caso la richiesta nasce gia' `approved`, senza coda admin).

**Se qualcosa non va:**
- "Questo utente e' gia' agente" (422) → hai cliccato Approva su chi ha gia' firmato.
- L'utente approvato "non riesce a firmare" → deve ancora i 480 (la firma rimbalza su `/mlm/quota-codice`): paga, oppure esonerarlo dalla sua scheda utente (vedi "Quota codice agente").
- Notifica non arrivata → l'invio e' sincrono nel `notify`; controlla la mail dell'utente / SMTP; l'approvazione e' comunque salvata.

### Rendi agente KNM (promozione diretta)

**Dove:** Utenti → scheda utente → riquadro MLM → pulsante **Rendi agente KNM** (rotta `POST /admin/users/{user}/mlm/rendi-agente`). Nella stessa scheda, se c'e' una richiesta pending, c'e' anche **Approva richiesta**.

**A cosa serve:** abilitare al percorso agente un utente che non ha fatto richiesta (equivale ad approvazione immediata).

**Come si fa:**
1. Apri la scheda dell'utente (non ancora agente).
2. Clicca **Rendi agente KNM** e conferma ("Abilitare … a diventare agente KNM?").

**Cosa succede:** stato richiesta → `approved`, stessi effetti di Approva (debito 480, sospensione 30, notifica), audit `mlm.agent_request.admin_promoted`. L'utente riceve email per firmare il contratto.

**Attenzione:** il pulsante e' nascosto se l'utente e' gia' in attesa di firma (`mlmAgentAwaitingContract`). Non confonderlo con **Promuovi agente** della scheda MLM, che assegna punti omaggio.

**Se qualcosa non va:** "Questo utente e' gia' agente" (422) → e' gia' firmato.

### Percorso agente fluido (cosa vede l'aspirante)

**Dove:** portale utente `/mlm/diventa-agente` (porta unica, usata da mail, notifica, banner, menu).

**A cosa serve:** un indirizzo solo che smista: gia' agente → dashboard; approvato in attesa → se la quota e' dovuta va a `/mlm/quota-codice`, altrimenti a `/mlm/contratto-agente`; altrimenti → `/mlm/richiedi-agente`.

**Come si fa (per l'admin, per assistere un utente):**
1. Se segnala "non riesco a firmare" controlla la sua scheda utente, riquadro **Percorso agente → Quota per il codice agente**: pillola **Saldata il…** / **Esonerato** / **Da saldare — N €**.
2. Se serve, **Esonera dalla quota** (campo **Motivo dell'esonero**, min 5 caratteri, obbligatorio) o conferma/riprendi il bonifico da **Quote** (vedi sotto).

**Attenzione:** la guardia "non puoi firmare se non hai pagato" e' sia su `show`, sia su `sendOtp`, sia su `sign` del contratto agente: non si aggira saltando pagina. Prima della firma l'utente deve anche completare i dati anagrafici (codice fiscale, nascita, residenza…): senza, il pulsante OTP e' nascosto.

**Se qualcosa non va:** l'utente non riceve l'OTP → l'OTP dura 15 minuti, 6 cifre, throttle 3 richieste ogni 10 minuti; far richiedere un nuovo codice.

### Registra agente (un agente ne iscrive un altro)

**Dove:** portale agente `/mlm/registra-agente`; l'admin vede l'effetto in **Richieste agente → Approvate**.

**A cosa serve:** terza porta del percorso. Il nuovo utente nasce `private`, email gia' verificata, richiesta MLM gia' `approved` (reviewer = l'agente), password temporanea inviata con email + PDF del contratto precompilato.

**Attenzione per l'admin:** non passa dalla coda: nasce subito il debito dei 480 e i 30 vengono sospesi (se la quota codice non e' dovuta, i 30 sono dovuti subito). Lo sponsor nell'albero e' `referred_by_user_id` (puo' essere un altro agente della struttura dell'agente che registra).

---

## 3. Albero e clienti

### Albero agenti

**Dove:** menu **MLM Agenti → Albero** → `/admin/mlm-albero` (oppure `/admin/mlm-albero/{utente}`).

**A cosa serve:** vedere la struttura (sponsor → downline) con colore per qualifica; navigare nei sotto-alberi.

**Come si fa:**
1. Con una **radice di sistema** designata, `/admin/mlm-albero` rimanda direttamente al suo albero. Senza radice mostra l'elenco delle radici indipendenti con link **Vedi albero →** e un avviso che rimanda a **Impostazioni MLM → Agente radice**.
2. Clicca un nodo → popup con nome, qualifica, punti (reali + omaggio), spunta BasiQ, pill "+N pt omaggio" (per l'admin sempre visibile), Agenti/Clienti diretti, **Punti ramo**, pulsanti **Vedi il suo albero** e **Scheda agente**.
3. Pulsanti nell'intestazione: **↑ Sponsor: X**, **🏠 Radice del sistema**, **Scheda agente**, **Sposta sponsor**, **Impostazioni radice**, **← Elenco agenti**.

**Attenzione:** i colori: Start azzurro, Basic verde, Key ambra, Senior arancio, Top rosso, SuperVisor viola, Manager grigio scuro. "Punti ramo" = agente + tutta la sua downline, reali + omaggio dei membri.

**Se qualcosa non va:** 404 su un utente → non e' agente.

### Sposta agente (cambio sponsor)

**Dove:** scheda agente o albero → **Sposta sponsor** → `/admin/mlm-albero/{utente}/sposta`.

**A cosa serve:** ricollegare un agente (con tutto il suo sotto-albero) sotto un nuovo sponsor.

**Come si fa:**
1. Cerca il nuovo sponsor nel campo **Cerca nuovo sponsor** → **Cerca** (nome/email; sono esclusi l'agente stesso e i suoi discendenti).
2. Seleziona il radio dello sponsor; la riga **Nessuno sponsor** (porta in radice) e' abilitata solo se l'agente e' gia' la radice di sistema o se non esiste ancora una radice.
3. Facoltativo: spunta **Valuta subito le qualifiche coinvolte (non tocca commissioni/bonus gia' generati)**: rivaluta agente spostato, suo sotto-albero, nuova e vecchia upline.
4. **Conferma spostamento** (e conferma nel popup).

**Cosa succede:** riscrittura della closure table `mlm_agent_closure`; audit `mlm.agent_moved` + `admin.mlm.agent_moved` (due righe per lo stesso evento).

**Attenzione:**
- Operazione solo strutturale: punti, commissioni e bonus **gia' calcolati restano storici**; contano la nuova posizione le valutazioni future (qualifiche, indirette, cascata BasiQ). Un evento BasiQ gia' registrato e non ancora elaborato usa comunque la **fotografia dei gradi dell'upline presa al momento del rilevamento**, non la nuova upline.
- Non si puo' spostare un agente sotto un suo discendente (ciclo) ne' sotto se stesso. Con la radice unica non esistono altri agenti "senza sponsor".
- Senza la spunta, le qualifiche si aggiornano solo al ricalcolo notturno; la vecchia upline che perde il ramo puo' retrocedere (con email) in quel momento.
- `referred_by_user_id` dell'agente **non** viene modificato: l'albero MLM e il "chi ha invitato chi" divergono dopo lo spostamento (da verificare l'impatto sul bonus segnalazione, che usa `referred_by`).

**Se qualcosa non va:** errore sotto il campo "Non puoi spostare un agente sotto un suo discendente…" → scegli uno sponsor fuori dal suo ramo; "Solo l'agente radice del sistema puo' restare senza sponsor" → usa un sponsor reale o cambia la radice.

### Assegnazione clienti (in blocco)

**Dove:** menu **Assegna clienti** (o pulsante in `/admin/mlm`, o riquadro rosso "Clienti senza agente") → `/admin/mlm/assegnazione-clienti`.

**A cosa serve:** dopo un'importazione i clienti non hanno agente: qui li si collega ai loro agenti.

**Come si fa:**
1. Filtra: **Cerca** (nome, email o nome azienda) e **Agente attuale** (**Tutti i clienti**, **Solo non assegnati**, oppure un agente) → **Filtra**.
2. Scegli l'agente nel menu **Assegna a…**.
3. Spunta i clienti (spunta master in intestazione = tutta la pagina, 50 per pagina) → **Assegna selezionati** (disabilitato a 0 selezionati) → conferma.
4. Oppure **Assegna tutti i filtrati (N)** per applicare a TUTTI i risultati del filtro (anche sulle altre pagine), con conferma "Operazione potenzialmente estesa".

**Cosa succede:** per ogni cliente `MlmTreeService::reassignClient` (audit `mlm.client_reassigned` per cliente) in un'unica transazione + un audit riepilogo `admin.mlm.clients_bulk_assigned`. Chi e' gia' dell'agente scelto viene saltato; messaggio "N clienti assegnati a X" oppure "Nessuna modifica…".

**Attenzione:**
- Cambia solo il campo `mlm_client_agent_id`: i **punti gia' assegnati** (`mlm_point_ledger.agent_user_id`) e le **righe di base commissionabile gia' create** (`direct_agent_id`) **restano all'agente precedente**. Dal momento della riassegnazione contano per il nuovo agente solo i punti/depositi **futuri**; il conteggio "clienti registrati" per i requisiti di grado segue subito il nuovo agente.
- Il bonus segnalazione "amico/agente" e' pagato dall'agente di riferimento del segnalante **al momento dell'erogazione**: riassegnare cambia chi paga i bonus futuri.
- Una riassegnazione con filtro `all_filtered` puo' toccare migliaia di righe: controlla il numero tra parentesi sul pulsante prima di confermare.

**Se qualcosa non va:** "Nessun cliente selezionato" → spunta almeno uno; "Il destinatario selezionato non e' un agente MLM" (422) → l'agente scelto non ha `mlm_role = agente`; "Nessuna modifica: erano gia' assegnati" → gia' a posto.

### Riassegna singolo cliente

**Dove:** scheda agente → tabella **Clienti diretti** → link **Riassegna** → `/admin/mlm/clienti/{cliente}/riassegna`.

**Come si fa:**
1. **Cerca nuovo agente** → **Cerca**.
2. Radio: **Nessun agente** (lascia il cliente non attribuito) oppure un agente.
3. **Conferma riassegnazione**. Dopo ti porta alla scheda del nuovo agente (o all'elenco se "nessun agente").

**Attenzione:** stesse regole dell'assegnazione in blocco (strutturale, storico invariato). Audit duplicato (`mlm.client_reassigned` + `admin.mlm.client_reassigned`). Funziona solo su utenti con `mlm_role = cliente` (404 altrimenti).

---

## 4. Impostazioni MLM

### Impostazioni qualifiche — requisiti per grado

**Dove:** `/admin/mlm-impostazioni` (pulsante **Impostazioni qualifiche** in `/admin/mlm`).

**A cosa serve:** modificare le soglie di ogni grado (Basic…Manager; "Start" non ha requisiti) senza toccare il codice.

**Come si fa:**
1. Nella tabella **Requisiti per grado** per ogni grado ci sono 9 colonne: **Punti attivi**, **Clienti registrati**, **Punti da ricariche**, **Basic al 1° liv.**, **Colonne Key+**, **Colonne Senior+**, **Colonne Top+**, **Colonne SuperVisor+**, **Colonne ≥300pt**. Metti 0 dove la voce non serve.
2. In fondo **Salva impostazioni** (un unico form per tutta la pagina: requisiti, punti per evento, override scadenza, margine, soglia prelievo, interruttore bonus diretti). Tutti i campi dei requisiti sono obbligatori (interi ≥ 0).
3. Audit `admin.mlm.settings_updated` con prima/dopo.

**Regole (come il motore le applica):**
- Ogni grado e' un requisito indipendente: il motore valuta tutti i gradi e assegna **il piu' alto soddisfatto** (non serve passare dai gradi intermedi).
- Default storici (slide "Qualifiche"): Basic 12 pt; Key 24 pt + 2 Basic al 1° liv.; Senior 48 pt + 3 Basic + 2 colonne con Key+; Top 48 pt + 4 Basic + 3 colonne da 300 pt; SuperVisor 48 pt + 5 Basic + 4 colonne con Senior+ e 2 con Top+ (equivale a "2 Senior e 2 Top su 4 colonne"); Manager 48 pt + 6 Basic + 3 colonne con SuperVisor+.
- **Clienti registrati** (dal 22/07): default Basic 6, Key 12, Senior/Top/SuperVisor/Manager 24. Conta i clienti diretti con conto aperto, anche senza ricariche, piu' l'omaggio "Clienti".
- **Punti da ricariche** (dal 27/07): sottoinsieme dei punti attivi con origine `deposit`; **non conta l'omaggio** (non e' aggirabile con un regalo). La migration lo lascia a **0** per tutti i gradi (valori reali nel DB di produzione: da verificare).
- **Basic al 1° liv.** = figli diretti nell'albero con grado ≥ Basic + omaggio "Agenti Basic". Le colonne "Key+/Senior+/Top+/SuperVisor+" contano le colonne (rami di 1° livello) che contengono **almeno un** agente di quel grado o superiore, piu' l'omaggio. **Colonne ≥300pt** = rami con punti ramo (reali + omaggio dei membri) ≥ 300.
- "Un grado superiore soddisfa sempre i requisiti di grado inferiore" (regola "almeno Basic"): vale per costruzione della conta `>=`.

**Attenzione:**
- Salvare **non ricalcola** nulla: le nuove soglie agiscono al ricalcolo notturno (03:00) o con **Ricalcola ora**. **Alzare una soglia retrocede in massa** gli agenti che non la soddisfano e **invia una email di retrocessione a ciascuno** (`MlmRankDemotedNotification`). Non c'e' un grado minimo garantito (si puo' scendere fino a Start). Comunica il cambio prima.
- Un Extra Bonus di promozione gia' erogato non viene mai ritirato se poi l'agente scende.

**Se qualcosa non va:** errore di validazione sul salvataggio → un campo requisiti vuoto (tutti sono required); "Impostazioni MLM aggiornate." = ok.

### Punti per evento e scadenza punti (override di test)

**Dove:** stessa pagina, sezioni **Punti per evento** e **Scadenza punti cliente (PC) — override di test**.

**A cosa serve:** quanti punti e per quanti **giorni** fruttano apertura conto e ricariche del cliente all'agente diretto.

**Come si fa:**
1. **Apertura conto**: campi **Punti** (0 = disabilitato; seed 1) e **Durata (giorni)** (seed 90). Si salvano con **Salva impostazioni**.
2. **Ricariche**: tabella in sola lettura; i punti si modificano per KY Card in **Gestione KY Card** (`/admin/ky-cards`): `mlm_points` e `mlm_points_duration_days` per card (0 punti = la card non genera punti). Backfill iniziale: card ≥1.200 € → 2 pt/360 gg; ≥600 € → 2 pt/180 gg; ≥120 € → 2 pt/30 gg.
3. **Scadenza (minuti)**: campo vuoto = durata normale; pulsanti rapidi **1 minuto**, **1 ora**, **1 giorno**, **7 giorni**, **Nessun override (produzione)**.

**Regole:**
- I punti maturano **subito** (niente piu' spalmatura su 12 mesi dal 22/07/2026) e restano attivi per la finestra `valid_from..valid_until` (a fine giornata 23:59:59 per la durata in giorni).
- Ogni ricarica = una riga di ledger (idempotente sul transfer: indice UNIQUE `(source_type, source_transfer_id)`, correzione A5 del 31/08 → niente piu' punti doppi per la corsa webhook+pagina success).
- Se la ricarica non e' collegata a una card nota si usa la card **attiva** col prezzo esatto, altrimenti quella col prezzo piu' alto ≤ importo; nessuna card = nessun punto e nessuna base commissioni.
- I punti nascono solo se il cliente ha `mlm_role = cliente` e un agente risolto.

**Attenzione:**
- L'override in minuti vale per i **nuovi** punti (registrazioni e depositi) assegnati d'ora in poi, finche' non lo svuoti. Se lo dimentichi in produzione, i nuovi punti scadono in minuti e le qualifiche collassano al ricalcolo. Appare un avviso "⚠ Override attivo".
- I punti gia' assegnati **mantengono la scadenza originale** anche se cambi durate o card.
- L'override NON si applica alla base commissioni (che gira su ciclo mensile).

### Margine KNM ("Prov K"), soglia prelievo, Bonus Diretti

**Dove:** stessa pagina, riquadri **Compenso KNM — "Prov K"**, **Soglia minima prelievo agenti**, **Bonus Diretti KNM**.

**Come si fa:**
1. **Margine KNM (%)** (1–100, default 30; pulsanti **30% (slide)** / **10%**): percentuale su cui si calcolano TUTTE le commissioni dirette e indirette. Il valore viene **fotografato su ogni nuovo deposito**: cambiarlo vale solo per i depositi futuri.
2. **Soglia (€)**: minimo maturato (cassetto) per poter richiedere un prelievo dal portale; 0 = nessuna soglia (pulsanti **Nessuna soglia**, **€ 50**, **€ 100**). Non riguarda le liquidazioni generate dall'admin.
3. **Eroga i Bonus Diretti KNM** (casella): **spento di default dal 14/08/2026**. Acceso: soglie 4 pt → 200 €, 6 pt → 300 €, 12 pt → 400 € (una volta a vita per soglia; contano anche i punti omaggio).

**Attenzione:**
- **Riaccendere i Bonus Diretti** al primo ricalcolo bonus premia **in blocco tutte le soglie gia' superate** da tutti gli agenti (fino a 900 € ciascuno), comprese quelle raggiunte mentre era spento: valuta l'impatto prima.
- Spegnere blocca solo i bonus **futuri**; quelli gia' creati si chiudono con **Annulla e storna** (sotto).
- Il margine ha il campo opzionale: svuotandolo si salva 30.

### Ricalcola ora

**Dove:** `/admin/mlm-impostazioni` → riquadro **Ricalcolo qualifiche immediato** → **Ricalcola ora** (conferma).

**A cosa serve:** eseguire subito `mlm:recalculate-points` e subito dopo `mlm:calculate-weekly-bonuses` (normalmente notturno 03:00 / mercoledi' 04:00), senza cron/terminale.

**Cosa succede:**
1. Rileva i nuovi **BasiQ** (agenti attivati da ≤30 giorni con ≥12 punti **reali**, vedi regole) e registra l'evento.
2. Rivaluta le qualifiche di tutti gli agenti **dal basso verso l'alto** (foglie prima): promozioni (accoda Extra Bonus), retrocessioni (email), storico e audit.
3. Poi calcola/eroga i bonus: cascata di struttura sugli eventi BasiQ in attesa, Bonus Diretti (se acceso), Extra Bonus accodati. **Ogni bonus creato viene accreditato subito in KY nel cassetto dell'agente.**
4. Audit `admin.mlm.manual_recalculate` con l'output; l'output compare nel messaggio.

**Attenzione:** non e' una "anteprima": e' l'esecuzione vera. E' idempotente (rilanciarla non duplica), ma puo' erogare importi veri (Extra Bonus fino a 20.000 €).

**Se qualcosa non va:** esito lungo/timeout su molti agenti → il ricalcolo e' sincrono nella richiesta web; rieseguire (idempotente). Errore email di retrocessione → viene solo loggato e non interrompe il ciclo (fix 13/07).

### Backfill cassetto kmoney (una tantum)

**Dove:** stessa pagina → **Backfill cassetto kmoney (una tantum)** → **Esegui backfill**.

**A cosa serve:** accreditare nel cassetto KY gli importi maturati **prima del 30/07/2026** (data del cassetto) cosi' "Il tuo cassetto kmoney" coincide col maturato storico.

**Come si fa:** clicca **Esegui backfill** e conferma. Esegue `mlm:backfill-wallet-ledger`; audit `admin.mlm.backfill_wallet_ledger`.

**Attenzione:** idempotente (chiave per riga), ma **muove KY veri** dalla Cassa Circuito. Da fare una sola volta dopo il deploy; in produzione `mlm_payouts` e' vuota, quindi lo storico e' contenuto.

### Annulla i Bonus Diretti gia' generati

**Dove:** stessa pagina, riquadro **Annulla i Bonus Diretti gia' generati** → **Annulla e storna** (visibile solo se ci sono Bonus Diretti pendenti).

**A cosa serve:** dopo aver spento i Bonus Diretti, chiudere quelli gia' creati e **riportare alla Cassa Circuito** il KY accreditato.

**Come si fa:** leggi il riquadro (N bonus, importo €) → **Annulla e storna** → conferma. Lancia `mlm:cancel-direct-bonuses --force`; audit `admin.mlm.cancel_direct_bonuses` e per riga `mlm.direct_bonus_cancelled`.

**Attenzione:**
- Tocca solo i bonus `kind = diretto` in stato **pending**: struttura ed Extra Bonus mai; i Bonus Diretti gia' **approvati/pagati** no (vanno gestiti da **Liquidazioni EUR**).
- Lo storno IGNORA fido e massimale: se l'agente ha gia' speso quel KY il suo **saldo puo' andare in negativo**.
- Il comando da terminale di default e' una simulazione; dal pulsante e' sempre `--force`.
- **Report guadagni** continua a contare i bonus `cancelled` nel maturato (vedi Incongruenze).

### Agente radice unico

**Dove:** `/admin/mlm-impostazioni/radice` (pulsante **Cambia radice** / **Scegli radice** in Impostazioni; **Impostazioni radice** nell'albero).

**A cosa serve:** il sistema ha una sola radice; ogni nuovo agente senza sponsor valido viene agganciato sotto di essa.

**Come si fa:**
1. Leggi **Radice attuale** e l'avviso "⚠ N alberi indipendenti da consolidare".
2. **Cerca agente** → **Cerca**; seleziona il radio.
3. **Imposta come radice unica** (conferma): eventuali alberi indipendenti vengono ricollegati automaticamente sotto la nuova radice.

**Cosa succede:** se la nuova radice aveva uno sponsor viene prima staccata; poi ogni altra radice orfana viene spostata sotto di lei; salvato `mlm_root_agent_id`; audit `mlm.system_root_agent_set` (con numero di alberi consolidati). Messaggio: "X designato come radice unica… N alberi consolidati".

**Attenzione:** solo strutturale (storico invariato). Cambiare radice a regime sposta l'intera nuova struttura: le valutazioni future (indirette, cascata) leggono il nuovo albero. Solo un agente puo' essere radice (422 altrimenti).

---

## 5. Punti omaggio

### Punti/agenti omaggio (assegna, correggi, revoca)

**Dove:** in blocco da `/admin/mlm` (riquadro **Assegna punti/agenti omaggio agli agenti selezionati**); singolo da **Promuovi agente** (`/admin/mlm/{utente}/promuovi`, pulsante nella scheda agente); revoca dalla scheda agente (tabella omaggio → **Revoca**).

**A cosa serve:** far partire un agente da una qualifica senza attendere punti/struttura reali, o correggere un regalo. Sono **contatori astratti**: non creano nodi/agenti nell'albero.

**Come si fa:**
1. Spunta uno o piu' agenti (o apri **Promuovi agente**).
2. **Tipo** (menu): **Punti cliente**, **Clienti**, **Agenti Basic (1° livello)**, **Agenti Key**, **Agenti Senior**, **Agenti Top**, **Agenti SuperVisor**, **Colonne da 300 punti** (ognuno con suffisso "omaggio").
3. **Quantita'**: intero ≠ 0; positivo aggiunge, negativo toglie (es. -3).
4. **Motivo (facoltativo)** (max 255).
5. **Assegna ai selezionati** (indice) / **Assegna a {nome}** (Promuovi).
6. Per annullare un regalo: scheda agente → **Revoca** (conferma: "L'agente potrebbe essere retrocesso al ricalcolo").

**Cosa succede:** crea una riga `mlm_metric_grants` per agente (audit `mlm.metric_grant_created`), poi **esegue subito** `mlm:recalculate-points` e `mlm:calculate-weekly-bonuses` (stesso flusso di "Ricalcola ora"); messaggio "+N … omaggio assegnati a M agenti. {output}". La revoca (audit `mlm.metric_grant_revoked`) rilancia gli stessi comandi.

**Regole:**
- L'omaggio **non scade mai** finche' non lo revochi; si somma ai valori reali; il totale combinato non scende sotto 0.
- Conta per: qualifiche (tutte le metriche), punti ramo e soglia 300 (solo il tipo "Punti cliente" assegnato ai membri del ramo), Bonus Diretti, gating dei compensi **diretti e indiretti** (punti omaggio e Basic omaggio, regola del 30/07).
- **NON** conta per: **rilevamento BasiQ** (solo punti reali: l'omaggio non innesca la cascata bonus di struttura sull'upline), **Punti da ricariche** del requisito di grado, e la cascata di struttura in genere.

**Attenzione:**
- Una promozione causata da omaggio puo' generare **Extra Bonus veri**: Senior 300 €, Top 3.000 €, SuperVisor 5.000 €, Manager 20.000 € (una sola volta per grado per agente), creati ed **accreditati subito in KY** perche' l'azione lancia anche il job bonus.
- Revocare un omaggio puo' retrocedere l'agente, ma **non ritira** premi gia' erogati.
- Con 0 agenti spuntati un controllo JS blocca il submit ("Seleziona almeno un agente…"); lato server "Nessun agente valido selezionato." se gli ID non sono agenti.

**Se qualcosa non va:** l'agente non sale nonostante l'omaggio → controlla in **Promuovi agente** il riquadro "Cosa manca per: X" (le voci tengono gia' conto degli omaggi) e che manchino altre metriche (es. Clienti, Punti da ricariche).

---

## 6. Simulatore e strumenti di verifica

### Simulatore compensi (admin)

**Dove:** `/admin/mlm-simulatore` (pulsante **Simulatore compensi** in `/admin/mlm`).

**A cosa serve:** anteprima di punti, commissioni e cascata BasiQ con i **motori reali**, in una transazione sempre annullata: **non scrive nulla** (si puo' usare anche in produzione).

**Come si fa:**
1. Opzionale: **Cerca utente** → **Filtra** (filtra entrambe le tendine; elenco limitato a 30 per tendina).
2. **1 · Simula una ricarica cliente**: scegli **Cliente** (solo clienti MLM con agente) e **Importo ricarica (€)** (pulsanti 120 / 1.200 / 2.400 / 3.600) → **Simula ricarica**. Risultato: punti all'agente, base "Prov K" (importo × margine) e **delta commissioni** del run del mese successivo (dirette + indirette), con totale al mese.
3. **2 · Simula un evento BasiQ**: scegli **Agente che diventa BasiQ** → **Simula BasiQ**. Risultato: la catena upline con **Bonus qualifica**, **Bonus percepito** e **Perche'**, totale distribuito, settimana di liquidazione.

**Attenzione:**
- Il delta commissioni e' calcolato eseguendo il motore due volte (senza/con ricarica) e sottraendo: mostra l'effetto della sola ricarica. La ricarica paga **una volta sola**, al run del 1° del mese successivo.
- Se il cliente non ha agente: "L'utente selezionato non e' un cliente MLM con un agente assegnato…". Per BasiQ l'utente deve essere agente.
- Il testo del riquadro BasiQ cita ancora "la regola speciale del Key (3° BasiQ)", **rimossa il 30/07** (vedi Incongruenze).
- La simulazione BasiQ non verifica se l'agente e' gia' BasiQ o fuori finestra: simula comunque.

**Se qualcosa non va:** "Nessun punto assegnato" → importo sotto il taglio della card minima attiva o nessuna card attiva; "Nessuna commissione" → agente sotto i 6 punti (diretta 0%) o gating indiretti non soddisfatto.

### Comando `php artisan mlm:simula`

**Dove:** terminale (locale/sviluppo). Su kosmopay.it/cPanel non c'e' terminale.

**A cosa serve:** costruisce un albero finto con i punti scelti da te (file scenario PHP) e mostra grado, requisiti soddisfatti, % diretta e gating dei 5 livelli indiretti.

**Come si fa:**
1. `php artisan mlm:simula` → usa `_dev-tools/mlm_simulator/scenario_esempio.php` (arriva a Top).
2. `php artisan mlm:simula percorso/mio_scenario.php` → copia l'esempio e cambia nome/sponsor/punti (lo sponsor deve comparire PRIMA nella lista).

**Attenzione:** DB in transazione con rollback finale; il README dice che `_dev-tools/` e' esclusa da Git, ma `.gitignore` non contiene la regola (vedi Incongruenze): sul server il file di esempio potrebbe non esistere ("File di scenario non trovato").

### Seed deterministico di verifica

**Dove:** `database/seeders/MlmVerificationSeeder.php` + `MLM_VERIFICATION_SEED_RISULTATI_ATTESI.md` (root del repo); albero e logica spiegati anche in `MLM_PROPOSAL.md`.

**A cosa serve:** caricare 33 agenti (spina Manager→SuperVisor→Top→Senior→Key + filler + `basiq_demo`, `tier0`, `tier5`, `chain_1..10`) con numeri scelti a mano e confrontare l'output dei comandi con i risultati attesi.

**Come si fa:**
1. In un ambiente **di test**: `php artisan db:seed --class=MlmVerificationSeeder`.
2. Lancia in ordine: `mlm:recalculate-points`, `mlm:calculate-weekly-bonuses`, `mlm:calculate-commissions`.
3. Confronta con la checklist del file (1 nuovo BasiQ; cascata Key 60 / Senior 50 / Top 40 / SuperVisor 30 / Manager 20 = 200 €; 22 dirette + 97 indirette = 2.374,50 €).
4. Pulizia: `DELETE FROM users WHERE email LIKE 'mlmverify-%';`.

**Attenzione:**
- **Non eseguirlo su un DB reale**: i tre comandi lavorano su TUTTI gli agenti, creano un `mlm_commission_run` del mese e, avendo gli agenti seed un conto attivo, **accreditano KY veri** dalla Cassa Circuito (cassetto) ai 33 agenti finti. La pulizia cancella gli utenti ma l'impatto sui movimenti/saldi del circuito e' da verificare.
- I rank del `MlmTreeSeeder` (albero casuale) **non coprono i requisiti reali**: incoerenza attesa, non e' un bug.
- Il file dei risultati attesi indica 20.300 € di Bonus Diretti: valido solo con l'interruttore **Eroga i Bonus Diretti KNM acceso** (default spento dal 14/08).
- L'"Opzione B" (`MLM_VERIFICATION_SEED.sql`) citata nel documento non e' presente nella root (da verificare).
- Il seed crea l'albero come radice indipendente: se esiste gia' una radice di sistema resta un albero separato.

---

## 7. Liquidazioni e report

### Liquidazioni EUR (genera, calcola commissioni, approva, paga, rifiuta, ricerca)

**Dove:** menu **MLM Agenti → Liquidazioni** → `/admin/mlm-payouts` (dettaglio `/admin/mlm-payouts/{id}`). **In produzione `mlm_payouts` e' vuota.**

**A cosa serve:** aggregare commissioni e bonus in liquidazioni EUR per agente/mese e gestirne approvazione e pagamento (bonifico manuale). Il KY corrispondente e' gia' stato accreditato nel cassetto: la liquidazione lo **riserva** e lo sposta alla Cassa, poi tu paghi in euro.

**Come si fa:**
1. In cima 4 contatori: **In attesa**, **Approvate (da pagare)**, **Da liquidare (tot.)**, **Pagato (totale storico)**.
2. **Calcola commissioni per mese**: campo mese (`type=month`, default mese corrente) → **Calcola**. Esegue `mlm:calculate-commissions --month=YYYY-MM` (prima lancia anche `mlm:recalculate-points`); audit `admin.mlm.manual_calculate_commissions`. Serve dove non c'e' cron.
3. **Genera liquidazioni per mese** → **Genera**: crea/aggiorna una liquidazione `pending` per agente con le commissioni del **run di quel mese** e i bonus con **settimana (mercoledi') ricadente in quel mese**, non ancora collegati. Messaggio "Generazione completata per MM/AAAA: N liquidazioni create o aggiornate."
4. **Cerca agente** (nome/email) e pillole stato **Tutte / In attesa / Approvate / Pagate / Rifiutate**; elenco con Periodo (pillola **Richiesta agente** se nasce dal prelievo dal portale), Commissioni, Bonus, Totale, Stato, **Dettaglio**.
5. **Dettaglio liquidazione**: blocco **Dati bancari agente** (intestatario, IBAN, BIC, banca; se mancano compare "⚠ L'agente non ha ancora inserito i dati bancari"), **Azioni**, tabelle **Commissioni incluse** e **Bonus inclusi**.
6. Stato `pending`: **Approva** o **Rifiuta**. Stato `approved`: campo **Riferimento bonifico** (obbligatorio, max 100) → **Segna come pagata**, oppure **Rifiuta**. `paid`/`rejected`: sola lettura.

**Flusso stati:** `pending → approved → paid`, oppure `pending|approved → rejected`. Le righe collegate seguono lo stato della liquidazione. Audit `mlm.payout_approved` / `mlm.payout_paid` / `mlm.payout_rejected`.

**Cosa succede al rifiuto:** commissioni e bonus vengono **scollegati** (tornano `pending`, riliquidabili) e la riserva del cassetto viene **rilasciata** (il KY torna all'agente).

**Attenzione:**
- **Genera** e' idempotente: aggancia solo righe libere; se per quell'agente/periodo esiste gia' una liquidazione non-pending non la tocca.
- Il prelievo **self-service** dell'agente (`/mlm/prelievi`) crea una liquidazione con `requested_at`: rispetta la **soglia minima** impostata e il saldo realmente prelevabile del cassetto (limitato dal saldo KY dell'agente). La **generazione admin** invece non applica soglia e non limita al saldo reale: la riserva sposta l'importo anche se l'agente ha gia' speso KY (puo' andare in negativo, il super admin bypassa fido).
- Se la riserva del cassetto fallisce (agente senza conto personale attivo) la liquidazione viene comunque creata e l'errore solo **loggato**: l'agente potrebbe tenersi il KY e ricevere anche gli euro. Controlla il log.
- Una liquidazione `paid` non si riapre: non riliquidare lo stesso periodo.
- Dal form **Rifiuta** non si puo' inserire un motivo e dal form **Segna come pagata** non si possono inserire note (il controller accetta `admin_notes`, la vista non le espone). Non risultano notifiche all'agente per approvazione/pagamento (da verificare).
- Rifiutare una liquidazione scritta prima del 28/08/2026 con `source_id` nullo sulla riserva: il KY **non viene rilasciato** (si sblocca a mano; esiste un UPDATE di backfill — vedi nota di rilascio).

**Se qualcosa non va:**
- "Generazione… 0 liquidazioni" → il run commissioni di quel mese non e' stato calcolato, o le righe sono gia' in un'altra liquidazione, o i bonus hanno week_ending in un altro mese. Prima **Calcola**, poi **Genera**.
- "Impossibile approvare/pagare/rifiutare una liquidazione con stato 'X'" → stato non coerente (doppio click o gia' lavorata).
- Pagina vuota nel test → calcolo non lanciato (cron assente su kosmopay.it): usa **Calcola**.

### Report guadagni (+ CSV)

**Dove:** menu **MLM Agenti → Report guadagni** → `/admin/mlm-report` (dettaglio `/admin/mlm-report/{agente}`).

**A cosa serve:** sola lettura del maturato per evitare di pagare due volte; distinto da Liquidazioni (flusso).

**Come si fa:**
1. Contatori: **Maturato totale (storico)**, **Gia' pagato**, **Da pagare** (= maturato − pagato).
2. **Cerca agente** → **Filtra**; ordinamento con pillole **Da pagare / Maturato / Pagato / Nome**.
3. **Esporta CSV** (riepilogo: Agente, Email, Maturato totale EUR, Pagato EUR, Da pagare EUR; stile italiano con virgola).
4. **Dettaglio** per agente: Commissioni, Bonus, Gia' pagato, Da pagare; **Storico liquidazioni** ("Le liquidazioni gia' Pagate sono gia' saldate: non riliquidare lo stesso periodo"), tabelle Commissioni e Bonus paginate (20), **Esporta CSV** del dettaglio (colonne Tipo, Data, Descrizione, Importo EUR, Stato, Liquidazione #), **Scheda agente**.

**Attenzione:**
- "Maturato" somma **tutte** le righe `mlm_commissions` e `mlm_bonus_payouts` in qualsiasi stato (inclusi `cancelled`): dopo "Annulla e storna" i bonus annullati restano nel maturato e nel "Da pagare" (vedi Incongruenze).
- "Pagato" = righe in stato `paid`; "Da pagare" include righe libere e righe in liquidazioni pending/approved.
- L'elenco non filtra a database per ordinamento: ordina in memoria (con molti agenti puo' essere lento).

---

## 8. Segnalazioni aziende

### Segnalazioni aziende (contratto firmato / non riuscita)

**Dove:** menu **MLM Agenti → Segnalazioni aziende** → `/admin/segnalazioni-aziende`.

**A cosa serve:** i clienti segnalano aziende da portare nel circuito; **solo l'admin** (dal 30/07/2026) puo' dichiarare "contratto firmato" (eroga il bonus KY al segnalante) o "non riuscita". L'agente assegnato e' in sola visibilita' dal portale.

**Come si fa:**
1. Filtri a pillole: **Tutte**, **In attesa**, **Contratto firmato**, **Non riuscite** (30 per pagina; badge "N in attesa").
2. Tabella: Cliente (segnalante), Agente, Azienda (citta'), Dettagli (settore, conoscenza, note), Referente, Stato, Nota, Inviata il, Chiusa il, Azione.
3. Per una segnalazione in attesa:
   - **✅ Contratto firmato**: campo **Nota (facoltativa)** → click.
   - **❌ Non riuscita**: campo **Motivazione (obbligatoria)** → click → conferma "Confermi che la segnalazione di … non e' andata a buon fine?".

**Cosa succede:**
- **Contratto firmato**: eroga al segnalante il bonus **Attivita'** (valore `referral_bonus_attivita_amount`, default 100 KY) dal conto madre/Cassa Circuito, `kind = portal_cashback` (esente da commissione), idempotency `company_report_bonus_{id}`; stato `contract_signed`; notifica `CompanyReportContractSignedNotification` al segnalante; audit `company_report.contract_signed`. Idempotente (secondo click = nessun secondo bonus).
- **Non riuscita**: nessun bonus, stato `rejected`, motivazione obbligatoria, notifica/audit.
- La segnalazione e' assegnata a `mlmClientAgent` del segnalante, altrimenti alla radice di sistema.

**Attenzione:**
- Se il bonus e' 0 (livello disabilitato), o il segnalante non ha un conto personale attivo, o manca un super admin attivo, la segnalazione viene chiusa lo stesso come **Contratto firmato ma senza bonus** (solo un warning nel log) mentre il messaggio dice "bonus accreditato". Verifica il movimento nel profilo del segnalante.
- I messaggi di esito usano `session('status')`, che questa pagina/layout non mostra (vedi Incongruenze): per sapere se ha funzionato guarda lo stato nella riga.
- L'importo si cambia in **Limiti → Bonus KY per segnalazione → Attivita' (KY)** (`/admin/limits`).

**Se qualcosa non va:** 422 "Segnalazione non piu' in attesa" → gia' chiusa; il segnalante dice di non aver ricevuto il bonus → apri i suoi movimenti: cerca "Bonus segnalazione azienda: …".

---

## 9. Contratto agente e Direttive

### Contratto di nomina agente e "Direttive e Procedure Kosmos"

**Dove:** `/admin/contratto` (editor testi), firme in `/admin/contratto/firme`. Nella pagina: riquadro **🤝 Contratto di nomina Agente KNM** e riquadro **📋 Direttive e Procedure Kosmos (Agente)**.

**A cosa serve:** i due documenti sono accettati dall'agente con **la stessa firma OTP** (non c'e' un flusso separato): all'atto della firma vengono salvati gli snapshot HTML di entrambi, con versioni e dati del firmatario.

**Come si fa:**
1. Apri `/admin/contratto` e scorri ai riquadri agente.
2. Edita in modalita' **👁 Visuale** (barra: B, I, Titolo, Paragrafo, • Elenco, Separatore, Pulisci) o **</> HTML**; per il contratto agente puoi inserire le **variabili** cliccandole: `{{nome_agente}}`, `{{email_agente}}`, `{{telefono_agente}}`, `{{codice_fiscale_agente}}`, `{{data_nascita_agente}}`, `{{luogo_nascita_agente}}`, `{{indirizzo_residenza_agente}}`, `{{cap_residenza_agente}}`, `{{comune_residenza_agente}}`, `{{provincia_residenza_agente}}`, `{{nome_sponsor}}`, `{{codice_agente_sponsor}}`, `{{data_firma}}` (nel file si scrivono con doppie quadre `[[…]]`). Le Direttive sono un documento generale senza segnaposto.
3. **💾 Salva testo contratto agente** / **💾 Salva testo direttive**.
4. **↩ Ripristina default** riporta al testo di fabbrica.
5. Le firme raccolte sono consultabili da **Log firme** (contratto generale) — le firme agente sono salvate in `mlm_agent_contract_signatures` (snapshot contratto + direttive, versioni, ip, user agent).

**Cosa succede alla firma dell'agente** (portale `/mlm/contratto-agente`): OTP 6 cifre (valido 15 min), dati anagrafici obbligatori prima della firma, `mlm_role = agente`, `mlm_activated_at = ora`, aggancio all'albero sotto lo sponsor (`resolveAgentForNewClient(referred_by)`; senza sponsor valido → sotto la radice di sistema), assegnazione del **codice agente** (`K` + 5 cifre, immutabile), notifica `MlmAgentActivatedNotification`, e **bonus segnalazione "agente"** al segnalante (vedi sotto).

**Attenzione:**
- Ogni salvataggio **incrementa la versione** (contratto agente e direttive) e vale per chi firma da adesso; gli agenti gia' attivi non sono interpellati e non esiste una "rifirma" per gli agenti (a differenza del contratto generale, che ha le modalita' correzione/revisione/rifirma).
- **Ripristina default** e' un'azione **immediata** (richiesta GET con query `?default_agent_text=1` dopo il `confirm`): azzera il testo personalizzato **e riporta la versione a 1**. Non e' annullabile dal pannello: copia il testo prima.
- Non esiste una firma assistita admin per l'agente (la "firma assistita" di `/admin/users/{u}/contratto/firma-assistita` riguarda il contratto generale): da verificare.
- La modifica del testo e' limitata da `sanitize_html`: tag non consentiti vengono rimossi.

**Se qualcosa non va:** variabile non sostituita nel contratto firmato → nome segnaposto errato (usa quelli elencati); l'utente blocca sulla firma → mancano dati anagrafici o quota dovuta.

---

## 10. Quote e bonus legati all'agente

### Quota codice agente (480 €/KY)

**Dove:** impostazioni in **Quote** → `/admin/quote` (riquadro **Quota codice agente**, scheda **Agenti**); azioni per singolo utente nella **scheda utente** (riquadro **Percorso agente → Quota per il codice agente**). Le vecchie rotte `/admin/quote-codice-agente*` mantengono le azioni di salvataggio.

**A cosa serve:** quota unica per ottenere il codice agente (default 480): si paga **fra l'approvazione e la firma** del contratto; chi non ha pagato non puo' firmare, quindi non esiste un agente senza aver pagato.

**Come si fa:**
1. Riquadro impostazioni (si salva per conto suo): **Importo (euro)**, **Quota attiva**, **KY restituiti a chi paga in euro** (0 = nessuna restituzione), **Fido aggiuntivo a chi paga in KY**, metodi di pagamento (Stripe, PayPal, Bonifico, KY — quelli non configurati restano nascosti).
2. Elenco pagamenti: scheda **Agenti** dell'elenco "Quote registrate" con filtro stato; pulsanti riga **Conferma** / **Rifiuta** (bonifico), **Annulla quota**, **Salda comunque**, **Verifica e salda** (ripesca un pagamento in euro finito `failed` ma realmente incassato: Stripe/PayPal verificati sul server del gateway).
3. Per una persona: **Esonera dalla quota** (motivo obbligatorio min 5) / **Revoca l'esonero** (solo prima della firma); trattamento personalizzato (KY restituiti / fido) dal riquadro **trattamento**.

**Regole:**
- `agent_code_fee_due_cents`: NULL = non deve (tutti gli agenti di prima), **0 = esonerato**, >0 = la deve (importo "scattato" all'approvazione, non cambia se poi cambi la quota).
- In **euro** si pagano 480 e non si ricevono KY (salvo la leva "KY restituiti" > 0); in **KY** il conto va sotto di 480 con fido aggiuntivo se la leva e' accesa: e' moneta creata dal circuito (480 KY = 16 volte la quota privati).
- Con la quota attiva l'agente paga **una quota sola**: all'approvazione i 30 dei privati sono **sospesi**; se rinuncia o viene rifiutato tornano dovuti.
- Uscite dal percorso: rinuncia a quota pagata, annullamento, rifiuto, esonero — tutte tolgono il fido aggiuntivo e chiudono i checkout aperti.

**Attenzione:**
- Il **rifiuto/annullamento non restituiscono in automatico gli euro**: se pagata in euro il rimborso va disposto a mano; se in KY il movimento viene stornato. Annullare una quota gia' saldata riapre i 30 dei privati.
- Se i 480 erano gia' stati usati e l'agente ha gia' firmato, annullare la quota lo lascia agente con la quota di nuovo dovuta (finisce nell'audit con `era_gia_agente`).
- Se l'interruttore e' acceso ma manca importo o un metodo eseguibile compare "L'interruttore e' acceso ma la quota non sta chiedendo niente a nessuno".
- Il limite giornaliero di uscita di un conto puo' impedire di pagare 480 KY (avviso nel riquadro).

**Se qualcosa non va:** pagamento in euro riuscito ma quota non saldata → stato `failed` → **Verifica e salda**; bonifico ricevuto → **Conferma**; l'utente dice "non posso firmare" → guarda la pillola nella scheda utente.

### Bonus segnalazione a 3 livelli (amico / agente / attivita')

**Dove:** importi in **Limiti** → `/admin/limits` → riquadro **Bonus KY per segnalazione** (campi **Amico (KY)**, **Agente (KY)**, **Attivita' (KY)**) → **Salva default**.

**A cosa serve:** premio in KY al **segnalante** quando l'invitato completa un livello. Default 10 / 50 / 100 KY. 0 = livello disabilitato.

**Regole:**
- **Amico**: l'invitato si registra come privato; erogato quando **verifica l'email** (non piu' alla registrazione, dal 28/08). **Agente**: l'invitato firma il contratto agente. **Attivita'**: l'azienda dell'invitato ottiene il **KYC approvato** (e le segnalazioni aziende "contratto firmato", vedi sopra).
- **Non cumulativi**: se lo stesso invitato fa amico → agente, il segnalante riceve solo la **differenza** (es. 40 su 50).
- Idonei come segnalanti solo i **privati non agenti** (niente bonus se il segnalante e' un'azienda o un agente).
- **Chi paga**: amico e agente sono pagati dall'**agente di riferimento del segnalante** (`mlm_client_agent_id`) dal suo conto; attivita' dal conto madre/Cassa Circuito. Se il segnalante non ha un agente (o l'agente non ha conto attivo) paga la Cassa Circuito.
- **Regola del fido (28/08/2026)**: l'agente paga solo se il conto ha capienza **entro il fido** (saldo + massimale); altrimenti il bonus **non viene erogato** (solo log) — sostituisce la regola precedente "l'agente paga sempre anche oltre il fido". L'agente riceve notifica dell'addebito (con saldo residuo) e il segnalante la notifica del bonus.
- Movimento `kind = portal_cashback` (mai soggetto a commissione), audit `referral_bonus.credited`.

**Attenzione:** riassegnare un cliente a un altro agente cambia chi paga i bonus futuri. Un bonus non erogato per capienza non viene ritentato automaticamente (da verificare se esiste un recupero manuale).

**Se qualcosa non va:** "Il mio amico si e' registrato ma non ho avuto i 10 KY" → l'invitato non ha verificato l'email, il segnalante e' agente/azienda, l'agente pagante e' sopra fido, o l'invitato non risulta collegato (`referred_by_user_id`).

---

## 11. Regole di calcolo (riferimento per l'admin)

### Qualifiche e retrocessione

- Gradi, in ordine: **Start, Basic, Key, Senior, Top, SuperVisor, Manager**.
- `MlmRankEngine::syncRank` allinea il grado alla qualifica piu' alta soddisfatta in **entrambe le direzioni**; registra `mlm_rank_history` e audit `mlm.rank_promoted`/`mlm.rank_demoted`. La **retrocessione** invia email+in-app all'agente (fallimento email solo loggato). La **promozione** non invia notifica (da verificare) e accoda l'Extra Bonus.
- Valutazione **bottom-up** (foglie prima): una retrocessione in basso si riflette sull'upline nella stessa esecuzione.
- Nessun ricalcolo retroattivo di bonus/commissioni gia' generati.
- Pagina agente: **⚠ A rischio retrocessione** anticipa chi scendera' al prossimo ricalcolo.

### Punti, BasiQ, bonus di struttura

- **BasiQ**: un agente diventa BasiQ se raggiunge **12 punti REALI** (ledger, **senza omaggio**) entro **30 giorni** dalla firma/attivazione (`mlm_activated_at`); dopo i 30 giorni non lo diventera' mai ma puo' comunque salire di grado. Il rilevamento registra un evento `pending`.
- **Cascata di struttura** (job settimanale, regola "per POSIZIONE"): importo per grado dell'upline — Key 60 €, Senior 110 €, Top 150 €, SuperVisor 180 €, Manager 200 €. Risalendo dal BasiQ, ognuno prende l'importo del proprio grado **meno il piu' alto importo gia' incontrato sotto di se'** (negativo = 0). Somma = importo del grado piu' alto in catena. Si usa il **grado dell'upline fotografato al momento del rilevamento**. Nessuna soglia minima di eventi BasiQ per il Key (rimossa il 30/07).
- **Bonus Diretti KNM** (se acceso): 4 pt → 200 €, 6 pt → 300 €, 12 pt → 400 €; punti reali + omaggio; una volta a vita per soglia.
- **Extra Bonus** (prima promozione al grado): Senior 300 €, Top 3.000 €, SuperVisor 5.000 €, Manager 20.000 €; mai due volte per lo stesso grado, anche dopo retrocessione e nuova promozione; non retroattivo.
- Settimana di riferimento (`week_ending`) = prossimo **mercoledi'** (o oggi se e' mercoledi').

### Commissioni (dirette, indirette, estese)

Job `mlm:calculate-commissions` il **1° del mese alle 02:00**: richiama prima `mlm:recalculate-points`, poi `MlmCommissionEngine::runForMonth` (idempotente per mese e per riga, `idempotency_key`).

- **Base**: ogni ricarica crea UNA riga di base commissionabile con **l'intero importo**, valida solo il **1° del mese successivo** → pagata **una volta sola** (dal 22/07). Le righe storiche (importo/12 per 12 mesi) restano attive a scadenza naturale. Si applica il **margine KNM** (Prov K, default 30%): `base = importo × margine / 100` per riga.
- **Diretta** (punti attivi dell'agente, reali+omaggio, a inizio mese): 0–5,99 pt 0%; ≥6 5%; ≥12 10%; ≥24 15%; ≥48 20%; ≥96 25%; ≥150 30%; ≥200 40%.
- **Indirette** (BFS sulla downline): L1 4%, L2 2%, L3 1%, L4 0,5%, L5 8% (uniforme per tutti), con **gating personale** (punti attivi + Basic al 1° liv., omaggio incluso): L1 12 pt/0 Basic; L2 12 pt/2 Basic; L3 24 pt/2; L4 24 pt/2; L5 48 pt/3.
- **Estese**: dal 6° livello **0,5%** solo se l'agente e' **Top, SuperVisor o Manager**. Il blocco e' per grado **pari o superiore** al beneficiario (un Top e' bloccato da Top/SuperVisor/Manager; un grado inferiore non blocca) ed e' **a 5 livelli SOTTO** il primo bloccante incontrato (stop a L+5, incluso); i livelli 1–5 pagano sempre a tabella piena anche se il bloccante e' dentro i primi 5. Senza bloccanti la discesa e' illimitata.
- Se un agente ha meno di 12 punti e non e' esteso il motore non cammina nemmeno l'albero.

**Attenzione:** un run gia' `completed` per un mese **non viene ricalcolato**: rilanciare **Calcola** sullo stesso mese non aggiunge righe per ricariche successive. Evita di "Calcolare" un mese **futuro** prima del 1° (userebbe le basi gia' valide quel giorno e chiuderebbe il run per sempre: le ricariche fatte dopo non verrebbero mai pagate).

### Cassetto kmoney

- Ogni commissione e ogni bonus appena creati viene accreditato **subito in KY** sul conto personale dell'agente, dalla **Cassa Circuito** (movimento `mlm_wallet_credit`, initiator = un super admin attivo). Quattro contatori per l'agente: diretti, indiretti, estesi (indirette con livello > 5), bonus.
- L'accredito **non fallisce mai il calcolo**: se manca il conto agente o il super admin viene solo scritto un warning (`Log::warning`): la riga EUR esiste ma nel cassetto non c'e' nulla.
- Prelevabile = somma cassetto limitata dal saldo KY reale dell'agente. Un prelievo (richiesta agente o **Genera** admin) **riserva** il KY (lo riporta alla Cassa); il rifiuto lo rilascia.
- Lo storno di un bonus annullato passa da un movimento tecnico `mlm_bonus_reversal` nascosto dalle liste movimenti.

### Calendario dei job (richiedono `MLM_ENABLED` e scheduler/cron attivo)

| Job | Quando | Cosa |
|---|---|---|
| `mlm:recalculate-points` | ogni notte 03:00 | rileva BasiQ + valuta qualifiche (promuove/retrocede) |
| `mlm:calculate-commissions` | 1° del mese 02:00 | commissioni dirette/indirette del mese (richiama prima il ricalcolo punti) |
| `mlm:calculate-weekly-bonuses` | **mercoledi' 04:00** | cascata di struttura, Bonus Diretti (se acceso), Extra Bonus accodati |

Dove il cron non e' configurato (kosmopay.it di test) si usano i pulsanti **Ricalcola ora**, **Calcola** e (dopo ogni omaggio) il ricalcolo automatico.

---

## Incongruenze e dubbi trovati

1. **Default "Punti da ricariche" discordanti.** Il docblock di `MlmRankEngine` dice default Basic 6, Key 12, altri 24; la migration `2026_07_27_120000` lascia **0** per tutti i gradi ("non seedo valori reali"). Controllare in produzione cosa c'e' in `mlm_rank_requirements.min_deposit_points`.
2. **Testo obsoleto nel simulatore.** `/admin/mlm-simulatore`, scenario BasiQ, cita "la regola speciale del Key (3° BasiQ)": la soglia dei 3 eventi e' stata **rimossa il 30/07/2026** (`MlmBonusService`). La tabella non la applica piu': solo il testo e' vecchio.
3. **Seed di verifica.** (a) I risultati attesi includono 20.300 € di Bonus Diretti, ma l'interruttore e' spento di default dal 14/08; (b) `MLM_VERIFICATION_SEED.sql` citato come "Opzione B" non e' nella root; (c) il seed + i tre comandi, su un DB con conti reali, creano accrediti KV veri nel cassetto e un run di commissioni del mese.
4. **`_dev-tools/` "esclusa da Git".** Il README del simulatore lo afferma ma `.gitignore` non ha la regola (non verificato se la cartella e' tracciata): `mlm:simula` senza argomenti puo' non trovare lo scenario di esempio sul server. Su cPanel non c'e' comunque terminale.
5. **Messaggi di esito invisibili in "Segnalazioni aziende".** `CompanyReportController` risponde con `->with('status', …)` ma il layout mostra solo `portal_success/portal_error/portal_info` e la vista non stampa `session('status')`: nessun feedback visibile dopo ✅/❌.
6. **"Bonus accreditato" anche quando non lo e'.** `markContractSigned` chiude la segnalazione come firmata e dice "bonus accreditato" anche se il bonus non e' stato erogato (importo 0, segnalante senza conto attivo, nessun super admin): solo `Log::warning`.
7. **Report guadagni conta i bonus annullati.** `MlmEarningsReportController` somma `amount_eur_cents` di tutte le righe senza escludere `cancelled`: dopo "Annulla e storna" i Bonus Diretti annullati restano in "Maturato" e "Da pagare". (Da verificare anche l'eventuale liquidazione pending che li includeva: il comando cambia lo stato ma non il totale del payout.)
8. **Menu MLM solo per super admin.** Le rotte accettano `canAccessBackoffice()`/`backoffice.full`; il menu mostra il blocco solo a `is_super_admin`.
9. **Doppio audit.** Spostamento agente e riassegnazione cliente scrivono due righe di audit (una nel controller `admin.mlm.*`, una nel servizio `mlm.*`).
10. **Docblock di `ReferralBonusService` parzialmente vecchio.** In testa dice "l'agente paga SEMPRE, anche oltre il fido"; il codice (28/08) lo sostituisce con la **capienza entro il fido** (altrimenti non eroga). Vale il codice. Il contesto "i bonus segnalazione li paga l'agente (10/50)" resta vero ma con questo limite.
11. **Rifiuto richiesta agente senza guardie di stato.** `reject()` non controlla che l'utente non sia gia' agente ne' che la richiesta sia `pending` (la UI mostra Rifiuta solo per le pending, ma la rotta accetta POST diretti). Non esiste UI per ritirare un'approvazione.
12. **Liquidazioni: note non inseribili.** `reject`/`markPaid` accettano `admin_notes` ma la vista non ha il campo; nessuna notifica all'agente su approva/paga (da verificare).
13. **Riserva cassetto in "Genera" non limitata al saldo reale** (a differenza del prelievo self-service) e senza blocco se la riserva fallisce.
14. **Run mensile `completed` non riapribile.** Rieseguire **Calcola** non ricalcola; un mese futuro calcolato in anticipo chiude il run.
15. **Ripristina default dei testi agente** reimposta la versione a 1 con una GET fuori da ogni conferma server; non c'e' storico dei testi modificati nel pannello.
16. **`referred_by_user_id` non aggiornato** dallo spostamento nell'albero: albero MLM e invito originale possono divergere (impatto sui bonus segnalazione da verificare).
17. **I rank del `MlmTreeSeeder` non coprono i requisiti reali** (incoerenza attesa, nota gia' nota): gli agenti seed possono retrocedere al primo ricalcolo; non e' un bug.
18. **`mlm_payouts` vuota in produzione:** l'intero flusso Genera → Approva → Paga e' coperto dai test ma **mai esercitato su dati reali**: eseguire una prova controllata prima del primo pagamento.
19. **Migration in produzione:** le modifiche di schema MLM si applicano via SQL su phpMyAdmin, non con `artisan migrate`; verificare che colonne come `min_deposit_points`, `mlm_direct_bonuses_enabled`, `mlm_metric_grants`, `mlm_wallet_ledger` esistano sul DB di kosmopay.it prima di usare le relative pagine (altrimenti errore 500).
