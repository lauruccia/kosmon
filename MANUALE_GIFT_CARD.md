# Manuale Gift Card (Shoppy Code) — KMoney

_Versione 04/11/2026. Fonte: codice in `app/Services/GiftCards/`, `config/giftcards.php`, `Admin/GiftCardAdminController`, test in `tests/Feature/GiftCards/`._

Le gift card sono buoni di terzi (Amazon, ecc.) forniti da **Shoppy Code** e rivenduti nello shop KMoney **pagando in KY**. Il codice del progetto è generico: un altro fornitore si aggiunge con un nuovo "driver" e una voce in `config/giftcards.php`.

---

## 1. Le regole decise (da non cambiare senza pensarci)

| Regola | Valore |
|---|---|
| Venditore | **sempre Knm srl** (id azienda in `GIFTCARD_SELLER_COMPANY_ID`; in produzione = 1). I KY incassati vanno al suo conto |
| Pagamento | **% KY decisa dall'admin per ogni card** (25/50/75/100, default 100). Con meno di 100 la parte in euro si paga **solo con carta (Stripe)** sul conto di Knm srl, entro **60 minuti** |
| Limite d'acquisto | deciso dall'admin per ogni card: N volte per conto, «in totale» / al mese / al semestre / all'anno (calendario solare), oppure nessun limite |
| Prezzo | **1 KY = 1 € di valore nominale** (card da 50 € = 50 KY), anche se al circuito costa meno |
| Dopo la consegna | **nessun annullo e nessun rimborso** automatico |
| Cashback / punti MLM | **non** si applicano alle card |
| Fido | il cliente **può** pagare usando il fido |
| IVA e fatturazione | gestite da KMoney |
| Carrello | le card **non** si mettono nel carrello: si compra con «Acquista» |
| Catalogo | tutto il catalogo entra in **bozza**; l'admin approva |

---

## 2. Come funziona, in breve

1. **Sincronizzazione**: ogni notte alle 04:10 (o col pulsante) il catalogo Shoppy viene letto. Le card nuove entrano come **Bozza**; quelle già in vendita vengono solo riallineate nel prezzo; quelle sparite dal fornitore diventano «Non più nel catalogo».
2. **Pubblicazione**: l'admin controlla i prezzi e preme **Pubblica**. La card diventa un prodotto dello shop (categoria `gift-card`) di Knm srl; l'immagine viene scaricata una volta e servita dal nostro disco.
3. **Acquisto**: il cliente apre la scheda, preme **Acquista**, in cassa paga in KY. Il sistema addebita i KY, ordina la card a Shoppy (con una chiave di idempotenza, così un tentativo ripetuto non compra due volte) e riceve il codice.
4. **Consegna**: il codice compare nella pagina dell'ordine e arriva per **email**. Nella campanella e nel pannello admin il codice **non** compare mai.
5. **Se qualcosa va storto** (vedi §6): rimborso automatico solo se Shoppy rifiuta in modo definitivo; se c'è solo un timeout l'ordine resta «in attesa» e un job lo riprende da solo.

### Card a importo fisso e variabile
- **Fisso**: un taglio (es. 25 €), prezzo fisso in KY.
- **Variabile**: il cliente sceglie l'importo fra minimo e massimo del fornitore, **in euro interi** (passo `GIFTCARD_VARIABLE_STEP_CENTS`, default 100). Nello shop la card mostra «**da** X KY» (prezzo del minimo); il prezzo reale è l'importo scelto.

---

## 3. Pannello admin — `/admin/gift-card`

Menu laterale **Gift card** (solo per chi ha accesso pieno al backoffice; gli operatori ristretti non lo vedono e ricevono 403).

**In alto, le schede**
- Per ogni fornitore: ambiente (**PRODUZIONE** / prova sandbox), euro disponibili presso il fornitore (in rosso sotto soglia; «ultimo saldo noto» se il fornitore non risponde), data ultimo aggiornamento del catalogo.
- **In vendita**, **Bozze da approvare**, **Acquisti da seguire** (acquisti non conclusi).

**Pulsante «Sincronizza il catalogo»** — rilegge il catalogo subito (massimo 6 volte al minuto).

