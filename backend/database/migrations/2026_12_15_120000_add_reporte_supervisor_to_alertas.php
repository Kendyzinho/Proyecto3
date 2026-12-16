<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// El supervisor(a) también puede generar una alerta sobre su estudiante, con un motivo y una descripción.
// La ven Coordinación y Jefatura
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alertas', function (Blueprint $table) {
            $table->enum('tipo', ['abandono', 'inasistencia', 'sin_confirmar', 'supervisor'])->change();
            $table->string('motivo', 30)->nullable()->after('tipo');
            $table->text('descripcion')->nullable()->after('motivo');
            $table->foreignId('reportada_por')->nullable()->after('descripcion')->constrained('users');
        });
    }

    public function down(): void
    {
        DB::table('alertas')->where('tipo', 'supervisor')->delete();

        Schema::table('alertas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reportada_por');
            $table->dropColumn(['motivo', 'descripcion']);
            $table->enum('tipo', ['abandono', 'inasistencia', 'sin_confirmar'])->change();
        });
    }
};
