<?php

namespace App\Console\Commands;

use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * php artisan giftcards:sync [fornitore]
 *
 * Importa il catalogo del fornitore (di default Shoppy) in bozza e riallinea
 * prezzi e disponibilita'. Non pubblica niente.
 */
class GiftCardsSync extends Command
{
    protected $signature = 'giftcards:sync {provider=shoppy : identificativo del fornitore in config/giftcards.php}';

    protected $description = 'Sincronizza il catalogo gift card del fornitore (nuove card in bozza, nessuna pubblicazione).';

    public function handle(GiftCardDrivers $driver, GiftCardCatalogSync $sync): int
    {
        $chiave = (string) $this->argument('provider');

        try {
            $esito = $sync->run($driver->driver($chiave));
        } catch (GiftCardDriverException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Catalogo {$chiave} sincronizzato: {$esito['total']} prodotti.");
        $this->line("  nuove (in bozza): {$esito['created']}");
        $this->line("  aggiornate:       {$esito['updated']} (di cui con prezzo cambiato: {$esito['price_changed']})");
        $this->line("  non disponibili:  {$esito['unavailable']}");
        $this->line("  tornate in bozza: {$esito['reactivated']}");
        $this->line("  schede riprezzate:{$esito['repriced']}");

        return self::SUCCESS;
    }
}
