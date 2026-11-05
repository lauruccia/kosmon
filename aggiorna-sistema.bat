@echo off
chcp 65001 >nul
title Aggiorna KMoney - sito LIVE
cd /d "%~dp0"

set FILES=app/Http/Controllers/Admin/UserController.php app/Http/Controllers/Api/V1/MandateController.php app/Http/Controllers/PortalController.php app/Jobs/RemindPaymentRequests.php app/Models/MandatePaymentRequest.php app/Notifications/MandateConfirmationNotification.php app/Services/PaymentMandateService.php resources/views/portal/dashboard.blade.php resources/views/portal/pay-request.blade.php tests/Feature/MandateConfirmationTest.php tests/Feature/AdminUserSearchTest.php

echo ============================================================
echo   AGGIORNAMENTO KMONEY  -  codice che andra' sul sito LIVE
echo ============================================================
echo.
echo Cosa contiene:
echo   1. Ricerca utenti admin: nome e cognome in qualunque ordine
echo   2. Richieste di conferma pagamento ben visibili:
echo      notifica al cliente, riquadro rosso in dashboard,
echo      pagina di conferma piu' chiara, promemoria prima della scadenza
echo.
echo Nessun SQL da eseguire. Nessuna migration.
echo.

where git >nul 2>nul
if errorlevel 1 goto no_git

if exist ".git\index.lock" goto lock

for /f "delims=" %%b in ('git rev-parse --abbrev-ref HEAD') do set BRANCH=%%b
if /i not "%BRANCH%"=="main" goto branch_errato

echo [1/5] Test collegati a queste modifiche
where php >nul 2>nul
if errorlevel 1 goto senza_php
php artisan config:clear >nul 2>nul
php artisan test tests/Feature/MandateConfirmationTest.php tests/Feature/AdminUserSearchTest.php
if errorlevel 1 goto test_falliti
echo Test OK.
goto dopo_test
:senza_php
echo php non trovato in questo terminale: salto i test locali.
echo Le modifiche sono gia' state provate prima di preparare questo file.
:dopo_test
echo.

echo [2/5] Controllo cosa c'e' gia' su GitHub
git fetch origin main
if errorlevel 1 goto errore
echo.
echo Commit presenti qui ma NON ancora su GitHub, andranno online col push:
git log origin/main..HEAD --oneline
echo   ^(se la lista e' vuota non ce ne sono^)
echo.
echo File che verranno committati adesso:
git status --short -- %FILES%
echo.

set /p OK=Procedo con commit e push? Scrivi S e premi Invio: 
if /i not "%OK%"=="S" goto annullato

echo.
echo [3/5] Commit
git add %FILES%
if errorlevel 1 goto errore
git diff --cached --quiet -- %FILES%
if %errorlevel%==0 goto gia_committato
git commit -m "feat: richieste di conferma acquisto ben visibili (notifica, riquadro Da fare, pagina, promemoria); fix ricerca utenti admin per piu' parole" -- %FILES%
if errorlevel 1 goto errore
goto push
:gia_committato
echo Nessuna differenza da committare: le modifiche sono gia' nel commit locale.

:push
echo.
echo [4/5] Push su GitHub
git push origin main
if errorlevel 1 goto push_fallito

echo.
echo [5/5] Fatto
git log -1 --oneline
echo.
echo ============================================================
echo   CODICE SU GITHUB. Ora aggiorna il sito:
echo   cPanel - Git Version Control - Update from Remote -
echo   Deploy HEAD Commit
echo   Prima kosmopay.it per provare, poi kmoney.it.
echo   Nessun SQL.
echo ============================================================
echo.
pause
exit /b 0

:no_git
echo ERRORE: git non trovato. Apri questo file da un terminale Laragon.
goto fine_errore
:lock
echo ERRORE: trovato .git\index.lock. Un altro git e' in corso o si e' interrotto.
echo Chiudi gli altri git e cancella il file .git\index.lock, poi rilancia.
goto fine_errore
:branch_errato
echo ERRORE: sei sul ramo "%BRANCH%", non su main. Non faccio niente.
goto fine_errore
:test_falliti
echo.
echo ERRORE: i test sono falliti. NIENTE e' stato committato ne' pubblicato.
echo Copia il messaggio qui sopra e mandalo a Claude.
goto fine_errore
:push_fallito
echo.
echo ERRORE: il push non e' riuscito. Il commit resta salvato in locale.
echo Se il messaggio parla di "rejected" o "fetch first", GitHub ha commit nuovi:
echo non forzare, mandami il messaggio.
goto fine_errore
:annullato
echo.
echo Annullato. Non e' stato committato ne' pubblicato niente.
pause
exit /b 0
:errore
echo.
echo ERRORE: operazione interrotta. Copia il messaggio qui sopra e mandalo a Claude.
:fine_errore
pause
exit /b 1
