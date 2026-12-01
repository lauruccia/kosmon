<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KYCard: bonus per modalita' d'acquisto, carrello e ordine (26/10/2026).
     *
     * - `ky_cards.single_bonus_value`: % di KY in piu' per l'ACQUISTO SINGOLO.
     *   NULL = nessun bonus specifico, vale quello di sempre (`bonus_value`),
     *   che da oggi e' il bonus di rinnovo mensile e rate. Cosi' una card
     *   esistente continua a comportarsi come prima finche' l'admin non
     *   imposta il bonus singolo.
     * - `ky_card_orders`: UN pagamento per N card (carta, PayPal o bonifico
     *   sul totale). Ogni card dell'ordine resta una riga di
     *   `ky_card_purchases` — con il suo accredito idempotente e i suoi punti
     *   MLM — agganciata all'ordine da `ky_card_order_id`.
     * - `ky_cart_items`: il carrello sta sul CONTO, non in sessione: una
     *   riga per taglio, con la quantita'.
     *
     * Stringhe e non ENUM: su MySQL un ENUM si cambia solo con un ALTER a mano
     * (il server non esegue migrate).
     */
    public function up(): void
    {
        Schema::table('ky_cards', function (Blueprint $table): void {
            $table->decimal('single_bonus_value', 8, 2)->nullable();
        });

        Schema::create('ky_card_orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();

            $table->string('payment_method', 20);           // stripe | paypal | bank_transfer
            // pending | pending_bank_transfer | completed | failed | refunded
            $table->string('status', 30)->default('pending');

            $table->unsignedInteger('total_eur_cents');     // totale da pagare, snapshot
            $table->unsignedBigInteger('total_ky');         // KY totali, snapshot (centesimi di KY)
            $table->unsignedSmallInteger('items_count');    // quante card (somma delle quantita')

            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('paypal_order_id')->nullable()->unique();

            $table->text('admin_notes')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['account_id', 'status']);
            $table->index('status');
        });

        Schema::create('ky_cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ky_card_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->timestamps();

            $table->unique(['account_id', 'ky_card_id']);
        });

        Schema::table('ky_card_purchases', function (Blueprint $table): void {
            $table->foreignId('ky_card_order_id')->nullable()
                ->constrained('ky_card_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ky_card_purchases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ky_card_order_id');
        });

        Schema::dropIfExists('ky_cart_items');
        Schema::dropIfExists('ky_card_orders');

        Schema::table('ky_cards', function (Blueprint $table): void {
            $table->dropColumn('single_bonus_value');
        });
    }
};
