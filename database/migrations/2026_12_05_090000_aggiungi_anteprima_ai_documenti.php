<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PDF di anteprima facoltativo dei documenti riservati ai soci in formato Office/OpenDocument, che il browser non mostra
 * da sé: il socio vede il PDF e scarica l'originale. Stesso disco del file principale. `null` = nessuna anteprima
 * (sempre per PDF e immagini, che si mostrano direttamente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('preview_path')->nullable()->after('file_path');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('preview_path');
        });
    }
};
