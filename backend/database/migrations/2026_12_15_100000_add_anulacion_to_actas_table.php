<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// HU-23: un acta mal visada se anula; queda como registro y sus dictámenes vuelven a estar por visar
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actas', function (Blueprint $table) {
            $table->dateTime('anulada_en')->nullable()->after('archivo_pdf'); // vacía = vigente
            $table->foreignId('anulada_por')->nullable()->after('anulada_en')->constrained('users');
            $table->text('motivo_anulacion')->nullable()->after('anulada_por');
        });
    }

    public function down(): void
    {
        Schema::table('actas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('anulada_por');
            $table->dropColumn(['anulada_en', 'motivo_anulacion']);
        });
    }
};