**Acquisti (ultimi 50)** — data, cliente, card, importo €, KY addebitati, costo, stato. Stati: *In attesa del fornitore*, *Prenotata*, *Consegnata*, *Fallita, rimborso da fare*, *Rimborsata*. Il pulsante **Riprova** compare per gli acquisti non conclusi e rilancia la consegna/il rimborso con la stessa chiave (sicuro: non compra due volte). Il codice non si vede qui.

**Catalogo** — filtri Bozze / In vendita / Non più nel catalogo / Tutte, ricerca per nome o codice.
- **Pubblica** (singola card) e **Pubblica tutte le bozze** (richiede la spunta «Ho controllato i prezzi»).
- **Ritira** toglie la card dalla vendita (il prodotto sparisce dallo shop, gli ordini passati restano).
- **Vedi** apre la scheda nello shop.
- Se `GIFTCARD_CATEGORY_SLUG` non è impostata, in cima compare una tendina per scegliere la categoria.
- Vengono mostrate solo le card dell'**ambiente attuale**: quelle importate con le chiavi sandbox non si pubblicano con le chiavi di produzione (compare l'avviso «altre N card importate in un altro ambiente»).

**Quando una card non si può pubblicare**: costo maggiore del prezzo, fornitore non raggiungibile, intervallo min/max non valido (variabili), categoria mancante, azienda venditrice non configurata. Il messaggio dice quale.

---

### Le mail

A ogni consegna partono due mail, una volta sola per card: al **cliente** (con codice, PIN e condizioni) e al **venditore**, cioè il titolare del conto business di Knm srl (card venduta, valore, KY incassati, nome del cliente; **mai il codice**). Se la mail fallisce la consegna resta valida. Il venditore può disattivarla dalle preferenze notifiche (`giftcard_sold`).

### Le tre pagine del menu Gift card

Il pannello ha tre schede in alto: **Catalogo e acquisti**, **Report: vendite e guadagni**, **Opzioni**.

