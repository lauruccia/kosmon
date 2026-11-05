<?php

namespace App\Services\GiftCards;

use App\Models\AuditLog;
use App\Models\GiftCardSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Le opzioni delle gift card che si cambiano dal pannello admin.
 *
 * Il valore cambiato a mano (tabella gift_card_settings) vince; senza riga
 * vale il default di config/giftcards.php (cioe' il .env). Se la tabella non
 * esiste ancora (SQL di produzione non eseguito) o il database non risponde,
 * si usa il default: un'opzione non deve mai fermare una vendita.
 *
 * Ogni cambio finisce nel registro eventi con il valore di prima, quello di
 * dopo, chi e da quale indirizzo.
 */
class GiftCardSettings
{
    public const USE_REWARDS       = 'use_rewards';
    public const LOW_BALANCE_CENTS = 'low_balance_cents';
    public const QUIET_MINUTES     = 'quiet_minutes';
    public const RECONCILE_DAYS    = 'reconcile_days';

    /** Le opzioni modificabili: chiave => [tipo, minimo, massimo]. */
    public static function definizioni(): array
    {
        return [
            self::USE_REWARDS       => ['bool'],
            self::LOW_BALANCE_CENTS => ['int', 0, 100_000_000],   // centesimi di euro
            self::QUIET_MINUTES     => ['int', 5, 10_080],         // fino a 7 giorni
            self::RECONCILE_DAYS    => ['int', 3, 90],
        ];
    }

    public static function useRewards(): bool
    {
        return (bool) self::get(self::USE_REWARDS);
    }

    public static function lowBalanceCents(): int
    {
        return (int) self::get(self::LOW_BALANCE_CENTS);
    }

    public static function quietMinutes(): int
    {
        return (int) self::get(self::QUIET_MINUTES);
    }

    public static function reconcileDays(): int
    {
        return (int) self::get(self::RECONCILE_DAYS);
    }

    /** Il valore in uso: quello salvato dall'admin, se c'e', altrimenti il default. */
    public static function get(string $key): bool|int
    {
        return self::cast($key, self::salvati()[$key] ?? null) ?? self::predefinito($key);
    }

    /** Il valore di default (.env / config), ignorando quello salvato. */
    public static function predefinito(string $key): bool|int
    {
        return match ($key) {
            self::USE_REWARDS       => (bool) config('giftcards.use_rewards', false),
            self::LOW_BALANCE_CENTS => (int) config('giftcards.alerts.low_balance_cents', 10000),
            self::QUIET_MINUTES     => (int) config('giftcards.alerts.quiet_minutes', 360),
            self::RECONCILE_DAYS    => (int) config('giftcards.reconcile_days', 35),
            default                 => throw new InvalidArgumentException("Opzione sconosciuta: {$key}"),
        };
    }

    /** true se l'admin ha cambiato questa opzione rispetto al default. */
    public static function eModificata(string $key): bool
    {
        return array_key_exists($key, self::salvati());
    }

    /**
     * Salva un'opzione e la registra. Restituisce true se il valore e' cambiato.
     *
     * @throws InvalidArgumentException  valore fuori dai limiti o opzione sconosciuta
     */
    public static function set(string $key, bool|int|string $valore, ?User $utente, ?string $ip = null): bool
    {
        $def = self::definizioni()[$key] ?? throw new InvalidArgumentException("Opzione sconosciuta: {$key}");
        $nuovo = self::normalizza($key, $def, $valore);
        $prima = self::get($key);

        if ($nuovo === $prima) {
            return false;
        }

        GiftCardSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => is_bool($nuovo) ? ($nuovo ? '1' : '0') : (string) $nuovo, 'updated_by' => $utente?->id],
        );

        AuditLog::create([
            'actor_user_id'  => $utente?->id,
            'event'          => 'giftcard.setting_changed',
            'auditable_type' => GiftCardSetting::class,
            'auditable_id'   => GiftCardSetting::query()->where('key', $key)->value('id'),
            'ip_address'     => $ip,
            'context'        => ['key' => $key, 'from' => $prima, 'to' => $nuovo],
        ]);

        return true;
    }

    // ── Dettagli ─────────────────────────────────────────────────────────

    /** @return array<string, string> */
    private static function salvati(): array
    {
        // Una lettura per chiamata, senza cache: sono poche righe e una cache
        // in memoria resterebbe vecchia nei processi lunghi (code, test).
        try {
            return GiftCardSetting::query()->pluck('value', 'key')->all();
        } catch (Throwable $e) {
            // Tabella assente o database non raggiungibile: valgono i default.
            Log::warning('giftcard.settings.unreadable', ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return [];
        }
    }

    private static function cast(string $key, ?string $raw): bool|int|null
    {
        $def = self::definizioni()[$key] ?? null;

        if ($raw === null || $def === null) {
            return null;
        }

        if ($def[0] === 'bool') {
            return $raw === '1';
        }

        return is_numeric($raw) ? (int) $raw : null;
    }

    private static function normalizza(string $key, array $def, bool|int|string $valore): bool|int
    {
        if ($def[0] === 'bool') {
            return filter_var($valore, FILTER_VALIDATE_BOOL);
        }

        if (is_string($valore)) {
            if (! preg_match('/^\d+$/', trim($valore))) {
                throw new InvalidArgumentException('Scrivi un numero intero.');
            }
            $valore = (int) $valore;
        }

        $valore = (int) $valore;

        if ($valore < $def[1] || $valore > $def[2]) {
            throw new InvalidArgumentException('Il valore deve essere fra ' . $def[1] . ' e ' . $def[2] . '.');
        }

        return $valore;
    }
}
