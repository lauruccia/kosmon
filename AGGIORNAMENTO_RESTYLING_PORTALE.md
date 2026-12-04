# Restyling portale — aggiornamento PHP del 4 dicembre 2026

## Come usarlo su cPanel

1. Scarica **`aggiorna-restyling-portale.php`**. È il pacchetto completo: non occorre caricare separatamente le viste o estrarre uno ZIP.
2. Carica questo unico file in **`public_html`**, accanto a `index.php`.
3. Apri **`https://kmoney.it/aggiorna-restyling-portale.php`** e inserisci **la stessa chiave dei precedenti aggiornamenti** (sidebar/correzioni portale). La chiave nel pacchetto è memorizzata solo come hash.
4. Controlla la cartella Laravel rilevata: su KMoney normalmente **`/home2/kmoney/kosmon_git`**. Il pulsante di controllo non modifica i file applicativi.
5. Se tutti i controlli riescono, premi **Applica aggiornamento con backup**. Lo script salva le versioni realmente presenti sul server in `storage/app/private/restyling-portale-release` prima di sostituirle.
6. Ricarica con **Ctrl+F5** e controlla dashboard e movimenti, da computer e telefono. Apri Altri filtri, Esporta documenti e l'anteprima di un movimento; verifica anche header e navigazione admin. Non servono transazioni reali.
7. Se necessario, usa **Ripristina versione precedente**. Al termine della verifica usa **Elimina questo script**; i backup privati rimangono disponibili. Non caricare sul server cartelle `work` o file contenenti chiavi in chiaro.

Il pacchetto richiede il **primo restyling dashboard**, già visibile negli screenshot forniti, e i partial delle sidebar precedenti. Se trova una versione diversa o modifiche incompatibili, si ferma senza forzare l'aggiornamento. Comunica il messaggio del controllo prima di sostituire manualmente file differenti.

Nessuna migration, SQL, build, aggiornamento Composer o modifica del database dei conti. Si aggiorna soltanto la cache delle viste, senza svuotare sessioni e cache applicative generali. Non modifica `public_html/index.php`, `.env`, vendor, route, autorizzazioni o motore dei pagamenti.

## Cosa cambia

- **Presentazione comune:** titoli a sinistra, icone uniformi in header, date distanziate, stato contabilizzato più discreto e ombre alleggerite. Innesto nei partial delle sidebar già autorizzate; il layout principale non viene incluso nel rilascio, così eventuali altre modifiche al menu rimangono intatte.
- **Dashboard:** disponibilità, saldo effettivo e fido distinti; utilizzo del fido vicino al saldo; eliminati i riepiloghi duplicati; sottoconti vuoti ridotti a collegamento; carte e limiti espandibili. Grafici Flussi/Saldo raccolti in un pannello con tastiera e preferenza locale per utente/conto. Nessun saldo o testo dei movimenti viene memorizzato nelle preferenze.
- **Confronti:** periodo esplicito di 30 giorni e valore del periodo precedente. Il controller passa alla vista due interi già calcolati dalla query esistente, senza introdurre nuovi calcoli o query.
- **Grafico saldo:** colore neutro e messaggio quando il saldo è invariato. Le notifiche aggiornano il riepilogo rileggendo dal server il conto autorizzato corrente; non ricostruiscono disponibilità o fido dal solo importo della notifica.
- **Movimenti:** riepilogo compatto, terminologia Invia/Ricevi, esportazioni raggruppate e filtri secondari espandibili. I filtri attivi rimangono visibili e le esportazioni mantengono gli stessi parametri.
- **Anteprima laterale:** riepilogo di sola lettura dei dati già presenti nella lista; chiusura con Escape, ripristino del focus e collegamento al dettaglio completo. Nessun addebito dal pannello. Conferma/rifiuto/rimborso/ricevute e relativi controlli server restano quelli esistenti. Senza JavaScript il collegamento continua ad aprire la pagina del movimento.

La dashboard dedicata ai delegati conserva la propria struttura. Viste salvate dei filtri e nuove funzioni finanziarie non fanno parte di questo rilascio.

## Protezioni del PHP

Undici file applicativi ammessi, cinque nuovi e sei aggiornati per blocchi. Le modifiche esterne ai blocchi vengono conservate. Lo script controlla l'intero piano, avvia Laravel e verifica la sintassi dei file PHP/Blade proposti prima della prima sostituzione. Installa le dipendenze di presentazione prima delle viste che le utilizzano; ogni file viene sostituito tramite rinomina del temporaneo nella stessa directory.

Backup privato, lock contro esecuzioni concorrenti, controllo di ulteriori modifiche durante l'aggiornamento, riesecuzione senza duplicazioni, AuditLog per applicazione/ripristino e recupero automatico in caso di errore. Il ripristino verifica tutti i file prima di intervenire e si ferma se rileva modifiche successive. Il backup resta disponibile anche se il recupero richiede assistenza.

Non esiste un'opzione di sovrascrittura forzata. Le sostituzioni sono atomiche per singolo file, non una transazione unica dell'intera applicazione. L'applicazione è consentita fino al 3 gennaio 2027; ripristino e rimozione restano disponibili dopo la scadenza.

## Verifiche eseguite

- **88 test PHP superati, 229 asserzioni:** dashboard, avvisi/profilo, estratti conto, accessi backoffice, nuovi comportamenti UI, contabilizzazione, limiti e idempotenza dei pagamenti, protezioni del pacchetto. Non è stata eseguita l'intera suite del repository.
- Confronto delle viste prima/dopo per privati, aziende e delegati: moduli, campi e collegamenti preesistenti dei movimenti conservati.
- **110 combinazioni Chromium**: 11 scenari a 320/390/768/1366/1920 px, tema chiaro e scuro, senza overflow orizzontale o errori JavaScript. Verificati filtri, export, apertura/chiusura anteprima con tastiera, focus, escaping e riepilogo letto dal server. Tom Select e Chart.js reali; risposte API/notifiche simulate e nessuna operazione online.
- Copia isolata: chiave errata, controllo senza scritture, conflitto nell'ultimo file senza applicazione parziale, sintassi proposta non valida, errore AuditLog simulato dopo scrittura con recupero automatico, applicazione, riesecuzione e ripristino; conservazione di modifiche indipendenti e rifiuto del rollback dopo modifiche successive.

Tutti i test usano SQLite in memoria e file di collaudo locali. Il rilascio sul sito in uso non è stato eseguito da questa sessione.
