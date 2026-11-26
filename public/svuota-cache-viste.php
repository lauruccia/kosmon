<?php
/**
 * Svuota le viste Blade compilate (storage/framework/views) e la OPcache.
 * Uso: aprire dal browser  https://TUO-DOMINIO/svuota-cache-viste.php?chiave=kmoney-2611
 * Dopo l'esecuzione il file si cancella da solo.
 */
header('Content-Type: text/plain; charset=utf-8');

if (($_GET['chiave'] ?? '') !== 'kmoney-2611') {
    http_response_code(403);
    exit('Chiave non valida.');
}

$cartella = __DIR__ . '/../storage/framework/views';
$eliminati = 0;
$errori = 0;

if (is_dir($cartella)) {
    foreach (glob($cartella . '/*.php') ?: [] as $file) {
        if (@unlink($file)) {
            $eliminati++;
        } else {
            $errori++;
        }
    }
} else {
    exit('Cartella delle viste compilate non trovata: ' . $cartella);
}

if (function_exists('opcache_reset')) {
    @opcache_reset();
}

echo "Viste compilate eliminate: {$eliminati}\n";
echo "Non eliminate: {$errori}\n";

if ($errori === 0 && @unlink(__FILE__)) {
    echo "Script cancellato. Fatto.\n";
} else {
    echo "ATTENZIONE: cancella a mano public/svuota-cache-viste.php dal File Manager.\n";
}
