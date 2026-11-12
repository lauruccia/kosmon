<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Il registro dei pagamenti NON andati a buon fine.
 *
 * Fino al 12/11/2026 un pagamento rifiutato (limite, saldo, PIN) lasciava
 * solo una riga in audit_logs, e una richiesta scaduta restava nella sua
 * tabella d'origine: nessun posto unico in cui leggere «questo pagamento non
 * e' passato, e perche'». Questa tabella e' quel posto.
 *
 * NON sono righe di `transfers`, di proposito: `transfers` e' letta da saldi,
 * totali, estratti conto e limiti giornalieri, e la sua idempotency_key
 * restituirebbe il movimento fallito a chi riprova con la stessa chiave.
 *
 * Niente chiavi esterne: un tentativo deve sopravvivere alla cancellazione
 * del conto o della richiesta a cui si riferiva. `context` e' TEXT e non JSON
 * perche' l'hosting di test ha un MySQL che non regge json_valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failed_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('outcome', 20);
            $table->string('reason_class', 20)->nullable();
            $table->string('reason_code', 60)->nullable();
            $table->text('reason')->nullable();
            $table->string('channel', 60)->nullable();
            $table->string('currency', 3)->default('KY');
            $table->unsignedBigInteger('amount')->nullable();
            $table->unsignedBigInteger('from_account_id')->nullable();
            $table->unsignedBigInteger('to_account_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('source_type', 120)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->string('idempotency_key', 191)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('context')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['from_account_id', 'occurred_at'], 'fpa_from_idx');
            $table->index(['to_account_id', 'occurred_at'], 'fpa_to_idx');
            $table->index(['outcome', 'occurred_at'], 'fpa_outcome_idx');
            $table->index('occurred_at', 'fpa_occurred_idx');
            // Una sorgente (richiesta, checkout, programmato) puo' finire male
            // una volta sola per esito: e' la rete contro i doppioni.
            $table->unique(['source_type', 'source_id', 'outcome'], 'fpa_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_payment_attempts');
    }
};
