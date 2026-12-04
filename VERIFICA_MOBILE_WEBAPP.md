# Verifica mobile e webapp — 4 dicembre 2026

## Mobile e browser desktop

Verifiche eseguite sul sito pubblico e, dopo l’accesso, sul portale reale dell’utente:

- Nuova sidebar presente e operativa: ricerca per codice, apertura sottomenu e selezione della pagina.
- Menu mobile: apertura, chiusura toccando l’area esterna e chiusura dopo la selezione di un collegamento.
- Dashboard verificata a 320, 390, 768 e 1366 pixel di viewport; nessuna pagina più larga dell’area disponibile nei controlli conclusivi. Barra inferiore presente su smartphone/tablet e nascosta su desktop.
- Pagine aperte su mobile: movimenti, wallet, invio KY, ricezione KY, shop, carrello e ordini. Titoli e nuova navigazione presenti, nessuna schermata di errore e nessun errore JavaScript nei log consultati.
- Manifest pubblico valido con modalità `standalone`, avvio dalla dashboard e icone effettivamente disponibili a 192 e 512 pixel. Pagina offline disponibile.

Non sono stati eseguiti pagamenti, acquisti, modifiche del conto o invii di moduli. La prova su telefono fisico, l’installazione effettiva su iOS/Android, la fotocamera/NFC e la consegna delle notifiche push non sono comprese nella verifica via browser.

## Problema rilevato nella webapp

Il server pubblica ancora `sw.js` con `CACHE_VERSION = 'kmoney-v1'`, mentre il repository era già alla v5. La v1 conserva pagine HTML in cache: in assenza di rete può ripresentare pagine del conto, menu precedenti e token di sessione vecchi. Una verifica online della sidebar da sola non esclude questo problema nella webapp installata.

La v6 esclude tutte le pagine HTML dalla cache, usa richieste `no-store` e restituisce soltanto la schermata offline neutra se la rete manca. All’attivazione elimina le precedenti cache KMoney; gli asset statici conservano la cache. Handler push e pagamenti già presenti nel file restano invariati.

## Aggiornamento su cPanel

1. Carica **`aggiorna-webapp-cache.php` in `public_html`**, accanto allo `sw.js` effettivamente servito dal sito.
2. Apri `https://kmoney.it/aggiorna-webapp-cache.php` e inserisci la stessa chiave dei precedenti aggiornamenti delle sidebar.
3. Controlla la cartella Laravel (`/home2/kmoney/kosmon_git`) e premi **Applica aggiornamento con backup**.
4. Lo script aggiorna **il file pubblico attivo**, non una copia nella sottocartella `public` del repository Laravel. Esegue patch circoscritte sulle versioni riconosciute v1–v6, preserva gli altri handler e si ferma su conflitti o versioni inattese.
5. Chiudi tutte le finestre della webapp, riaprila online e ricarica. Il browser deve rilevare il nuovo service worker; la prima apertura può avviare l’aggiornamento. Chiudi e riapri ancora se necessario. Controlla che `https://kmoney.it/sw.js` riporti `kmoney-v6`.
6. Dopo la verifica premi **Elimina questo script**. Il backup rimane in `storage/app/private/webapp-cache-release`; il pulsante di ripristino rifiuta modifiche successive al rilascio.

Nessuna migration o SQL. Lo script registra applicazione e ripristino in `AuditLog`. La chiave è memorizzata come hash; applicazione consentita fino al 3 gennaio 2027, ripristino e rimozione disponibili anche dopo la scadenza. Nessun aggiornamento viene applicato automaticamente al server da questa chat.

## Collaudo della correzione

- 12 test JavaScript: navigazioni sempre live, assenza di scritture HTML in cache, fallback offline neutro, eliminazione delle cache precedenti, conservazione delle cache estranee, POST e altri domini non intercettati, cache asset e handler esistenti.
- 20 test PHP, 46 asserzioni: pacchetto webapp, regressioni dei pacchetti sidebar e verifica esistente delle pagine delle quote nel service worker.
- Rilascio applicato, rieseguito e annullato su copia isolata con `public_html` separata da Laravel e database esclusivamente in memoria. La copia `public/sw.js` del repository simulato rimane intatta.
