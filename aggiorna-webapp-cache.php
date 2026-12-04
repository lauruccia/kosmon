<?php
/**
 * KMoney — aggiornamento cache webapp v6 (04/12/2026).
 * Caricare questo singolo file nella cartella pubblica del sito, aprirlo e
 * inserire la chiave fornita con il rilascio. GET controlla, POST applica.
 * Nessuna migration e nessun SQL. Non modifica saldi, permessi o rotte.
 * Backup privato, controllo dei conflitti, ripristino e rimozione dello script.
 */
declare(strict_types=1);

const KM_PWA_KEY_HASH = 'f47a4f185b10c646676e34398914d7293d915848b1a13e914947820beac842be';
const KM_PWA_EXPIRES = '2027-01-03T23:59:59+01:00';
const KM_PWA_PAYLOAD = 'eyJwdWJsaWMvc3cuanMiOnsibW9kZSI6InBhdGNoIiwiaHVua3MiOltbImNvbnN0IFBBR0VfQ0FDSEUgICAgPSBgJHtDQUNIRV9WRVJTSU9OfS1wYWdlc2A7IiwiLy8gTGUgdmVjY2hpZSBjYWNoZSBkZWxsZSBwYWdpbmUgdmVuZ29ubyBlbGltaW5hdGUgYWxsJ2F0dGl2YXppb25lLiJdLFsiLmZpbHRlcihrZXkgPT4ga2V5LnN0YXJ0c1dpdGgoJ2ttb25leS0nKSAmJiBrZXkgIT09IFNUQVRJQ19DQUNIRSAmJiBrZXkgIT09IFBBR0VfQ0FDSEUpIiwiLmZpbHRlcihrZXkgPT4ga2V5LnN0YXJ0c1dpdGgoJ2ttb25leS0nKSAmJiBrZXkgIT09IFNUQVRJQ19DQUNIRSkiXSxbIiAgICAvLyBCeXBhc3MgcGVyIHBlcmNvcnNpIGNyaXRpY2lcbiIsIiAgICAvLyBOYXZpZ2F6aW9uaSBzZW1wcmUgbGl2ZTsgc2VuemEgcmV0ZSBtb3N0cmlhbW8gc29sbyBsYSBwYWdpbmEgb2ZmbGluZSBuZXV0cmEuXG4gICAgaWYgKHJlcXVlc3QubW9kZSA9PT0gJ25hdmlnYXRlJyB8fCByZXF1ZXN0LmhlYWRlcnMuZ2V0KCdhY2NlcHQnKT8uaW5jbHVkZXMoJ3RleHQvaHRtbCcpKSB7XG4gICAgICAgIGV2ZW50LnJlc3BvbmRXaXRoKFxuICAgICAgICAgICAgZmV0Y2gocmVxdWVzdCwgeyBjYWNoZTogJ25vLXN0b3JlJyB9KS5jYXRjaCgoKSA9PlxuICAgICAgICAgICAgICAgIGNhY2hlcy5tYXRjaCgnL29mZmxpbmUuaHRtbCcpLnRoZW4ob2ZmbGluZSA9PiBvZmZsaW5lIHx8IG5ldyBSZXNwb25zZShcbiAgICAgICAgICAgICAgICAgICAgJ05lc3N1bmEgY29ubmVzc2lvbmUuIFJpcHJvdmEgcXVhbmRvIHNlaSBvbmxpbmUuJyxcbiAgICAgICAgICAgICAgICAgICAgeyBzdGF0dXM6IDUwMywgaGVhZGVyczogeyAnQ29udGVudC1UeXBlJzogJ3RleHQvcGxhaW47IGNoYXJzZXQ9dXRmLTgnIH0gfVxuICAgICAgICAgICAgICAgICkpXG4gICAgICAgICAgICApXG4gICAgICAgICk7XG4gICAgICAgIHJldHVybjtcbiAgICB9XG5cbiAgICAvLyBCeXBhc3MgcGVyIHBlcmNvcnNpIGNyaXRpY2lcbiJdLFsiICAgIGlmIChyZXF1ZXN0LmhlYWRlcnMuZ2V0KCdhY2NlcHQnKT8uaW5jbHVkZXMoJ3RleHQvaHRtbCcpKSB7XG4gICAgICAgIGV2ZW50LnJlc3BvbmRXaXRoKFxuICAgICAgICAgICAgZmV0Y2gocmVxdWVzdClcbiAgICAgICAgICAgICAgICAudGhlbihyZXNwb25zZSA9PiB7XG4gICAgICAgICAgICAgICAgICAgIGlmIChyZXNwb25zZS5vaykge1xuICAgICAgICAgICAgICAgICAgICAgICAgY29uc3QgY2xvbmUgPSByZXNwb25zZS5jbG9uZSgpO1xuICAgICAgICAgICAgICAgICAgICAgICAgY2FjaGVzLm9wZW4oUEFHRV9DQUNIRSkudGhlbihjYWNoZSA9PiBjYWNoZS5wdXQocmVxdWVzdCwgY2xvbmUpKTtcbiAgICAgICAgICAgICAgICAgICAgfVxuICAgICAgICAgICAgICAgICAgICByZXR1cm4gcmVzcG9uc2U7XG4gICAgICAgICAgICAgICAgfSlcbiAgICAgICAgICAgICAgICAuY2F0Y2goKCkgPT5cbiAgICAgICAgICAgICAgICAgICAgY2FjaGVzLm9wZW4oUEFHRV9DQUNIRSkudGhlbihjYWNoZSA9PlxuICAgICAgICAgICAgICAgICAgICAgICAgY2FjaGUubWF0Y2gocmVxdWVzdCkudGhlbihjYWNoZWQgPT5cbiAgICAgICAgICAgICAgICAgICAgICAgICAgICBjYWNoZWQgfHwgY2FjaGVzLm1hdGNoKCcvb2ZmbGluZS5odG1sJylcbiAgICAgICAgICAgICAgICAgICAgICAgIClcbiAgICAgICAgICAgICAgICAgICAgKVxuICAgICAgICAgICAgICAgIClcbiAgICAgICAgKTtcbiAgICB9IiwiICAgIC8vIExlIHBhZ2luZSBIVE1MIHNvbm8gZ2VzdGl0ZSBzb3ByYTogbmVzc3VuYSBjYWNoZSBkaSBzZXNzaW9uZS4iXV19fQ==';

