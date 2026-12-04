# Correzioni confermate del portale — 4 dicembre 2026

## Cosa corregge

- **Dashboard:** il totale delle KYCard completate viene visualizzato con `ky_format`, convertendo correttamente i centesimi. Esempio: `12345` diventa **123,45 KY**. Il dato aggregato e i saldi memorizzati non vengono modificati.
- **Avvisi saldo:** accesso anche per i conti privati; gli avvisi appartengono al conto operativo corrente. Il delegato legacy rimane sul sottoconto assegnato; lo switcher accetta soltanto conti attivi autorizzati e deleghe già accettate. Le soglie vengono convertite con `ky_to_cents`; creazione, attivazione/disattivazione ed eliminazione hanno un evento AuditLog nella stessa transazione.
- **Sicurezza:** titolo e voce di menu corretti, conto corrente passato al layout; un privato mantiene il collegamento al proprio profilo personale. Stato, configurazione e verifica 2FA restano gestiti dal flusso esistente.

Il pacchetto contiene tre file aggiornati per blocchi e un nuovo helper `app/Support/PortalAccountContext.php`. Non modifica route, permessi, dati dei conti, pagamenti, dipendenze o file della funzionalità Passkey.

## Aggiornamento su cPanel

1. Carica **solo `aggiorna-correzioni-portale.php`** nella cartella pubblica del sito (`public_html`).
2. Apri `https://kmoney.it/aggiorna-correzioni-portale.php` e inserisci **la stessa chiave dei precedenti aggiornamenti**.
3. Controlla il percorso Laravel rilevato (`/home2/kmoney/kosmon_git`) e premi **Applica aggiornamento con backup**.
4. Lo script controlla tutti i blocchi e la sintassi PHP prima di scrivere. Se rileva un conflitto si ferma: non esiste una sovrascrittura forzata. Le modifiche esterne ai blocchi vengono conservate. Il nuovo helper deve essere assente oppure già identico a quello del pacchetto.
5. Apri il portale e ricarica con **Ctrl+F5**. Controlla il totale KYCard, **Avvisi saldo**, quindi **Sicurezza → Profilo**. Per la webapp chiudi e riapri la finestra, poi ricarica online.
6. Dopo la verifica premi **Elimina questo script**. Il backup rimane in `storage/app/private/correzioni-portale-release`. Il ripristino si ferma se trova modifiche successive nei file interessati.

Nessuna migration, nessun SQL, nessuna build e nessun aggiornamento Composer. Il PHP usa la chiave memorizzata come hash, registra applicazione/ripristino in AuditLog, svuota la cache delle viste e compila soltanto le viste Blade del pacchetto. Applicazione consentita fino al 3 gennaio 2027; ripristino e rimozione disponibili anche dopo la scadenza.

## Verifiche

- 44 test superati, 125 asserzioni: regressioni su dashboard, avvisi saldo e flusso 2FA, casi funzionali dedicati e verifiche del pacchetto.
- Test dedicati per importi in centesimi, conto privato, delegato legacy, switcher con delega accettata/in attesa, sessione falsificata e tentativi di modificare avvisi altrui.
- Pacchetto verificato su copia isolata: autenticazione, pianificazione, applicazione, seconda esecuzione senza duplicazioni, conservazione di modifiche indipendenti, compilazione Blade, AuditLog e ripristino. Database di collaudo esclusivamente in memoria.

Questo aggiornamento applica le tre correzioni già confermate sul portale. Non costituisce il completamento della revisione live delle pagine admin, per la quale serve ancora una sessione amministratore.
