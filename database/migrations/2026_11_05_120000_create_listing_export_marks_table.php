<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Export/import CSV dei prodotti (WooCommerce, ksm): l'ultima "fotografia" di
 * ogni prodotto uscito in un file.
 *
 * Serve a una sola cosa: dire al venditore quali prodotti sono cambiati di
 * PREZZO, GIACENZA o PERCENTUALE KY dopo l'ultimo export (o import), cioe'
 * quali vanno riallineati sugli altri portali. Non c'e' nessuna
 * sincronizzazione: e' un promemoria, calcolato confrontando i valori di
 * adesso con questa riga. Una riga per prodotto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_export_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('exported_at');
            $table->unsignedBigInteger('price_ky');
            $table->unsignedTinyInteger('ky_percentage');
            // NULL = illimitata. Per un prodotto variabile e' il totale delle varianti.
            $table->unsignedInteger('stock_quantity')->nullable();
            // Prezzi e giacenze delle varianti attive, in un'impronta sola.
            $table->string('variants_hash', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_export_marks');
    }
};
