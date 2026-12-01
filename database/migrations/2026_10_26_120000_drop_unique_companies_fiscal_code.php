<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Il codice fiscale non e' piu' un vincolo alla registrazione (26/10/2026).
     *
     * Decisione di Laura: la stessa persona deve poter aprire piu' conti — per
     * esempio il suo conto personale e quello di una o piu' aziende, che per le
     * ditte individuali e le micro-imprese hanno lo STESSO codice fiscale. Fino
     * a oggi lo impediva l'indice UNIQUE su companies.fiscal_code (users.fiscal_code
     * non l'ha mai avuto).
     *
     * La P.IVA resta UNIQUE: identifica l'azienda, il codice fiscale identifica
     * la persona. Si lascia un indice NON univoco, perche' il backoffice e
     * l'import cercano ancora per codice fiscale.
     *
     * Su MySQL il server non esegue migrate: l'equivalente SQL e' in
     * SQL_PRODUZIONE_2026_10_26.sql.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique(['fiscal_code']);
            $table->index('fiscal_code');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropIndex(['fiscal_code']);
            // Puo' fallire se nel frattempo sono entrati codici fiscali doppi:
            // e' voluto, meglio fermarsi che cancellare dati.
            $table->unique('fiscal_code');
        });
    }
};