**Report** (`/admin/gift-card/report`)
- **Periodo**: scorciatoie (Oggi, Ultimi 7 giorni, Questo mese, Mese scorso, Quest'anno) o date «Dal/Al». Si conta per data dell'acquisto.
- **Filtri**: stato (consegnate, da seguire, rimborsate), card, tipo di margine (sconto/premi), IVA (SPV/MPV), cliente / email / numero d'ordine (anche le prime cifre del codice ordine).
- **Numeri chiave**: card consegnate e valore nominale, KY incassati, costo (euro usciti), sconto ottenuto, **premi guadagnati** e usati, **guadagno** (sconto + premi) e % sul nominale, IVA nel valore, rimborsate, da seguire.
- **Tabelle**: per giorno (con barra), per card dalla più redditizia (un clic filtra su quella card), per tipo di IVA e di margine.
- **Ogni acquisto**: elenco con data, cliente, card, ordine del fornitore, nominale, KY, costo, premi, guadagno, stato. Un clic sulla data apre il **dettaglio**.
- **Esporta CSV**: stesso elenco con gli stessi filtri (separatore «;», virgola decimale, apribile in Excel). Ogni esportazione viene registrata (chi, quando, quali filtri, quante righe). Il codice delle card non compare mai, né a video né nel CSV.
- Gli acquisti rimborsati e quelli non conclusi **non** entrano nei guadagni.

**Dettaglio acquisto** (`/admin/gift-card/acquisti/…`): cliente, ordine KMoney e del fornitore, card, tutte le cifre (nominale, KY, costo, premi, margine, IVA), date, tentativi, ultimo errore e la **cronologia degli eventi** (chi/quando ha consegnato, rimborsato, riprovato). Da qui si può usare «Riprova» se l'acquisto è fermo.

**Opzioni** (`/admin/gift-card/opzioni`): si cambiano senza toccare il `.env`:
- usare i premi per pagare gli acquisti (con spunta di conferma quando si accende);
- soglia di saldo basso (euro);
- silenzio fra due avvisi uguali (minuti, 5–10080);
- giorni della riconciliazione notturna (3–90).
Se un'opzione non è mai stata cambiata vale il `.env`. Ogni modifica è registrata: valore di prima, valore di dopo, chi e quando (tabella «Storico delle modifiche»). Prezzo, venditore e fornitore si vedono in sola lettura: toccano subito tutte le card in vendita e restano nel `.env`. Le opzioni richiedono lo script SQL `migrazione_prod_2026-11-04_gift_card_opzioni.sql`; finché non c'è, il pannello usa i valori del `.env` e non permette di salvare.

### Conti e margine (sezione «Contabilità» del pannello)

Per ogni card consegnata il sistema salva una **foto** dei dati che Shoppy restituisce: costo, **premi guadagnati**, **premi usati**, tipo di margine, tipo e aliquota di IVA. Cambiare il catalogo dopo non riscrive i conti passati.

- **Margine** = sconto sul valore nominale + premi guadagnati. Due tipi di card: *sconto* (paghi meno del nominale, es. 50 € a 49,25 €) e *premio* (paghi il nominale e Shoppy ti accredita punti, es. 3%).
- **Premi**: non sono euro sul conto, sono un saldo separato presso Shoppy. Il pannello mostra il saldo premi accumulato. Con `GIFTCARD_USE_REWARDS=true` ogni acquisto a taglio fisso usa i premi disponibili (fino al costo) per pagare meno euro; di default è spento e i premi si accumulano. Le card a importo variabile non usano mai i premi.
- **Riepilogo del mese** per tipo di IVA: card, valore venduto, KY incassati, costo, premi, margine e **IVA contenuta** (solo card monouso SPV: 22% nel valore). L'emissione delle fatture resta a KMoney.
- **Scheda fornitore**: euro disponibili, euro **riservati** a prenotazioni, premi, **piano** presso Shoppy (free/plus: cambia le percentuali premio) e data dell'ultima riconciliazione.
- **Catalogo**: colonna *Margine* (sconto o premi %), IVA e barcode di ogni card, e un avviso rosso se la card non è venduta in Italia (`country_language` senza paesi IT/EU): in quel caso non pubblicarla.
- **Giacenza**: prima di addebitare, KMoney chiede a Shoppy la giacenza stimata; se è zero la card risulta «non disponibile» e non si muove nessun KY. Se Shoppy non risponde o non lo sa, si vende comunque.

### Riconciliazione con Shoppy

Ogni notte (05:10) `giftcards:reconcile-provider` legge `GET /transactions` degli ultimi 35 giorni e confronta, gruppo per gruppo, numero di card, valore nominale, costo e premi con i nostri acquisti. Avvisa gli admin se:
- Shoppy ci ha addebitato un acquisto che da noi non esiste;
- da noi una card risulta consegnata e Shoppy non la elenca;
- i totali di un gruppo sono diversi.

Non corregge niente da solo. Prenotazioni e annullati si ignorano; il primo e l'ultimo giorno della finestra si escludono per via del fuso orario.

## 4. Avvisi automatici agli admin

Arrivano agli **super admin attivi**, via **email + campanella**, con link al pannello. Lo stesso avviso non si ripete prima di `GIFTCARD_ALERT_QUIET_MINUTES` (default 360 minuti; 180 per saldo/fornitore).

| Avviso | Quando |
|---|---|
| Acquisto fermo | un acquisto è ancora incompleto dopo oltre 1 ora |
| Conti che non tornano | la riconciliazione notturna trova una differenza con Shoppy (stesso avviso non ripetuto per 12 ore) |
| Rimborso non riuscito | il rimborso automatico fallisce |
| Fornitore inutilizzabile | errore di autenticazione/configurazione o saldo insufficiente |
| Saldo basso | euro presso Shoppy sotto `GIFTCARD_LOW_BALANCE_CENTS` (default 10000 = 100,00 €) |

Gli avvisi non contengono mai codici né dati del cliente. Se non c'è nessun super admin attivo, si scrive solo nel log (`giftcard.alert.no_admin`).

---

## 5. Comandi programmati (cron)

Richiedono il cron di cPanel `php artisan schedule:run` **ogni minuto**.

| Comando | Frequenza | Cosa fa |
|---|---|---|
| `giftcards:reconcile` | ogni 5 min | riprende gli acquisti rimasti a metà (consegna o rimborso); avvisa se fermi >1 h |
| `giftcards:check-balance` | ogni ora | legge il saldo euro presso il fornitore, lo salva, avvisa se sotto soglia |
| `giftcards:sync` | ogni notte 04:10 | sincronizza il catalogo e riallinea i prezzi |
| `giftcards:reconcile-provider` | ogni notte 05:10 | confronta i conti con Shoppy (`/transactions`) e avvisa se non tornano |

Log in `storage/logs/giftcards-*.log`. Manualmente: `php artisan giftcards:sync`, `giftcards:reconcile`, `giftcards:check-balance` (in produzione senza SSH basta il pulsante del pannello e il cron).

---

## 6. Cosa succede quando qualcosa va storto

| Situazione | Esito |
|---|---|
| Shoppy rifiuta in modo definitivo | rimborso automatico dei KY al cliente, stato *Rimborsata* |
| Timeout, errore 5xx, 409, 429 | l'ordine resta *In attesa*; il job `reconcile` riprova con la stessa chiave fino a esito certo |
| Euro insufficienti presso Shoppy / chiavi errate | acquisto non concluso + avviso admin; ricaricare il saldo e premere **Riprova** |
| Email non partita | il codice resta comunque nella pagina dell'ordine del cliente; l'email non viene inviata due volte (protezione 30 giorni) |
| Stato *Fallita, rimborso da fare* | il rimborso automatico non è andato a buon fine: **Riprova**; se persiste, rimborso manuale da Movimenti (Storno) |

**Attenzione**: stornare a mano da Movimenti un acquisto già *Consegnato* è tecnicamente possibile, ma il cliente ha il codice. Non farlo.

---

## 7. Lato cliente

- Nello shop le card hanno il pulsante «Vedi la card»; **non** c'è «Aggiungi al carrello».
- Scheda: pulsante **Acquista**; per le variabili un campo **Importo** (euro interi, entro min/max).
- Card al 100% KY: si paga in cassa solo in KY. Card con quota in euro: in cassa si addebitano subito i KY, poi si apre il pagamento con carta; la card arriva appena Stripe conferma. Se la quota non arriva in 60 minuti l'ordine si annulla e i KY tornano al cliente.
- Se la card ha un limite d'acquisto, la scheda dice «Acquistabile 1 volta al mese» e, raggiunto il limite, da quando si potrà riacquistare.
- Valgono i **limiti normali del conto** (es. limite giornaliero in uscita, default 500 KY: una card da 500 € lo esaurisce) e il fido.
- Codice, PIN, link d'uso, scadenza e condizioni: pagina dell'ordine (`Acquisti`) e email «La tua gift card è pronta».
- Nessun annullo né rimborso dopo la consegna (scritto anche nell'email).

---

## 8. Messa in produzione (checklist)

1. **Database**: eseguire in phpMyAdmin `migrazione_prod_2026-11-04_gift_card.sql` (crea le tabelle `gift_card_providers`, `gift_card_products`, `gift_card_orders`, `gift_card_vouchers` e le colonne collegate). _Il file non è ancora stato provato su MySQL: farne prima un backup e leggere gli errori se ce ne sono._
   **Poi** eseguire, nell'ordine e una volta sola ciascuno: `migrazione_prod_2026-11-04_gift_card_contabilita.sql` (colonne per premi, margine, IVA, saldi) e `migrazione_prod_2026-11-04_gift_card_opzioni.sql` (opzioni modificabili dal pannello).
2. **`.env` di produzione** (vedi `.env.example`):
   ```
   SHOPPY_BASE_URL=…        # URL di PRODUZIONE
   SHOPPY_API_KEY=…         # chiavi di PRODUZIONE
   SHOPPY_API_SECRET=…
   GIFTCARD_SELLER_COMPANY_ID=1
   GIFTCARD_CATEGORY_SLUG=gift-card
   ```
   URL e chiavi devono essere della stessa coppia (sandbox o produzione): altrimenti il driver rifiuta di partire.
3. **Categoria** `gift-card` presente fra le categorie dello shop (oppure scegliere la categoria nel pannello).
4. **Cron cPanel** `schedule:run` ogni minuto attivo.
5. **Mail** configurata (`MAIL_MAILER` non `log`) e almeno un super admin attivo con email.
6. **Saldo euro** caricato su Shoppy (sopra la soglia).
7. Dopo l'upload dei file: svuotare cache rotte/viste (`route:clear`, `view:clear`; in produzione senza artisan, cancellare `bootstrap/cache/*.php` di rotte e config e `storage/framework/views/*`).
8. `/admin/gift-card` → **Sincronizza** → controllare prezzi → **Pubblica** una sola card piccola.
9. **Primo acquisto vero** di prova con una card economica: verificare addebito KY, codice in pagina, email ricevuta, saldo Shoppy diminuito, riga in «Acquisti».
10. Solo allora **Pubblica tutte**.

## 9. Variabili `.env` (riepilogo)

| Variabile | Default | Significato |
|---|---|---|
| `SHOPPY_BASE_URL`, `SHOPPY_API_KEY`, `SHOPPY_API_SECRET` | — | accesso API Shoppy |
| `GIFTCARD_SELLER_COMPANY_ID` | — (obbligatoria) | id dell'azienda venditrice |
| `GIFTCARD_CATEGORY_SLUG` | — | categoria shop delle card |
| `GIFTCARD_KY_PER_EUR` | `1.000` | KY per euro di valore nominale |
| `GIFTCARD_MARGIN_PERCENT` | `0.00` | ricarico % |
| `GIFTCARD_VARIABLE_STEP_CENTS` | `100` | passo importi variabili (100 = euro interi) |
| `GIFTCARD_LOW_BALANCE_CENTS` | `10000` | soglia avviso saldo basso (centesimi di €) |
| `GIFTCARD_ALERT_QUIET_MINUTES` | `360` | silenzio fra due avvisi uguali |
| `GIFTCARD_USE_REWARDS` | `false` | usare i premi Shoppy per pagare gli acquisti a taglio fisso |
| `GIFTCARD_RECONCILE_DAYS` | `35` | giorni indietro della riconciliazione |

Le ultime quattro (premi, soglia saldo basso, silenzio avvisi, giorni di riconciliazione) sono i **default**: dalla pagina Opzioni si possono cambiare e il valore del pannello vince su quello del `.env`.
| `GIFTCARD_IMAGE_HOSTS` | `cdn.shoppycode.com` | host da cui scaricare le immagini |

## 10. Rischi e limiti noti

- **Fido**: se il cliente paga col fido, Knm srl paga euro veri a Shoppy mentre incassa KY da fido. Valutare un limite o un interruttore (non costruito).
- **Idempotenza Shoppy**: non si sa per quanto tempo Shoppy ricorda la chiave; i tentativi ripetuti avvengono comunque entro poche ore.
- **Dati non ancora usati**: il barcode (`barcode_type`) è salvato ma la pagina del cliente mostra solo il testo del codice; le card prenotate restano senza margine finché non vengono consegnate.
- **Centesimi**: non è noto se Shoppy accetta importi con centesimi; per questo il passo è l'euro intero.
- **Flusso B** (API lato KMoney per Shoppy: login, generazione codici da 30/60/90/120 KY) rimandato: non esiste.
- Il saldo euro Shoppy non si ricarica da KMoney.

## 11. Problemi frequenti

| Sintomo | Causa probabile | Cosa fare |
|---|---|---|
| Il menu «Gift card» non c'è | operatore ristretto | serve accesso pieno al backoffice |
| 404/«rotta non definita» dopo l'upload | cache rotte | svuotare cache rotte/viste |
| Catalogo vuoto dopo Sincronizza | chiavi/URL errati o fornitore giù | leggere il messaggio sotto la scheda fornitore |
| «Pubblica» rifiuta | vedi §3 «Quando una card non si può pubblicare» | correggere la causa indicata |
| Cliente: «Prezzo non valido» | prezzo ricalcolato dopo la pubblicazione | ripubblicare/riaprire la scheda |
| Cliente non riceve la mail | MAIL_MAILER=log o spam | il codice è comunque nella pagina ordine |
| Acquisto «in attesa» da ore | Shoppy non risponde o cron fermo | controllare il cron, poi **Riprova** |
