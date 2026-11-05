<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gift card rivendute in KY (04/11/2026).
     *
     * Le tabelle sono GENERICHE: nessun nome di fornitore nelle colonne. Un
     * secondo fornitore e' una riga in `gift_card_providers` e un driver nuovo
     * nel codice, non uno schema nuovo.
     *
     * - `gift_card_providers`: un fornitore IN UN AMBIENTE. Sandbox e produzione
     *   sono due righe diverse (unique key+environment), cosi' un prodotto
     *   importato dai test non puo' mai essere venduto con le chiavi vere.
     * - `gift_card_products`: copia locale del catalogo del fornitore. Importi
     *   in CENTESIMI interi, percentuali in punti base (3,50% = 350): niente
     *   decimali nel database. `status`: draft | published | unavailable.
     * - `gift_card_orders`: un acquisto presso il fornitore, legato all'ordine
     *   dello shop. `idempotency_key` e' la chiave che si manda al fornitore:
     *   unica, cosi' un tentativo ripetuto non puo' mai comprare due volte.
     * - `gift_card_vouchers`: il codice consegnato, CIFRATO. Una riga per ordine.
     * - `listings.external_source/external_ref`: marcano un prodotto dello shop
     *   come "card di un fornitore". Servono alla guardia che impedisce di
     *   comprarlo da una strada diversa da quella delle card.
     *
     * Stringhe e non ENUM, text e non JSON: il server di produzione non esegue
     * migrate (si va da phpMyAdmin) e un ENUM si cambia solo a mano.
     */
    public function up(): void
    {
        Schema::create('gift_card_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40);
            $table->string('environment', 10);               // sandbox | live
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);     // interruttore: spento, non si vende
            $table->timestamp('last_synced_at')->nullable();
            $table->bigInteger('last_balance_cents')->nullable();   // euro disponibili presso il fornitore
            $table->timestamp('last_balance_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['key', 'environment']);
        });

        Schema::create('gift_card_products', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('provider_id')->constrained('gift_card_providers')->restrictOnDelete();
            $table->string('external_code', 80);             // il codice prodotto del fornitore
            $table->text('texts');                           // JSON: lingua => {name, description, terms, image}
            $table->string('country_language', 200)->nullable();

            $table->boolean('value_is_variable')->default(false);
            $table->unsignedInteger('face_value_cents')->nullable();   // valore nominale (null se variabile)
            $table->unsignedInteger('cost_cents')->nullable();         // quanto costa a noi (null se variabile)
            $table->unsignedInteger('variable_min_cents')->nullable();
            $table->unsignedInteger('variable_max_cents')->nullable();

            $table->string('margin_type', 20)->nullable();             // discount | reward
            $table->unsignedSmallInteger('reward_bp')->nullable();
            $table->unsignedSmallInteger('discount_bp')->nullable();
            $table->string('vat_type', 10)->nullable();                // MPV | SPV
            $table->unsignedSmallInteger('vat_rate_bp')->default(0);
            $table->string('barcode_type', 30)->nullable();

            $table->unsignedBigInteger('ky_price_cents')->nullable(); // prezzo di vendita in centesimi di KY
            $table->string('status', 20)->default('draft');           // draft | published | unavailable
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();

            $table->text('raw')->nullable();                           // risposta del fornitore, per non perdere campi
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider_id', 'external_code']);
            $table->index('status');
        });

        Schema::create('gift_card_orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('provider_id')->constrained('gift_card_providers')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('gift_card_products')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();

            $table->string('idempotency_key', 64)->unique();
            $table->string('external_order_number', 60)->nullable();

            // pending | reserved | completed | failed | refunded
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('amount_cents');                   // valore nominale ordinato
            $table->unsignedInteger('cost_cents')->nullable();         // costo addebitato dal fornitore
            $table->unsignedBigInteger('ky_charged_cents');            // KY incassati dal cliente

            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->unsignedBigInteger('refund_transfer_id')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('external_order_number');
        });

        Schema::create('gift_card_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gift_card_order_id')->unique()->constrained('gift_card_orders')->cascadeOnDelete();
            $table->text('code');                                      // CIFRATO (cast encrypted)
            $table->text('pin')->nullable();                           // CIFRATO
            $table->string('url', 500)->nullable();
            $table->date('expires_on')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('listings', function (Blueprint $table): void {
            $table->string('external_source', 30)->nullable();         // es. 'giftcard'
            $table->string('external_ref', 64)->nullable();            // uuid di gift_card_products
            $table->index('external_source');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropIndex(['external_source']);
            $table->dropColumn(['external_source', 'external_ref']);
        });

        Schema::dropIfExists('gift_card_vouchers');
        Schema::dropIfExists('gift_card_orders');
        Schema::dropIfExists('gift_card_products');
        Schema::dropIfExists('gift_card_providers');
    }
};
