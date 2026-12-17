<?php

namespace Tests\Feature;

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

    private function enviarInforme(Practica $practica, string $comentario, int $nota = 4): void
    {
        $plantillaId = Item::where('clave', 'comentario')->whereHas('plantilla', fn ($q) => $q->where('instrumento', 'informe')->where('tipo_practica_id', $practica->habilitacion->tipo_practica_id))->value('plantilla_id');
        $respuesta = RespuestaInstrumento::create(['plantilla_id' => $plantillaId, 'practica_id' => $practica->id, 'fecha_envio' => now()]);
        $itemComentario = Item::where('plantilla_id', $plantillaId)->where('clave', 'comentario')->firstOrFail();
        $respuesta->detalles()->create(['item_id' => $itemComentario->id, 'texto' => $comentario]);

        $itemEscala = Item::where('plantilla_id', $plantillaId)->where('clave', 't01')->firstOrFail();
        $opcion = $itemEscala->opciones()->where('valor_numerico', $nota)->firstOrFail();
        $respuesta->detalles()->create(['item_id' => $itemEscala->id, 'opcion_id' => $opcion->id]);
    }

    private function enviarPercepcion(Practica $practica, string $reflexion): void
    {
        $plantillaId = Item::where('clave', 'reflexion_practica')->whereHas('plantilla', fn ($q) => $q->where('instrumento', 'encuesta'))->value('plantilla_id');
        $respuesta = RespuestaInstrumento::create(['plantilla_id' => $plantillaId, 'practica_id' => $practica->id, 'fecha_envio' => now()]);
        $item = Item::where('plantilla_id', $plantillaId)->where('clave', 'reflexion_practica')->firstOrFail();
        $respuesta->detalles()->create(['item_id' => $item->id, 'texto' => $reflexion]);
    }

    public function test_lista_respuestas_con_estadisticas_y_filtra_por_nota_fuente_y_centro(): void
    {
        $antonia = $this->practica('Antonia Vega Muñoz');
        $pedro = $this->practica('Pedro Lagos Rivas');
        $this->enviarInforme($antonia, 'Demostró gran autonomía en el equipo.', 4);
        $this->enviarPercepcion($pedro, 'Aprendí a comunicarme mejor con clientes.');

        $todos = $this->getJson('/api/coordinacion/informe-cualitativo')->assertOk();
        $todos->assertJsonPath('filtros.nota', null);
        $this->assertCount(3, $todos->json('data'));
        $this->assertSame(3, $todos->json('resumen.total'));
        $this->assertSame(1, $todos->json('resumen.con_nota'));
        $this->assertSame(4, $todos->json('resumen.promedio'));
        $this->assertNotEmpty($todos->json('resumen.por_centro'));

        $soloNota4 = $this->getJson('/api/coordinacion/informe-cualitativo?nota=4')->assertOk();
        $this->assertCount(1, $soloNota4->json('data'));
        $this->assertSame(4, $soloNota4->json('data.0.nota'));
        $this->assertSame('Informe confidencial', $soloNota4->json('data.0.fuente'));

        $soloEncuesta = $this->getJson('/api/coordinacion/informe-cualitativo?fuente=encuesta')->assertOk();
        $this->assertCount(1, $soloEncuesta->json('data'));
        $this->assertSame('Percepción del centro', $soloEncuesta->json('data.0.fuente'));
        $this->assertStringContainsString('Aprendí', $soloEncuesta->json('data.0.respuesta'));

        $centroId = $antonia->supervisor->centro_id;
        $porCentro = $this->getJson('/api/coordinacion/informe-cualitativo?centro_id='.$centroId)->assertOk();
        $this->assertTrue(collect($porCentro->json('data'))->every(fn ($f) => $f['centro_id'] === $centroId));
    }

    public function test_exporta_el_informe_cualitativo_filtrado(): void
    {
        $antonia = $this->practica('Antonia Vega Muñoz');
        $this->enviarInforme($antonia, 'Buen desempeño profesional.', 5);

        $respuesta = $this->get('/api/coordinacion/informe-cualitativo/exportar?nota=5');
        $respuesta->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $respuesta->headers->get('content-type'));
        $this->assertStringContainsString('informe_cualitativo_', (string) $respuesta->headers->get('content-disposition'));
    }

    public function test_valida_filtros(): void
    {
        $this->getJson('/api/coordinacion/informe-cualitativo?nota=9')->assertUnprocessable();
        $this->getJson('/api/coordinacion/informe-cualitativo?fuente=otra')->assertUnprocessable();
    }

    public function test_roles_no_autorizados_no_acceden(): void
    {
        $estudiante = User::where('email', 'antonia.vega@alumnos.uta.cl')->firstOrFail();
        $this->actingAs($estudiante);
        $this->getJson('/api/coordinacion/informe-cualitativo')->assertForbidden();
    }
}