function km_pwa_h(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function km_pwa_lf(string $text): string { return str_replace("\r\n", "\n", $text); }

/** Controllo conservativo: nessun blocco assente/ambiguo viene forzato. */
function km_pwa_patch(string $source, array $hunks): string
{
    $windows = str_contains($source, "\r\n");
    $result = km_pwa_lf($source);
    foreach ($hunks as $hunk) {
        [$before, $after] = $hunk;
        $count = substr_count($result, $before);
        $already = substr_count($result, $after);
        if ($already === 1 && !str_contains(str_replace($after, '', $result), $before)) {
            continue; // Già applicato: idempotente anche dopo git pull.
        } elseif ($count === 1 && $already === 0) {
            $result = str_replace($before, $after, $result);
        } else {
            throw new RuntimeException('Il layout contiene modifiche incompatibili o un blocco ambiguo. Nessun aggiornamento forzato.');
        }
    }
    return $windows ? str_replace("\n", "\r\n", $result) : $result;
}

function km_pwa_payload(): array
{
    $json = base64_decode(KM_PWA_PAYLOAD, true);
    if ($json === false) throw new RuntimeException('Pacchetto non valido.');
    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

function km_pwa_root(string $candidate): string
{
    $root = realpath($candidate);
    if ($root === false || !is_file($root.'/artisan') || !is_file($root.'/bootstrap/app.php') || !is_dir($root.'/resources/views')) {
        throw new RuntimeException('Cartella Laravel non valida. Inserire il percorso assoluto dell’applicazione.');
    }
    return $root;
}

function km_pwa_find_root(): string
{
    $candidates = [__DIR__, dirname(__DIR__), __DIR__.'/../kmoney-app'];
    // cPanel può tenere Laravel fuori da public_html: seguiamo index.php.
    $index = is_file(__DIR__.'/index.php') ? (string) file_get_contents(__DIR__.'/index.php') : '';
    if (preg_match_all('~__DIR__\s*\.\s*[\'"]([^\'"]+)/(?:vendor/autoload|bootstrap/app)\.php[\'"]~', $index, $matches)) {
        foreach ($matches[1] as $path) $candidates[] = __DIR__.$path;
    }
    foreach ($candidates as $candidate) {
        try { return km_pwa_root($candidate); } catch (RuntimeException) {}
    }
    return '';
}

/** La cartella pubblica può essere separata da Laravel (cPanel public_html). */
function km_pwa_target(string $root, string $relative): string
{
    if ($relative !== 'public/sw.js') throw new RuntimeException('Destinazione non autorizzata.');
    $public = realpath(defined('KM_PWA_PUBLIC_ROOT') ? KM_PWA_PUBLIC_ROOT : __DIR__);
    if ($public === false || is_link($public.'/sw.js') || !is_file($public.'/sw.js')) {
        throw new RuntimeException('sw.js non trovato: carica lo script nella cartella pubblica attiva del sito.');
    }
    return $public.'/sw.js';
}

function km_pwa_upgrade_source(string $source): string
{
    $windows = str_contains($source, "\r\n");
    $source = km_pwa_lf($source);
    if (preg_match_all("/^const CACHE_VERSION = 'kmoney-v([1-6])';$/m", $source, $versions) !== 1) {
        throw new RuntimeException('Versione del service worker inattesa: nessun file modificato.');
    }
    $source = preg_replace("/^const CACHE_VERSION = 'kmoney-v[1-6]';$/m", "const CACHE_VERSION = 'kmoney-v6';", $source);
    // Commento presente nelle versioni precedenti, anche con diversa codifica UTF-8.
    $source = preg_replace('/^    \/\/ Pagine HTML[^\n]*\n/m', '', $source);
    $source = km_pwa_patch($source, km_pwa_payload()['public/sw.js']['hunks']);
    return $windows ? str_replace("\n", "\r\n", $source) : $source;
}

function km_pwa_plan(string $root): array
{
    $target = km_pwa_target($root, 'public/sw.js');
    $old = file_get_contents($target);
    if ($old === false) throw new RuntimeException('sw.js non leggibile.');
    $new = km_pwa_upgrade_source($old);
    return ['public/sw.js'=>['before'=>$old,'after'=>$new,'changed'=>$old !== $new]];
}

function km_pwa_write(string $path, string $content): void
{
    $temporary = tempnam(dirname($path), '.sidebar-');
    if ($temporary === false) throw new RuntimeException('Impossibile creare il file temporaneo.');
    try {
        if (file_put_contents($temporary, $content, LOCK_EX) !== strlen($content)) throw new RuntimeException('Scrittura incompleta.');
        $mode = is_file($path) ? (fileperms($path) & 0777) : 0644;
        if (!chmod($temporary, $mode)) throw new RuntimeException('Permessi non impostabili.');
        if (!rename($temporary, $path)) throw new RuntimeException('Sostituzione non riuscita.');
        if (function_exists('opcache_invalidate')) opcache_invalidate($path, true);
    } finally { if (is_file($temporary)) unlink($temporary); }
}

function km_pwa_boot(string $root): void
{
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

function km_pwa_clear_views(): void
{
    if (Illuminate\Support\Facades\Artisan::call('view:clear') !== 0) throw new RuntimeException('Impossibile svuotare la cache delle viste.');
}

/** Prima verifica TUTTI i file; non cancella modifiche successive di altre chat. */
function km_pwa_restore(string $root, array $manifest): void
{
    foreach ($manifest as $relative => $row) {
        $current = is_file(km_pwa_target($root, $relative)) ? file_get_contents(km_pwa_target($root, $relative)) : null;
        if ($current !== $row['after'] && $current !== $row['before']) {
            throw new RuntimeException('Ripristino fermato: '.$relative.' è stato modificato dopo il rilascio. Il backup resta disponibile.');
        }
    }
    foreach (array_reverse($manifest, true) as $relative => $row) {
        if ($row['before'] === null) {
            if (is_file(km_pwa_target($root, $relative)) && !unlink(km_pwa_target($root, $relative))) throw new RuntimeException('Rimozione non riuscita: '.$relative);
        } else { km_pwa_write(km_pwa_target($root, $relative), $row['before']); }
    }
}

function km_pwa_apply(string $root, string $private): string
{
    $rows = array_filter(km_pwa_plan($root), fn ($row) => $row['changed']);
    if (!$rows) return 'Aggiornamento già presente: nessun file modificato.';
    km_pwa_boot($root); // Verifica che Laravel si avvii prima di cambiare i file.
    $backup = $private.'/'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    km_pwa_write($backup, json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    chmod($backup, 0600);
    $written = [];
    try {
        foreach ($rows as $relative => $row) {
            $target = km_pwa_target($root, $relative);
            $current = is_file($target) ? file_get_contents($target) : null;
            if ($current !== $row['before']) throw new RuntimeException('Il file è cambiato durante l’aggiornamento: '.$relative);
            km_pwa_write($target, $row['after']); $written[$relative] = $row;
        }

        App\Models\AuditLog::create(['event'=>'pwa.cache_updated','ip_address'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>['release'=>'webapp-cache-2026-12-04','files'=>array_keys($rows)]]);
        km_pwa_write($private.'/latest', basename($backup));
    } catch (Throwable $error) {
        try { km_pwa_restore($root, $written);  }
        catch (Throwable $rollback) { throw new RuntimeException('Aggiornamento interrotto. Ripristino da verificare: '.$rollback->getMessage().' Backup: '.$backup, 0, $error); }
        throw new RuntimeException('Aggiornamento annullato; file ripristinati. '.$error->getMessage(), 0, $error);
    }
    return 'Cache webapp aggiornata. Backup: '.$backup.'. Chiudi e riapri la webapp, poi ricarica la pagina.';
}

function km_pwa_rollback(string $root, string $private): string
{
    if (!is_file($private.'/latest')) throw new RuntimeException('Nessun backup da ripristinare per questo aggiornamento.');
    $name = trim((string) file_get_contents($private.'/latest'));
    if ($name !== basename($name) || !preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.json$/', $name)) throw new RuntimeException('Backup non valido.');
    $manifest = json_decode((string) file_get_contents($private.'/'.$name), true, 512, JSON_THROW_ON_ERROR);
    if (array_diff(array_keys($manifest), array_keys(km_pwa_payload()))) throw new RuntimeException('Percorso non ammesso nel backup.');
    km_pwa_boot($root);
    km_pwa_restore($root, $manifest);
    App\Models\AuditLog::create(['event'=>'pwa.cache_rolled_back','ip_address'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>['release'=>'webapp-cache-2026-12-04']]);
    unlink($private.'/latest');
    return 'Ripristinata la cache webapp precedente. Il backup è stato conservato.';
}

// Consente di verificare pianificazione e ripristino nei test senza eseguire il rilascio.
if (defined('KM_PWA_LIBRARY_ONLY')) return;

date_default_timezone_set('Europe/Rome');
ini_set('display_errors', '0');
set_time_limit(120);
$cli = PHP_SAPI === 'cli';
$options = $cli ? getopt('', ['check','apply','rollback','root:','token:']) : [];
$token = (string) ($cli ? ($options['token'] ?? '') : ($_POST['token'] ?? $_GET['t'] ?? ''));
$authorized = $token !== '' && hash_equals(KM_PWA_KEY_HASH, hash('sha256', $token));
$action = $cli ? (isset($options['apply']) ? 'apply' : (isset($options['rollback']) ? 'rollback' : 'check')) : ($_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? 'check') : 'check');
if (!$cli) {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer'); header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
if (!$authorized) {
    if ($cli) { fwrite(STDERR, "Chiave mancante o non valida.\n"); exit(1); }
    if ($token !== '') http_response_code(403);
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><title>Aggiornamento webapp KMoney</title><h1>Aggiornamento cache webapp</h1><form method="post"><label>Chiave di aggiornamento <input name="token" type="password" required autocomplete="off"></label><button>Controlla aggiornamento</button></form></html>';
    exit;
}
$rootInput = (string) ($cli ? ($options['root'] ?? km_pwa_find_root()) : ($_POST['root'] ?? km_pwa_find_root()));
$message = ''; $error = ''; $rows = []; $root = ''; $private = ''; $lock = null;
try {
    $root = km_pwa_root($rootInput);
    $private = $root.'/storage/app/private/webapp-cache-release';
    if (!$cli && $action !== 'check' && !hash_equals(hash_hmac('sha256', $root, $token), (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Conferma non valida. Riapri la pagina dello script.');
    if ($action === 'delete') {
        if (!unlink(__FILE__)) throw new RuntimeException('Rimozione non riuscita: elimina lo script dal File Manager.');
        echo 'Script eliminato. Il backup privato è stato conservato.'; exit;
    }
    if ($action === 'apply' || $action === 'rollback') {
        if (time() > strtotime(KM_PWA_EXPIRES) && $action === 'apply') throw new RuntimeException('Script scaduto. È ancora possibile ripristinare o eliminare il file.');
        if (!is_dir($private) && !mkdir($private, 0700, true)) throw new RuntimeException('Cartella backup non creabile.');
        $public = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if (!$cli && $public && str_starts_with(realpath($private).DIRECTORY_SEPARATOR, $public.DIRECTORY_SEPARATOR)) throw new RuntimeException('La cartella backup risulta pubblica. Correggi la document root prima di procedere.');
        $lock = fopen($private.'/release.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Un aggiornamento webapp è già in corso.');
        $message = $action === 'apply' ? km_pwa_apply($root, $private) : km_pwa_rollback($root, $private);
    }
    $rows = km_pwa_plan($root);
} catch (Throwable $exception) { $error = $exception->getMessage(); }
finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
if ($cli) {
    echo $message."\n";
    foreach ($rows as $relative => $row) echo ($row['changed'] ? 'DA AGGIORNARE ' : 'GIÀ PRESENTE ').$relative."\n";
    if ($error) fwrite(STDERR, $error."\n");
    exit($error ? 1 : 0);
}
if ($error) http_response_code(409);
echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Aggiornamento webapp KMoney</title><style>body{font:16px/1.5 system-ui;max-width:850px;margin:40px auto;padding:0 20px;color:#182b46;background:#f4f6fa}section{background:white;border:1px solid #d5deeb;border-radius:12px;padding:24px}button,input{font:inherit;padding:10px;max-width:100%;margin:5px 0}button{cursor:pointer}label{display:block}input[name=root]{width:100%}td{padding:10px;border-bottom:1px solid #d5deeb;overflow-wrap:anywhere}table{width:100%;table-layout:fixed}p{overflow-wrap:anywhere}.error{color:#a12727}.ok{color:#17643c}</style><section><h1>Nuova cache webapp</h1><p>Aggiorna solo sw.js nella cartella pubblica attiva. Le pagine del conto non vengono salvate offline; le cache precedenti vengono eliminate all’attivazione del nuovo service worker. Nessuna migration.</p>';
if ($message) echo '<p class="ok">'.km_pwa_h($message).'</p>';
if ($error) echo '<p class="error">'.km_pwa_h($error).'</p>';
echo '<form method="post"><input type="hidden" name="token" value="'.km_pwa_h($token).'"><input type="hidden" name="csrf" value="'.km_pwa_h(hash_hmac('sha256', $root, $token)).'"><label>Cartella Laravel <input name="root" value="'.km_pwa_h($root ?: $rootInput).'" required></label><button name="action" value="check">Ricontrolla</button>';
if ($rows) {
    echo '<table><tr><th>File</th><th>Stato</th></tr>';
    foreach ($rows as $relative => $row) echo '<tr><td>'.km_pwa_h($relative).'</td><td>'.($row['changed'] ? 'Da aggiornare' : 'Già presente').'</td></tr>';
    echo '</table>';
    if (!$error && array_filter($rows, fn ($row) => $row['changed'])) echo '<button name="action" value="apply">Applica aggiornamento con backup</button>';
}
if ($private && is_file($private.'/latest')) echo '<button name="action" value="rollback">Ripristina cache webapp precedente</button>';
if ($root) echo '<button name="action" value="delete">Elimina questo script</button>';
echo '</form><p>Dopo l’aggiornamento: chiudi e riapri la webapp e verifica la navigazione. Poi elimina lo script con il pulsante qui sopra.</p></section></html>';
