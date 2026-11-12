<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Dove riportare l'utente dopo la conferma dell'email (10/11/2026).
 *
 * Chi apre il conto per pagare una richiesta deve, dopo il clic sul link
 * dell'email, tornare alla richiesta e non finire sulla bacheca. Il link si
 * apre spesso su un altro dispositivo, quindi la destinazione non sta in
 * sessione ma in cache, legata all'utente. Accetta solo percorsi locali di
 * pagamento (/pay/...): niente redirect aperti.
 */
class PostVerificationReturn
{
    private const TTL_DAYS = 2;

    public function remember(int $userId, ?string $path): void
    {
        $path = $this->sanitize($path);
        if ($path !== null) {
            Cache::put($this->key($userId), $path, now()->addDays(self::TTL_DAYS));
        }
    }

    public function pull(int $userId): ?string
    {
        return $this->sanitize(Cache::pull($this->key($userId)));
    }

    public function sanitize(mixed $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        // Accetta anche l'indirizzo assoluto del sito stesso (la sessione
        // salva url.intended in forma assoluta): ne tiene solo il percorso.
        $parts = parse_url($path);
        if ($parts === false) {
            return null;
        }
        if (isset($parts['host']) && $parts['host'] !== parse_url((string) config('app.url'), PHP_URL_HOST)) {
            return null;
        }
        $local = ($parts['path'] ?? '');

        if (! preg_match('#^/pay/[A-Za-z0-9_-]+$#', $local)) {
            return null;
        }

        return $local;
    }

    private function key(int $userId): string
    {
        return 'post_verification_return:' . $userId;
    }
}
