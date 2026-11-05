<?php
/**
 * KMoney - applica aggiornamento gift card da ZIP.
 * Carica nella STESSA cartella (public_html): questo file + deploy_giftcard.zip (+ rollback_giftcard.zip).
 * Apri: https://kmoney.it/applica-giftcard.php?t=gc-2026-1104
 * Finito: premi "Cancella questo script e gli ZIP".
 */
const TOKEN = 'gc-2026-1104';
const APP_ROOT_CANDIDATES = ['/home2/kmoney/kosmon_git'];

header('Content-Type: text/html; charset=utf-8');
if (!hash_equals(TOKEN, (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Not found'); }
$here = __DIR__;
$root = null;
foreach (APP_ROOT_CANDIDATES as $c) if (is_file($c.'/artisan')) { $root = $c; break; }
if (!$root) exit('App Laravel non trovata.');
if (!class_exists('ZipArchive')) exit('Estensione ZipArchive non disponibile sul server.');

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function clear_caches($root){
    $n = 0;
    foreach (array_merge(glob($root.'/bootstrap/cache/*.php') ?: [], glob($root.'/storage/framework/views/*.php') ?: []) as $f) { if (@unlink($f)) $n++; }
    if (function_exists('opcache_reset')) @opcache_reset();
    return $n;
}
function run_zip($zipPath, $root, $backupDir){
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) return ['err' => 'ZIP non apribile: '.basename($zipPath)];
    $out = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = $z->getNameIndex($i);
        if (substr($name, -1) === '/') continue;
        if (strpos($name, '..') !== false || $name[0] === '/') { $out[] = ['SALTATO (percorso non valido)', $name]; continue; }
        $dest = $root.'/'.$name;
        $data = $z->getFromIndex($i);
        if ($data === false) { $out[] = ['ERRORE lettura', $name]; continue; }
        if (is_file($dest)) {
            $b = $backupDir.'/'.$name;
            if (!is_dir(dirname($b))) @mkdir(dirname($b), 0755, true);
            @copy($dest, $b);
        }
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
        $tmp = $dest.'.tmp'.getmypid();
        if (file_put_contents($tmp, $data) === false || !@rename($tmp, $dest)) { @unlink($tmp); $out[] = ['ERRORE scrittura', $name]; continue; }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($dest, true);
        @touch($dest);
        $out[] = ['ok', $name];
    }
    $z->close();
    return ['rows' => $out];
}
function probe($url){
    $ctx = stream_context_create(['http' => ['timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach (($http_response_header ?? []) as $hd) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $hd, $m)) $code = (int)$m[1];
    return $code;
}

$act = $_POST['act'] ?? '';
echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Aggiornamento gift card</title><body style="font-family:system-ui;max-width:860px;margin:24px auto;padding:0 16px">';
echo '<h1>Aggiornamento gift card</h1><p>App: <code>'.h($root).'</code></p>';
$self = '?t='.urlencode(TOKEN);
$dz = $here.'/deploy_giftcard.zip'; $rz = $here.'/rollback_giftcard.zip';

if ($act === 'apply' || $act === 'rollback') {
    $zip = $act === 'apply' ? $dz : $rz;
    if (!is_file($zip)) exit('<p style="color:#b00">Manca '.h(basename($zip)).' in '.h($here).'</p>');
    $bk = $root.'/storage/app/update-backups/giftcard-'.$act.'-'.date('Ymd-His');
    $r = run_zip($zip, $root, $bk);
    if (isset($r['err'])) exit('<p style="color:#b00">'.h($r['err']).'</p>');
    $bad = 0; echo '<table border="1" cellpadding="4" style="border-collapse:collapse;font-size:13px">';
    foreach ($r['rows'] as [$s, $n]) { if ($s !== 'ok') $bad++; echo '<tr><td>'.h($s).'</td><td>'.h($n).'</td></tr>'; }
    echo '</table><p>File: '.count($r['rows']).' — problemi: '.$bad.'</p>';
    echo '<p>Cache cancellate: '.clear_caches($root).' (OPcache azzerata)</p>';
    $base = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://').$_SERVER['HTTP_HOST'];
    foreach (['/login', '/health'] as $p) { $c = probe($base.$p); echo '<p>'.h($p).' → '.($c ?: 'nessuna risposta').($c >= 500 ? ' <b style="color:#b00">ERRORE</b>' : '').'</p>'; }
    echo '<p>Backup dei file sostituiti: <code>'.h($bk).'</code></p>';
    echo '<p><a href="'.h($self).'">Torna</a></p>';
    exit;
}
if ($act === 'cache') { echo '<p>Cache cancellate: '.clear_caches($root).'</p><p><a href="'.h($self).'">Torna</a></p>'; exit; }
if ($act === 'delete') {
    foreach ([$dz, $rz, __FILE__] as $f) @unlink($f);
    exit('<p>Fatto: script e ZIP cancellati.</p>');
}
echo '<p>deploy_giftcard.zip: '.(is_file($dz) ? 'trovato' : '<b style="color:#b00">MANCA</b>').' — rollback_giftcard.zip: '.(is_file($rz) ? 'trovato' : 'manca').'</p>';
echo '<form method="post" action="'.h($self).'"><input type="hidden" name="act" value="apply"><button style="padding:10px 18px;font-size:16px">Applica aggiornamento</button></form><br>';
echo '<form method="post" action="'.h($self).'"><input type="hidden" name="act" value="cache"><button>Solo pulisci cache</button></form><br>';
echo '<form method="post" action="'.h($self).'" onsubmit="return confirm(\'Tornare alla versione precedente?\')"><input type="hidden" name="act" value="rollback"><button>Torna indietro (rollback)</button></form><br>';
echo '<form method="post" action="'.h($self).'" onsubmit="return confirm(\'Cancellare script e ZIP?\')"><input type="hidden" name="act" value="delete"><button>Cancella questo script e gli ZIP</button></form>';
