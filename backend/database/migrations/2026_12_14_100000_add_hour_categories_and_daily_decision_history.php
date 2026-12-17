<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tipos_practica', function (Blueprint $table) {
            $table->unsignedSmallInteger('horas_presenciales_requeridas')->default(0)->after('horas_requeridas');
            $table->unsignedSmallInteger('horas_autonomas_requeridas')->default(0)->after('horas_presenciales_requeridas');
        });

        Schema::table('habilitaciones', function (Blueprint $table) {
            $table->unsignedSmallInteger('horas_presenciales_requeridas')->default(0)->after('horas_requeridas');
            $table->unsignedSmallInteger('horas_autonomas_requeridas')->default(0)->after('horas_presenciales_requeridas');
        });

        Schema::table('registros_diarios', function (Blueprint $table) {
            $table->enum('categoria_horas', ['presencial', 'autonoma'])->nullable()->after('actividades');
        });

        Schema::create('decisiones_registro_diario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registro_diario_id')->constrained('registros_diarios')->cascadeOnDelete();
            $table->foreignId('supervisor_id')->constrained('supervisores');
            $table->enum('validacion', ['confirmado', 'rechazado']);
            $table->dateTime('fecha_hora');
            $table->timestamps();
            $table->index(['registro_diario_id', 'fecha_hora']);
        });

        // Migración conservadora: preserva los totales existentes tratándolos como presenciales.
        // La Coordinación/Jefatura puede ajustar la distribución en la parametrización de la malla.
        DB::table('tipos_practica')->orderBy('id')->chunkById(200, function ($tipos) {
            foreach ($tipos as $tipo) {
                DB::table('tipos_practica')->where('id', $tipo->id)->update([
                    'horas_presenciales_requeridas' => $tipo->horas_requeridas,
                    'horas_autonomas_requeridas' => 0,
                ]);
            }
        });

        DB::table('habilitaciones')->orderBy('id')->chunkById(200, function ($habilitaciones) {
            foreach ($habilitaciones as $habilitacion) {
                DB::table('habilitaciones')->where('id', $habilitacion->id)->update([
                    'horas_presenciales_requeridas' => $habilitacion->horas_requeridas,
                    'horas_autonomas_requeridas' => 0,
                ]);
            }
        });

        // Las jornadas históricas ya confirmadas siguen contando para el total y se imputan
        // a presencial, que era la única categoría que existía antes de esta migración.
        DB::table('registros_diarios')->whereNotNull('hora_entrada')->update(['categoria_horas' => 'presencial']);
    }

    public function down(): void
    {
        Schema::dropIfExists('decisiones_registro_diario');

        Schema::table('registros_diarios', function (Blueprint $table) {
            $table->dropColumn('categoria_horas');
        });

        Schema::table('habilitaciones', function (Blueprint $table) {
            $table->dropColumn(['horas_presenciales_requeridas', 'horas_autonomas_requeridas']);
        });

        Schema::table('tipos_practica', function (Blueprint $table) {
            $table->dropColumn(['horas_presenciales_requeridas', 'horas_autonomas_requeridas']);
        });
    }
};
