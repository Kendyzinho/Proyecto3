<?php

namespace Tests\Feature;

use App\Models\{User, Estudiante, Habilitacion, Practica, TipoPractica, Periodo, PlantillaInstrumento, RespuestaInstrumento};
use Database\Seeders\CatalogoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DictamenTest extends TestCase
{
    private Practica $practica;
    private User $coordinadora;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection();
        if (!app()->environment('testing') || app()->configurationIsCached() || $db->getDatabaseName() !== 'practicas_test'
            || $db->selectOne('SELECT DATABASE() AS nombre')->nombre !== 'practicas_test') {
            throw new \LogicException('Solo se permite practicas_test.');
        }
        $db->beginTransaction();
        $this->beforeApplicationDestroyed(fn () => $db->rollBack());
        $this->seed(CatalogoSeeder::class);
        $this->coordinadora = User::factory()->create(['rol' => 'coordinadora']);
        $usuario = User::factory()->create(['rol' => null]);
        $estudiante = Estudiante::create(['user_id' => $usuario->id, 'anio_ingreso' => 2024]);
        $habilitacion = Habilitacion::create(['estudiante_id' => $estudiante->id,
            'tipo_practica_id' => TipoPractica::firstOrFail()->id, 'periodo_id' => Periodo::firstOrFail()->id,
            'horas_requeridas' => 64, 'cumple_prerrequisito' => true]);
        $this->practica = Practica::create(['habilitacion_id' => $habilitacion->id, 'origen' => 'asignacion', 'modalidad' => 'presencial']);
    }

    public function test_solo_coordinadora_accede_y_emite(): void
    {
        $url = '/api/coordinacion/dictamenes/'.$this->practica->id;
        $this->getJson($url)->assertUnauthorized();
        foreach (['secretaria', 'jefe', 'supervisor', null] as $rol) {
            $this->actingAs(User::factory()->create(['rol' => $rol]));
            $this->getJson('/api/coordinacion/dictamenes')->assertForbidden();
            $this->getJson($url)->assertForbidden();
            $this->postJson($url, ['resultado' => 'aprobado', 'motivo' => 'Evaluación', 'confirmado' => true])->assertForbidden();
        }
    }

    public function test_resumen_con_y_sin_antecedentes(): void
    {
        $this->actingAs($this->coordinadora);
        $url = '/api/coordinacion/dictamenes/'.$this->practica->id;
        $this->getJson('/api/coordinacion/dictamenes')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.informe', null)->assertJsonPath('data.portafolio', null)
            ->assertJsonPath('data.bitacora.horas_confirmadas', 0)->assertJsonPath('data.dictamen', null);
        $this->practica->registrosDiarios()->create(['fecha' => '2026-12-01', 'hora_entrada' => '09:00', 'hora_salida' => '13:00', 'validacion' => 'confirmado', 'actividades' => 'Diseño']);
        $this->practica->documentos()->create(['tipo' => 'portafolio', 'user_id' => $this->coordinadora->id, 'archivo_o_url' => 'https://example.org/portfolio', 'fecha' => now()]);
        $plantilla = PlantillaInstrumento::create(['instrumento' => 'informe', 'tipo_practica_id' => null, 'vigente_desde' => '2026-01-01']);
        $respuesta = RespuestaInstrumento::create(['plantilla_id' => $plantilla->id, 'practica_id' => $this->practica->id]);
        $item = \App\Models\Item::create(['plantilla_id' => $plantilla->id, 'clave' => 'comentario', 'enunciado' => 'Evaluación del tutor', 'tipo_respuesta' => 'texto', 'obligatorio' => true, 'seccion' => 'cierre', 'orden' => 1]);
        $respuesta->detalles()->create(['item_id' => $item->id, 'texto' => 'Buen desempeño.']);
        $this->getJson($url)->assertJsonPath('data.informe', null);
        $respuesta->update(['fecha_envio' => now()]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.bitacora.horas_confirmadas', 4)
            ->assertJsonPath('data.bitacora.horas_requeridas', 64)->assertJsonPath('data.portafolio', 'https://example.org/portfolio')
            ->assertJsonPath('data.informe.plantilla_id', $plantilla->id)
            ->assertJsonPath('data.informe.respuestas.0.texto', 'Buen desempeño.');
    }

    public function test_fundamento_confirmacion_persistencia_y_duplicados_sin_finalizar(): void
    {
        $this->actingAs($this->coordinadora);
        $url = '/api/coordinacion/dictamenes/'.$this->practica->id;
        foreach (['aprobado', 'reprobado'] as $resultado) {
            $this->postJson($url, ['resultado' => $resultado, 'motivo' => ' ', 'confirmado' => true])->assertUnprocessable();
        }
        $this->postJson($url, ['resultado' => 'aprobado', 'motivo' => 'Fundamento'])->assertUnprocessable();
        $this->postJson($url, ['resultado' => 'otro', 'motivo' => 'Fundamento', 'confirmado' => true])->assertUnprocessable();
        $datos = ['resultado' => 'aprobado', 'motivo' => 'Revisión académica completada.', 'confirmado' => true];
        $this->postJson($url, $datos)->assertCreated()->assertJsonPath('data.coordinadora_id', $this->coordinadora->id);
        $this->postJson($url, [...$datos, 'resultado' => 'reprobado'])->assertConflict();
        $this->assertSame(1, $this->practica->dictamenes()->count());
        $this->getJson($url)->assertJsonPath('data.dictamen.resultado', 'aprobado')->assertJsonPath('data.dictamen.motivo', $datos['motivo']);
        $this->assertSame(0, $this->practica->historiales()->count());
        $this->assertNull($this->practica->dictamenes()->first()->acta_id);
        $this->getJson('/api/coordinacion/practicas/'.$this->practica->id.'/ficha')->assertOk()
            ->assertJsonPath('data.evaluacion.resultado', 'aprobado');
    }

    public function test_registra_desaprobacion(): void
    {
        $this->actingAs($this->coordinadora)->postJson('/api/coordinacion/dictamenes/'.$this->practica->id,
            ['resultado' => 'reprobado', 'motivo' => 'Fundamentación académica.', 'confirmado' => true])
            ->assertCreated()->assertJsonPath('data.resultado', 'reprobado');
    }
}
