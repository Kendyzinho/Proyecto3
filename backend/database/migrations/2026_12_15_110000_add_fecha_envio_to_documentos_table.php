<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// HU-10: fecha_envio se agregó después en la migración que crea documentos.
// Las bases creadas antes no la tienen; en las nuevas ya existe y esto no hace nada
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('documentos', 'fecha_envio')) {
            return;
        }

        Schema::table('documentos', function (Blueprint $table) {
            $table->dateTime('fecha_envio')->nullable()->after('fecha'); // vacía = no enviado
        });
    }

    // La columna es parte de la migración que crea la tabla: no se borra aquí
    public function down(): void {}
};
