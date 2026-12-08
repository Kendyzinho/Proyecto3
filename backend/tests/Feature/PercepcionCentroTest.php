<?php

namespace Tests\Feature;

use App\Models\{CentroPractica, Estudiante, Habilitacion, HistorialPractica, Periodo, Practica, Supervisor, TipoPractica, User};
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\PercepcionCentroSeeder;
use Tests\Concerns\BaseDeDatosAislada;
use Tests\TestCase;

class PercepcionCentroTest extends TestCase
{
    use BaseDeDatosAislada;

    public function test_estudiante_consulta_guarda_y_actualiza_su_encuesta_completa(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8));
        $this->seed(CatalogoSeeder::class);
        $legacyPlantillaId = \Illuminate\Support\Facades\DB::table('plantillas_instrumento')->insertGetId([
            'tipo_practica_id' => null, 'instrumento' => 'encuesta', 'vigente_desde' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $legacyItemId = \Illuminate\Support\Facades\DB::table('items')->insertGetId([
            'plantilla_id' => $legacyPlantillaId, 'clave' => 'clima_laboral', 'enunciado' => 'Clima laboral histórico',
            'tipo_respuesta' => 'escala', 'obligatorio' => true, 'orden' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $legacyOpcionId = \Illuminate\Support\Facades\DB::table('opciones')->insertGetId([
            'item_id' => $legacyItemId, 'orden' => 4, 'etiqueta' => '4', 'valor_numerico' => 4, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->seed(PercepcionCentroSeeder::class);
        $plantilla = \Illuminate\Support\Facades\DB::table('plantillas_instrumento')->where('instrumento', 'encuesta')->where('vigente_desde', '2026-12-08')->first();
        $this->assertNotNull($plantilla);
        $this->assertSame(17, \Illuminate\Support\Facades\DB::table('items')->where('plantilla_id', $plantilla->id)->count());

        $alumno = User::factory()->create(['rol' => null]);
        $estudiante = Estudiante::create(['user_id' => $alumno->id, 'anio_ingreso' => 2024]);
        $habilitacion = Habilitacion::create(['estudiante_id' => $estudiante->id, 'tipo_practica_id' => TipoPractica::firstOrFail()->id,
            'periodo_id' => Periodo::actual()->id, 'cumple_prerrequisito' => true, 'horas_requeridas' => 64]);
        $centro = CentroPractica::create(['nombre' => 'Centro prueba', 'razon_social' => 'Centro prueba', 'es_interno' => true, 'fecha_alta' => '2025-01-01']);
        $supervisor = Supervisor::create(['centro_id' => $centro->id, 'nombre' => 'Supervisora', 'correo' => 'supervisora@example.test', 'fecha_alta' => '2025-01-01']);
        $practica = Practica::create(['habilitacion_id' => $habilitacion->id, 'supervisor_id' => $supervisor->id, 'origen' => 'asignacion', 'modalidad' => 'presencial']);
        HistorialPractica::create(['practica_id' => $practica->id, 'user_id' => User::factory()->create(['rol' => 'coordinadora'])->id,
            'fecha_hora' => now(), 'estado_nuevo' => 'confirmada']);
        $url = "/api/estudiante/practicas/{$practica->id}/percepcion-centro";
        $datos = [
            'satisfaccion_practica' => 4, 'satisfaccion_productos' => 3, 'satisfaccion_trato' => 5,
            'remuneracion' => 'Sí', 'movilizacion' => 'No', 'alimentacion' => 'Sí', 'actividades_ajenas' => 'Sí',
            'detalle_actividades_ajenas' => 'Tareas administrativas.',
            'labores_principales' => ['Diseño gráfico y diagramación', 'Otros (especificar)'],
            'labores_otros_detalle' => 'Apoyo en contenidos.', 'ambiente_laboral' => 5, 'comunicacion_equipo' => 4,
            'valoracion_aportes' => 4, 'aprendizajes' => 5, 'habilidades_tecnicas' => 'Edición audiovisual.',
            'habilidades_interpersonales' => 'Comunicación y colaboración.', 'reflexion_practica' => 'Fue una experiencia valiosa.',
        ];

        $this->getJson('/api/estudiante/percepciones-centro')->assertUnauthorized();
        $this->actingAs($alumno)->getJson('/api/estudiante/percepciones-centro')->assertOk()->assertJsonCount(1, 'data');
        $this->assertFalse($practica->cumpleRequisitoPercepcionParaFinalizar());
        $incompleto = $datos;
        unset($incompleto['habilidades_tecnicas']);
        $this->putJson($url, $incompleto)->assertUnprocessable();
        $sinLabor = $datos;
        $sinLabor['labores_principales'] = [];
        $this->putJson($url, $sinLabor)->assertUnprocessable();
        $opcionInvalida = $datos;
        $opcionInvalida['movilizacion'] = 'A veces';
        $this->putJson($url, $opcionInvalida)->assertUnprocessable();
        $condicional = $datos;
        $condicional['detalle_actividades_ajenas'] = '';
        $this->putJson($url, $condicional)->assertUnprocessable();
        $otro = $datos;
        $otro['labores_otros_detalle'] = '';
        $this->putJson($url, $otro)->assertUnprocessable();

        $respuestaHistoricaId = \Illuminate\Support\Facades\DB::table('respuestas_instrumento')->insertGetId([
            'plantilla_id' => $legacyPlantillaId, 'practica_id' => $practica->id, 'fecha_envio' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('detalles_respuesta')->insert([
            'respuesta_id' => $respuestaHistoricaId, 'item_id' => $legacyItemId, 'opcion_id' => $legacyOpcionId,
            'texto' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->seed(PercepcionCentroSeeder::class); // La segunda ejecución conserva la versión y respuesta anteriores.
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('plantillas_instrumento')->where('instrumento', 'encuesta')->where('vigente_desde', '2026-12-08')->count());
        $this->assertDatabaseHas('plantillas_instrumento', ['id' => $legacyPlantillaId, 'vigente_desde' => '2026-01-01']);
        $this->assertDatabaseHas('respuestas_instrumento', ['id' => $respuestaHistoricaId, 'plantilla_id' => $legacyPlantillaId, 'practica_id' => $practica->id]);
        $this->assertDatabaseHas('detalles_respuesta', ['respuesta_id' => $respuestaHistoricaId, 'item_id' => $legacyItemId, 'opcion_id' => $legacyOpcionId]);
        $this->assertTrue($practica->cumpleRequisitoPercepcionParaFinalizar()); // También se acepta la versión histórica.

        $respuestaApi = $this->putJson($url, $datos)->assertOk();
        foreach ($datos as $clave => $valor) {
            $respuestaApi->assertJsonPath('data.'.$clave, $valor);
        }
        $this->assertTrue($practica->cumpleRequisitoPercepcionParaFinalizar());
        $this->assertDatabaseCount('respuestas_instrumento', 2);
        $this->assertDatabaseCount('detalles_respuesta', 19);

        $actualizada = [...$datos, 'satisfaccion_practica' => 2];
        $this->putJson($url, $actualizada)->assertOk()->assertJsonPath('data.satisfaccion_practica', 2);
        $this->assertDatabaseCount('respuestas_instrumento', 2);
        $this->assertDatabaseCount('detalles_respuesta', 19);
        $this->getJson('/api/estudiante/percepciones-centro')->assertJsonPath('data.0.percepcion.satisfaccion_practica', 2);

        $otroUsuario = User::factory()->create(['rol' => null]);
        Estudiante::create(['user_id' => $otroUsuario->id, 'anio_ingreso' => 2024]);
        $this->actingAs($otroUsuario)->getJson('/api/estudiante/percepciones-centro')->assertJsonCount(0, 'data');
        $this->putJson($url, $datos)->assertNotFound();
        $this->actingAs(User::factory()->create(['rol' => 'secretaria']))
            ->getJson('/api/estudiante/percepciones-centro')->assertForbidden();
    }
}
