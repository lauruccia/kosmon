# Sidebar utenti — aggiornamento del 4 dicembre 2026

Menu più leggero per privati, aziende, delegati e agenti: sezioni Il mio conto, Pagamenti, Carte e conto, Circuito, Strumenti e assistenza. Le operazioni frequenti sono visibili direttamente; le funzioni secondarie hanno un solo livello di sottomenu. Ricerca locale, icone uniformi e una sola pagina selezionata. I collegamenti autorizzati, le impostazioni di visibilità, i badge del carrello, il menu a icone e la navigazione mobile sono conservati.

## Installazione con cPanel

1. Carica **solo `aggiorna-sidebar-utenti.php`** nella cartella pubblica del sito (`public_html`).
2. Apri `https://kmoney.it/aggiorna-sidebar-utenti.php` e inserisci **la stessa chiave comunicata per l’aggiornamento della sidebar admin**.
3. Controlla il percorso Laravel rilevato. Su questo server è `/home2/kmoney/kosmon_git`. Se necessario correggilo e premi **Ricontrolla**.
4. Premi **Applica aggiornamento con backup**. Lo script incorpora i due nuovi partial e modifica soltanto quattro blocchi del layout. Conserva le modifiche della sidebar admin e quelle indipendenti di altri interventi; si ferma se trova conflitti. Non occorre caricare altri file né fare il pull per utilizzare questo pacchetto.
5. Accedi con un utente normale e premi **Ctrl+F5**. Controlla Home, invio KY, ricezione, shop, carrello e ordini. Se necessario usa **Ripristina sidebar precedente** dalla pagina dello script.
6. Dopo la verifica premi **Elimina questo script**. Se il server impedisce la rimozione automatica, eliminalo da File Manager.

Nessuna migration, nessun SQL, nessun aggiornamento Composer, nessuna build Vite. Backup privati in `storage/app/private/sidebar-utenti-release`; applicazione e ripristino sono registrati in `AuditLog`. La chiave è memorizzata nel file come hash, non in chiaro. L’applicazione è consentita fino al 3 gennaio 2027; dopo tale data rimangono disponibili ripristino e rimozione.

Lo script può aggiornare sia il layout precedente sia quello che ha già ricevuto il restyling admin. Per un deploy via Git, dopo il pull basta svuotare la cache delle viste (`php artisan view:clear` da terminale, se disponibile).

## Verifiche

- 60 test superati, 158 asserzioni: dashboard, visibilità menu, carrello, inviti sottoconti e pacchetti PHP admin/utenti.
- Chromium: conservazione di tutti i collegamenti per cinque profili (privato, azienda, delegato, agente e menu limitato), ricerca, selezione, badge, menu a icone e mobile, senza errori JavaScript.
- Pacchetto PHP collaudato su copia isolata: autenticazione, pianificazione, applicazione, seconda esecuzione senza duplicazioni, compilazione Blade, AuditLog e ripristino. Database di verifica esclusivamente in memoria.
