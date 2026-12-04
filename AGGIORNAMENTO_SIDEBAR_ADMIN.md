# Aggiornamento sidebar admin — 4 dicembre 2026

La nuova sidebar usa sezioni visibili, icone uniformi, ricerca locale e un solo livello di sottomenu. Mantiene i collegamenti autorizzati dal server, i badge delle attività da gestire, il menu a icone e il pannello mobile. Il portale utenti conserva la sua navigazione.

## Aggiornamento da cPanel con un solo file

1. Scarica `aggiorna-sidebar-admin.php` e caricalo nella cartella pubblica che contiene l’`index.php` del sito, usando File Manager di cPanel.
2. Apri `https://kmoney.it/aggiorna-sidebar-admin.php` e inserisci la chiave comunicata nella chat. La chiave non è salvata in chiaro nel repository. Lo script può applicare il rilascio fino al **3 gennaio 2027**; successivamente rimangono disponibili ripristino e rimozione.
3. Controlla il percorso Laravel rilevato. Se il sito usa una struttura diversa, inserisci il percorso assoluto dell’applicazione e premi **Ricontrolla**.
4. Premi **Applica aggiornamento con backup**. Lo script contiene tutte e tre le viste necessarie: non occorre caricarle separatamente. Aggiorna il layout per blocchi e si ferma se trova conflitti. Non esiste un’opzione per forzare la sovrascrittura.
5. Apri il pannello admin, ricarica con **Ctrl+F5** e verifica Utenti, KYC, Shop, ricerca, sottomenu, menu a icone e navigazione mobile. Verifica anche un operatore con permessi limitati.
6. Se serve, torna allo script e premi **Ripristina sidebar precedente**. Il ripristino si ferma se i file sono cambiati dopo il rilascio, per conservare le modifiche successive.
7. Premi **Elimina questo script**; se il server impedisce la rimozione automatica, eliminalo da File Manager.

I backup rimangono in `storage/app/private/sidebar-admin-release`, fuori dalla cartella pubblica. Lo script controlla l’avvio di Laravel, svuota soltanto la cache delle viste, compila le tre viste del rilascio e registra l’evento in `AuditLog`. In caso di errore durante l’applicazione ripristina i file già scritti, purché non siano cambiati nel frattempo.

Non sono richiesti migration, SQL, aggiornamenti Composer o build Vite. Non cambia la configurazione delle cache, delle route o del database.

## Alternativa: deploy Git

Dopo il pull dal repository, le tre viste sono già aggiornate. Lo script le riconosce e non le sostituisce. Per il normale deploy Git basta svuotare la cache delle viste (`php artisan view:clear`, se disponibile da terminale); non caricare vecchi script di aggiornamento di altre funzionalità.

## File dell’intervento

- `resources/views/layouts/portal.blade.php`: collegamenti ai partial e disattivazione della vecchia navigazione admin.
- `resources/views/partials/admin-navigation-styles.blade.php`: stile circoscritto al backoffice.
- `resources/views/partials/admin-navigation-script.blade.php`: raggruppamento dei link esistenti, ricerca e interazioni.
- `aggiorna-sidebar-admin.php`: pacchetto autonomo per il server.
- `tests/Unit/AdminSidebarReleaseTest.php`: idempotenza, conflitti, corrispondenza del pacchetto e ripristino conservativo.
