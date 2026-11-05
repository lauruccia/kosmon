<?php

/*
|--------------------------------------------------------------------------
| Gift card rivendute nello shop KMoney
|--------------------------------------------------------------------------
|
| Progetto del 04/11/2026 (decisioni di Laura):
|
|   - il venditore e' SEMPRE Knm srl: le card sono sue, i KY incassati vanno
|     al suo conto;
|   - si paga 100% KY, mai un mix con euro;
|   - la card da 50 EUR costa 50 KY (1 KY = 1 EUR di valore nominale);
|   - tutto il catalogo del fornitore entra in BOZZA e l'admin approva una
|     card alla volta;
|   - dopo l'emissione del voucher non si annulla niente.
|
| Il codice e' generico: un fornitore e' una classe "driver" (vedi
| App\Services\GiftCards\GiftCardDriver) e le tabelle non portano il nome di
| nessun fornitore. Per aggiungerne un altro basta un driver nuovo e una voce
| qui sotto in `providers`.
|
*/

return [

    /*
    | L'azienda che vende le card (id di companies). Va impostato a mano nel
    | .env di ogni server DOPO aver guardato l'id di Knm srl: non si indovina
    | dal nome, perche' un'azienda omonima sbagliata incasserebbe le vendite.
    */
    'seller_company_id' => env('GIFTCARD_SELLER_COMPANY_ID') !== null
        ? (int) env('GIFTCARD_SELLER_COMPANY_ID')
        : null,

    /*
    | Categoria dello shop in cui compaiono le card (slug di listing_categories).
    | Se manca o non esiste, l'admin la sceglie al momento di approvare.
    */
    'category_slug' => env('GIFTCARD_CATEGORY_SLUG'),

    /*
    | Prezzo di vendita in KY, calcolato sul VALORE NOMINALE della card (non sul
    | costo): una card da 50,00 EUR a 1 KY per EUR costa 50,00 KY, anche se al
    | circuito costa 47,50.
    |
    |   ky_per_eur       KY per ogni euro di valore nominale. Stringa decimale
    |                    (max 3 decimali): niente float, gli importi sono interi.
    |   margin_percent   ricarico in piu', in percentuale (max 2 decimali).
    */
    'pricing' => [
        'ky_per_eur'     => env('GIFTCARD_KY_PER_EUR', '1.000'),
        'margin_percent' => env('GIFTCARD_MARGIN_PERCENT', '0.00'),
    ],

    /*
    | Card a importo variabile: il cliente sceglie l'importo fra il minimo e il
    | massimo del fornitore, a multipli di questo passo (in centesimi di EUR).
    | 100 = euro interi. Si abbassa solo dopo aver verificato che il fornitore
    | accetti i centesimi.
    */
    'variable_step_cents' => (int) env('GIFTCARD_VARIABLE_STEP_CENTS', 100),

    /*
    | I premi che il fornitore ci accredita (margine "reward"): se true, a ogni
    | acquisto a taglio fisso si usano i premi disponibili per coprire il costo
    | (fino al costo intero), cosi' escono meno euro. Spenti di default: i
    | premi si accumulano e si vedono nel pannello. Si accende solo dopo aver
    | deciso come contabilizzarli.
    */
    'use_rewards' => filter_var(env('GIFTCARD_USE_REWARDS', false), FILTER_VALIDATE_BOOL),

    /*
    | Riconciliazione con il fornitore (giftcards:reconcile-provider): quanti
    | giorni indietro si confrontano i conti.
    */
    'reconcile_days' => (int) env('GIFTCARD_RECONCILE_DAYS', 35),

    /*
    | Avvisi agli admin (mail + campanella) per quello che richiede una mano:
    | acquisto fermo da oltre un'ora, rimborso non riuscito, fornitore
    | inutilizzabile, euro in esaurimento presso il fornitore.
    |
    |   low_balance_cents  sotto questa cifra (centesimi di EUR) di saldo presso
    |                      il fornitore scatta l'avviso. Default 100,00 EUR.
    |   quiet_minutes      lo stesso avviso non si ripete prima di N minuti.
    */
    'alerts' => [
        'low_balance_cents' => (int) env('GIFTCARD_LOW_BALANCE_CENTS', 10000),
        'quiet_minutes'     => (int) env('GIFTCARD_ALERT_QUIET_MINUTES', 360),
    ],

    /*
    | Le immagini delle card si scaricano UNA volta quando si approva la card e
    | si servono dal nostro disco (la CSP del sito non permette immagini da
    | domini esterni, e un CDN altrui puo' sparire). Solo da questi host.
    */
    'image_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('GIFTCARD_IMAGE_HOSTS', 'cdn.shoppycode.com'))
    ))),
    'image_max_bytes' => 3 * 1024 * 1024,

    /*
    | Fornitori. La chiave e' l'identificativo salvato a database: non
    | rinominarla dopo il primo sync.
    */
    'providers' => [

        'shoppy' => [
            'driver'       => \App\Services\GiftCards\ShoppyDriver::class,
            'label'        => 'Shoppy Code',
            // L'ambiente lo decide la COPPIA url + chiavi: sandbox e produzione
            // hanno url e chiavi diverse, e il driver rifiuta di partire se non
            // coincidono (chiavi sandbox su url di produzione o viceversa).
            'base_url'     => env('SHOPPY_BASE_URL'),
            'api_key'      => env('SHOPPY_API_KEY'),
            'api_secret'   => env('SHOPPY_API_SECRET'),
            'timeout'      => 25,
            'max_attempts' => 3,
            // Attese fra un tentativo e l'altro, in millisecondi. Si riprova
            // solo su 429, 409, 5xx e rete caduta, come chiede la loro guida.
            'backoff_ms'   => [400, 1500],
        ],

    ],

];
