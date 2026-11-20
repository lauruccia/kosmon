<?php

namespace App\Console\Commands;

use App\Models\GiftCardProvider;
use App\Services\GiftCards\GiftCardAlerts;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\Money;
use Illuminate\Console\Command;

/**
 * php artisan giftcards:check-balance
 *
 * Legge il saldo in euro che abbiamo presso ogni fornitore, lo ricorda sulla
 * riga del fornitore (lo mostra il pannello admin) e avvisa gli admin se
 * scende sotto la soglia: senza euro presso il fornitore nessuna card si
 * vende, e meglio saperlo prima che un cliente trovi "non disponibile".
 * Si lancia ogni 3 ore.
 */
class GiftCardsCheckBalance extends Command
{
    protected $signature = 'giftcards:check-balance';

    protected $description = 'Controlla il saldo in euro presso i fornitori di gift card e avvisa se e\' basso.';

    public function handle(GiftCardDrivers $drivers, GiftCardAlerts $alerts): int
    {
        $soglia = \App\Services\GiftCards\GiftCardSettings::lowBalanceCents();
        $esito  = self::SUCCESS;

        foreach ($drivers->keys() as $chiave) {
            try {
                $driver = $drivers->driver($chiave);

                if (! $driver->isConfigured()) {
                    $this->line("{$chiave}: non configurato, salto.");

                    continue;
                }

                $bilancio = $driver->balance();
                $saldo    = $bilancio->euroAvailableCents;
            } catch (GiftCardDriverException $e) {
                $this->error("{$chiave}: {$e->getMessage()}");
                $alerts->raise(
                    'balance_unreadable:' . $chiave,
                    'non riesco a leggere il saldo del fornitore',
                    ['Il controllo orario del saldo presso "' . $chiave . '" non è riuscito: ' . mb_substr($e->getMessage(), 0, 300)],
                );
                $esito = self::FAILURE;

                continue;
            }

            GiftCardProvider::query()
                ->where('key', $chiave)
                ->where('environment', $driver->environment())
                ->first()
                ?->rememberBalance($bilancio);

            $this->info("{$chiave} ({$driver->environment()}): " . Money::toDecimalString($saldo) . ' EUR disponibili.');

            if ($saldo < $soglia) {
                $alerts->raise(
                    'balance_low:' . $chiave,
                    'euro in esaurimento presso il fornitore',
                    [
                        'Presso "' . $chiave . '" restano ' . Money::toDecimalString($saldo) . ' euro, sotto la soglia di ' . Money::toDecimalString($soglia) . '.',
                        'Ricarica il saldo prima che le card smettano di essere vendibili.',
                    ],
                    180,
                );
            }
        }

        return $esito;
    }
}
