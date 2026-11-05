<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contabilita' dei dati che il fornitore ci restituisce (04/11/2026).
     *
     * Per ogni acquisto si ricorda quanto ci ha reso il fornitore (premi
     * guadagnati, premi usati), il tipo di margine e l'IVA della card al
     * momento della vendita: e' una FOTO, cosi' un cambio di catalogo
     * successivo non riscrive i conti passati. Sul fornitore si ricordano
     * saldo premi, euro riservati, piano e ultima riconciliazione.
     */
    public function up(): void
    {
        Schema::table('gift_card_orders', function (Blueprint $table): void {
            $table->unsignedInteger('reward_earned_cents')->nullable();
            $table->unsignedInteger('reward_used_cents')->nullable();
            $table->string('margin_type', 20)->nullable();
            $table->string('vat_type', 10)->nullable();
            $table->unsignedSmallInteger('vat_rate_bp')->nullable();
        });

        Schema::table('gift_card_providers', function (Blueprint $table): void {
            $table->bigInteger('last_reward_balance_cents')->nullable();
            $table->bigInteger('last_euro_reserved_cents')->nullable();
            $table->string('plan', 30)->nullable();
            $table->timestamp('last_reconciled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gift_card_providers', function (Blueprint $table): void {
            $table->dropColumn(['last_reward_balance_cents', 'last_euro_reserved_cents', 'plan', 'last_reconciled_at']);
        });

        Schema::table('gift_card_orders', function (Blueprint $table): void {
            $table->dropColumn(['reward_earned_cents', 'reward_used_cents', 'margin_type', 'vat_type', 'vat_rate_bp']);
        });
    }
};
