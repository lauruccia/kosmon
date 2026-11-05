<?php

namespace App\Services\GiftCards;

use App\Models\User;
use App\Notifications\GiftCardAdminAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avvisa gli admin quando una gift card ha bisogno di una mano.
 *
 * Due regole di fondo:
 *  - MAI far fallire l'operazione che sta segnalando: un'email che non parte
 *    non deve far perdere un rimborso o una consegna. Ogni errore qui si
 *    scrive nel log e si ignora.
 *  - Lo stesso avviso non si ripete a raffica: ogni avviso ha una chiave e,
 *    dopo il primo, tace per `giftcards.alerts.quiet_minutes`. Un acquisto
 *    fermo controllato ogni cinque minuti non deve riempire la posta.
 */
class GiftCardAlerts
{
    /**
     * @param  string        $key    identifica il problema (es. "stuck:<uuid>")
     * @param  list<string>  $lines  le righe del messaggio
     * @return bool  true se l'avviso e' partito, false se taceva o non c'era nessuno da avvisare
     */
    public function raise(string $key, string $title, array $lines, ?int $quietMinutes = null): bool
    {
        $quiet = max(1, $quietMinutes ?? GiftCardSettings::quietMinutes());

        try {
            // add() e' atomico: vince un solo chiamante, gli altri tacciono.
            if (! Cache::add('giftcard.alert.' . $key, 1, now()->addMinutes($quiet))) {
                return false;
            }

            $admins = User::query()
                ->where('is_super_admin', true)
                ->where('is_active', true)
                ->whereNotNull('email')
                ->get();

            if ($admins->isEmpty()) {
                Log::critical('giftcard.alert.no_admin', ['key' => $key, 'title' => $title]);

                return false;
            }

            $notifica = new GiftCardAdminAlert($title, $lines);

            foreach ($admins as $admin) {
                try {
                    $admin->notify($notifica);
                } catch (Throwable $e) {
                    Log::error('giftcard.alert.send_failed', ['key' => $key, 'admin' => $admin->id, 'error' => $e->getMessage()]);
                }
            }

            return true;
        } catch (Throwable $e) {
            Log::error('giftcard.alert.error', ['key' => $key, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
