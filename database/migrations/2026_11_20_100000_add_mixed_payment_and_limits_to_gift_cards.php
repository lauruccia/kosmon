<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gift card pagabili in parte in euro, e limiti d'acquisto (20/11/2026).
     *
     * SOLO colonne nuove, tutte con un default che lascia il comportamento di
     * oggi identico: percentuale KY 100, nessun limite, nessuna quota in euro.
     * Il codice vecchio gira anche con queste colonne presenti, e quello nuovo
     * legge tutto con un ripiego: l'ordine di rilascio (SQL prima, codice
     * dopo) e' una cautela, non un obbligo.
     *
     * gift_card_products
     *   ky_percentage          quanta parte del prezzo si paga in KY (25/50/75/100)
     *   purchase_limit_count   quante volte per cliente; null = senza limiti
     *   purchase_limit_period  total | month | semester | year (calendario solare)
     *
     * gift_card_orders
     *   eur_charged_cents      la quota pagata in euro con carta (0 = tutto KY)
     *   payment_expires_at     entro quando la quota in euro deve arrivare
     *
     * Lo stato `awaiting_payment` di gift_card_orders non richiede modifiche:
     * `status` e' una stringa, non un ENUM.
     */
    public function up(): void
    {
        Schema::table('gift_card_products', function (Blueprint $table): void {
            $table->unsignedTinyInteger('ky_percentage')->default(100);
            $table->unsignedSmallInteger('purchase_limit_count')->nullable();
            $table->string('purchase_limit_period', 12)->nullable();
        });

        Schema::table('gift_card_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('eur_charged_cents')->default(0);
            $table->timestamp('payment_expires_at')->nullable();
            $table->index(['status', 'payment_expires_at'], 'gift_card_orders_status_expires_idx');
        });
    }

    public function down(): void
    {
        Schema::table('gift_card_orders', function (Blueprint $table): void {
            $table->dropIndex('gift_card_orders_status_expires_idx');
            $table->dropColumn(['eur_charged_cents', 'payment_expires_at']);
        });

        Schema::table('gift_card_products', function (Blueprint $table): void {
            $table->dropColumn(['ky_percentage', 'purchase_limit_count', 'purchase_limit_period']);
        });
    }
};
