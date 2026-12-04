# Restyling dashboard — 4 dicembre 2026

## Ambito

Tre sole viste applicative: `resources/views/portal/dashboard.blade.php`, `resources/views/admin/dashboard.blade.php` e il nuovo `resources/views/partials/dashboard-presentation-styles.blade.php`.

Portale: riepilogo compatto, disponibilità esplicitamente comprensiva del fido quando presente, spiegazione del saldo negativo, movimenti prima delle statistiche, indicatori su schede chiare, limiti e programma segnalazioni più in basso. Menu e schermate operative conservati. Su mobile rimangono le sezioni già previste dalla versione precedente.

Admin: tipografia e indicatori alleggeriti, avviso KYC quando il conteggio esistente è positivo, importi allineati a destra, intestazioni persistenti nella tabella scorrevole e manutenzione in un pannello espandibile. Il comando cache conserva metodo, route, CSRF e conferma.

Gli stili condivisi vengono caricati solo dalle due dashboard. L'invito all'installazione app resta disponibile a fondo pagina senza sovrapporsi ai contenuti. Nessuna migration, SQL, build, modifica Composer o modifica alla logica finanziaria.

## Verifiche locali

- Render delle viste reali tramite controller, con migrazioni e dati dimostrativi esclusivamente su SQLite in memoria: privato, azienda, profilo in sola lettura e admin.
- Confronto delle viste prima/dopo: stessi moduli, campi input, collegamenti esistenti e contenuto degli script (normalizzati i fine riga). Il solo collegamento aggiuntivo è il richiamo KYC contestuale.
- Rami di presentazione: saldo negativo con fido, saldo zero, importi elevati e conteggio KYC positivo.
- Chromium headless: 56 combinazioni (sette scenari × quattro larghezze 320/390/768/1366 × due temi), nessun overflow orizzontale; pulsanti principali e manutenzione accessibili.
- Anteprime isolate: richieste esterne bloccate; grafici alimentati da API reali, notifiche in tempo reale, hardware e pagamenti non collaudati end-to-end.
- `php artisan test` tentato con PHP 8.3 Laragon: non avviabile perché le dipendenze di sviluppo non sono installate (`Laravel\Pail\PailServiceProvider`, PHPUnit, Faker e Mockery assenti). I controlli isolati non sostituiscono la suite completa, che va eseguita nell'ambiente di collaudo con le dipendenze previste dal lockfile prima della pubblicazione.

I file di lavoro e le anteprime sono in `work/dashboard-validation`; nessun database del sito è stato utilizzato.

## Rilascio su sito in uso

La modifica viene consegnata su branch separato: il push del branch non aggiorna `main` e non costituisce un rilascio del sito.

1. Eseguire la suite nell'ambiente di collaudo e confrontare le tre viste live con quelle della base `acdee54b69d8025cd54fb173bff9d539463568ae`. Se il server contiene modifiche successive, integrarle prima di sovrascrivere.
2. Salvare fuori da `public_html` una copia delle due dashboard attualmente presenti e dell'eventuale partial omonimo. Il backup deve provenire dal server live.
3. Tramite Gestione file cPanel, caricare **prima** `resources/views/partials/dashboard-presentation-styles.blade.php` nella cartella Laravel effettiva (su KMoney normalmente `kosmon_git`, non `public_html`), quindi le due dashboard. Il pacchetto ZIP contiene solo queste tre viste con i percorsi relativi.
4. Se le viste sono precompilate, rigenerare la sola cache Blade con il normale meccanismo di deploy. Non eseguire migration, non svuotare sessioni o cache applicative globali. Verificare che entrambe le dashboard usino il nuovo partial.
5. Aprire dashboard utente e admin da sessioni autorizzate: saldi, invia/ricevi/QR, movimenti, filtri, stato KYC, navigazione mobile e tema scuro. Il controllo grafico non richiede pagamenti reali.

In caso di problemi, ripristinare **prima le due dashboard** dal backup live; poi ripristinare o rimuovere il nuovo partial e rigenerare la sola cache Blade. Nessun ripristino del database è necessario.

Il caricamento sul server e la verifica live non sono stati eseguiti da questa sessione.
