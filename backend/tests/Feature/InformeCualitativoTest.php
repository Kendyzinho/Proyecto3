<?php

namespace Tests\Feature;

use App\Models\HistorialPractica;
use App\Models\Item;
use App\Models\Practica;
use App\Models\RespuestaInstrumento;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\CentrosDemoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\InstrumentoSeeder;
use Database\Seeders\PercepcionCentroSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BaseDeDatosAislada;
use Tests\TestCase;

class InformeCualitativoTest extends TestCase
{
    use BaseDeDatosAislada;

    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
        $this->seed([CatalogoSeeder::class, CentrosDemoSeeder::class, UsuarioSeeder::class, DemoSeeder::class, InstrumentoSeeder::class, PercepcionCentroSeeder::class]);
        $this->jefe = User::where('email', 'jefe@uta.cl')->firstOrFail();
        $this->actingAs($this->jefe);
    }

    private function practica(string $estudiante): Practica
    {
        return Practica::whereHas('habilitacion.estudiante.usuario', fn ($q) => $q->where('name', $estudiante))->firstOrFail();
    }

    private function enviarInforme(Practica $practica, string $comentario): void
    {
        $plantillaId = Item::where('clave', 'comentario')->whereHas('plantilla', fn ($q) => $q->where('instrumento', 'informe')->where('tipo_practica_id', $practica->habilitacion->tipo_practica_id))->value('plantilla_id');
        $respuesta = RespuestaInstrumento::create(['plantilla_id' => $plantillaId, 'practica_id' => $practica->id, 'fecha_envio' => now()]);
        $itemComentario = Item::where('plantilla_id', $plantillaId)->where('clave', 'comentario')->firstOrFail();
        $respuesta->detalles()->create(['item_id' => $itemComentario->id, 'texto' => $comentario]);

        $itemEscala = Item::where('plantilla_id', $plantillaId)->where('clave', 't01')->firstOrFail();
        $opcion = $itemEscala->opciones()->where('valor_numerico', 4)->firstOrFail();
        $respuesta->detalles()->create(['item_id' => $itemEscala->id, 'opcion_id' => $opcion->id]);
    }

    private function enviarPercepcion(Practica $practica, string $reflexion): void
    {
        $plantillaId = Item::where('clave', 'reflexion_practica')->whereHas('plantilla', fn ($q) => $q->where('instrumento', 'encuesta'))->value('plantilla_id');
        $respuesta = RespuestaInstrumento::create(['plantilla_id' => $plantillaId, 'practica_id' => $practica->id, 'fecha_envio' => now()]);
        $item = Item::where('plantilla_id', $plantillaId)->where('clave', 'reflexion_practica')->firstOrFail();
        $respuesta->detalles()->create(['item_id' => $item->id, 'texto' => $reflexion]);
    }

    public function test_lista_comentarios_y_filtra_por_tipo_de_apreciacion(): void
    {
        $antonia = $this->practica('Antonia Vega Muñoz');
        $pedro = $this->practica('Pedro Lagos Rivas');
        $this->enviarInforme($antonia, 'Demostró gran autonomía en el equipo.');
        $this->enviarPercepcion($pedro, 'Aprendí a comunicarme mejor con clientes.');

        $todos = $this->getJson('/api/coordinacion/informe-cualitativo')->assertOk();
        $todos->assertJsonPath('filtros.tipo_apreciacion', null);
        $this->assertCount(3, $todos->json('data')); // 2 textos + 1 escala clasificada

        $observaciones = $this->getJson('/api/coordinacion/informe-cualitativo?tipo_apreciacion=observacion')->assertOk();
        $data = $observaciones->json('data');
        $this->assertCount(2, $data);
        $this->assertSame(['observacion', 'observacion'], array_column($data, 'tipo_apreciacion'));
        $this->assertTrue(collect($data)->contains(fn ($fila) => $fila['respuesta'] === 'Demostró gran autonomía en el equipo.' && $fila['fuente'] === 'Informe confidencial'));
        $this->assertTrue(collect($data)->contains(fn ($fila) => $fila['respuesta'] === 'Aprendí a comunicarme mejor con clientes.' && $fila['fuente'] === 'Percepción del centro'));

        $fortalezas = $this->getJson('/api/coordinacion/informe-cualitativo?tipo_apreciacion=fortaleza')->assertOk();
        $this->assertCount(1, $fortalezas->json('data'));
        $this->assertSame('fortaleza', $fortalezas->json('data.0.tipo_apreciacion'));
    }

    public function test_exporta_el_informe_cualitativo_filtrado(): void
    {
        $antonia = $this->practica('Antonia Vega Muñoz');
        $this->enviarInforme($antonia, 'Buen desempeño profesional.');

        $respuesta = $this->get('/api/coordinacion/informe-cualitativo/exportar?tipo_apreciacion=observacion');
        $respuesta->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $respuesta->headers->get('content-type'));
        $this->assertStringContainsString('informe_cualitativo_', (string) $respuesta->headers->get('content-disposition'));
    }

    public function test_valida_tipo_de_apreciacion(): void
    {
        $this->getJson('/api/coordinacion/informe-cualitativo?tipo_apreciacion=otra')->assertUnprocessable();
    }

    public function test_roles_no_autorizados_no_acceden(): void
    {
        $estudiante = User::where('email', 'antonia.vega@alumnos.uta.cl')->firstOrFail();
        $this->actingAs($estudiante);
        $this->getJson('/api/coordinacion/informe-cualitativo')->assertForbidden();
    }
}
