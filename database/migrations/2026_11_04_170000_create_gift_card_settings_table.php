<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le opzioni delle gift card che l'admin cambia dal pannello (04/11/2026).
     * Una riga per opzione: chiave, valore (testo) e chi/quando l'ha cambiata.
     * Cosa c'era prima e chi l'ha cambiata sta anche nel registro eventi.
     * Senza riga vale il default del .env / config/giftcards.php.
     */
    public function up(): void
    {
        Schema::create('gift_card_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('value', 100);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_settings');
    }
};
