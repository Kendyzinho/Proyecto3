<?php

namespace Tests\Feature;

use App\Models\Estudiante;
use App\Models\Habilitacion;
use App\Models\HistorialPractica;
use App\Models\Periodo;
use App\Models\Practica;
use App\Models\TipoPractica;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Tests\Concerns\BaseDeDatosAislada;
use Tests\TestCase;

class EstadisticasAcreditacionTest extends TestCase
{
    use BaseDeDatosAislada;

    public function test_indicadores_y_exportacion_respetan_el_periodo_elegido(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14));
        $this->seed(CatalogoSeeder::class);
        $coordinadora = User::factory()->create(['rol' => 'coordinadora']);
        $tipo = TipoPractica::where('nombre', 'Laboral I')->firstOrFail();
        $periodos = Periodo::orderBy('semestre')->get();

        foreach ($periodos as $periodo) {
            $usuario = User::factory()->create(['rol' => null]);
            $estudiante = Estudiante::create(['user_id' => $usuario->id, 'anio_ingreso' => 2024]);
            $habilitacion = Habilitacion::create([
                'estudiante_id' => $estudiante->id, 'tipo_practica_id' => $tipo->id,
                'periodo_id' => $periodo->id, 'cumple_prerrequisito' => true, 'horas_requeridas' => 64,
            ]);
            $practica = Practica::create([
                'habilitacion_id' => $habilitacion->id, 'origen' => 'asignacion', 'modalidad' => 'presencial',
            ]);
            HistorialPractica::create([
                'practica_id' => $practica->id, 'user_id' => $coordinadora->id,
                'fecha_hora' => now(), 'estado_nuevo' => 'en_curso',
            ]);
        }

        $this->actingAs($coordinadora)
            ->getJson('/api/coordinacion/estadisticas-acreditacion/periodos')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('periodo_sugerido_id', $periodos->last()->id);

        $this->getJson('/api/coordinacion/estadisticas-acreditacion?periodo_id='.$periodos->first()->id)
            ->assertOk()->assertJsonPath('data.resumen.practicas_formalizadas', 1)
            ->assertJsonPath('data.modalidades.0.cantidad', 1);
        $this->getJson('/api/coordinacion/estadisticas-acreditacion?periodo_id='.$periodos->last()->id)
            ->assertOk()->assertJsonPath('data.resumen.practicas_formalizadas', 1);

        $this->get('/api/coordinacion/estadisticas-acreditacion/exportar?periodo_id='.$periodos->first()->id)
            ->assertOk()->assertDownload('metricas-acreditacion-2026-1.xlsx');
    }

    public function test_solo_jefatura_y_coordinacion_pueden_consultar_indicadores(): void
    {
        $this->getJson('/api/coordinacion/estadisticas-acreditacion/periodos')->assertUnauthorized();
        $secretaria = User::factory()->create(['rol' => 'secretaria']);
        $this->actingAs($secretaria)->getJson('/api/coordinacion/estadisticas-acreditacion/periodos')->assertForbidden();
    }
}
