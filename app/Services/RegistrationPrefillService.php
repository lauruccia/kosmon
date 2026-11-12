<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Registrazione precompilata da un'applicazione del circuito (10/11/2026).
 *
 * Chi arriva da un portale esterno (oggi Lamèss) senza un conto KMoney deve
 * trovare il modulo di registrazione già compilato con nome, email, telefono e
 * codice fiscale che il portale conosce. I dati NON viaggiano nell'indirizzo:
 * il portale li consegna server-to-server insieme alla richiesta di pagamento
 * e riceve un codice breve; nell'indirizzo c'è solo quello.
 *
 * Il codice vive in cache (nessuna tabella, nessun SQL sul live), dura pochi
 * minuti e si può usare per precompilare più volte finché non scade, perché
 * il modulo può essere ricaricato; si brucia quando la registrazione riesce.
 */
class RegistrationPrefillService
{
    public const TTL_MINUTES = 30;

    private const FIELDS = ['name', 'email', 'phone', 'fiscal_code'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function issue(array $data): string
    {
        $clean = [];
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $clean[$field] = trim($value);
            }
        }

        $code = Str::lower(Str::random(12));
        Cache::put($this->key($code), $clean, now()->addMinutes(self::TTL_MINUTES));

        return $code;
    }

    /**
     * @return array<string, string>
     */
    public function peek(?string $code): array
    {
        if (! is_string($code) || ! preg_match('/^[a-z0-9]{12}$/', $code)) {
            return [];
        }

        $data = Cache::get($this->key($code));

        return is_array($data) ? $data : [];
    }

    public function forget(?string $code): void
    {
        if (is_string($code) && preg_match('/^[a-z0-9]{12}$/', $code)) {
            Cache::forget($this->key($code));
        }
    }

    private function key(string $code): string
    {
        return 'registration_prefill:' . $code;
    }
}
