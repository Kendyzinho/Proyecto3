<?php

namespace Tests\Feature;

use App\Models\Acta;
use App\Models\Dictamen;
use App\Models\Practica;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\Hu23ActasDemoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BaseDeDatosAislada;
use Tests\TestCase;

// HU-23: visación en lote con la clave del Jefe de Carrera
class ActaTest extends TestCase
{
    use BaseDeDatosAislada;

    private User $jefe;

    private User $coordinadora;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->seed([CatalogoSeeder::class, UsuarioSeeder::class, DemoSeeder::class]);
        $this->jefe = User::where('rol', 'jefe')->firstOrFail();
        $this->coordinadora = User::where('rol', 'coordinadora')->firstOrFail();
        $this->actingAs($this->jefe);
        // Sin firma no se puede visar
        Storage::put("firmas/{$this->jefe->id}.png", UploadedFile::fake()->image('firma.png', 300, 100)->get());
    }

    private function dictamen(string $estudiante, string $resultado = 'aprobado', ?string $motivo = null): Dictamen
    {
        $practica = Practica::whereHas('habilitacion.estudiante.usuario', fn ($q) => $q->where('name', $estudiante))->firstOrFail();

        return Dictamen::create([
            'practica_id' => $practica->id, 'coordinadora_id' => $this->coordinadora->id,
            'resultado' => $resultado, 'motivo' => $motivo, 'fecha' => now(),
        ]);
    }

    private function visar(array $dictamenes, string $clave = 'password')
    {
        return $this->postJson('/api/actas', [
            'dictamenes' => array_map(fn (Dictamen $d) => $d->id, $dictamenes),
            'password' => $clave,
        ]);
    }

    public function test_con_la_clave_incorrecta_no_se_visan_las_actas(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');

        $this->visar([$camila], 'incorrecta')->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('actas', 0);
        $this->assertNull($camila->fresh()->acta_id);
    }

    public function test_sin_firma_no_se_visan_las_actas(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        Storage::delete("firmas/{$this->jefe->id}.png");

        $this->visar([$camila])->assertUnprocessable()
            ->assertJsonPath('errors.firma.0', 'Sube tu firma con el botón Mi firma antes de visar.');

        $this->assertDatabaseCount('actas', 0);
        $this->assertNull($camila->fresh()->acta_id);
    }

    public function test_visa_varios_dictamenes_en_una_sola_acta(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $antonia = $this->dictamen('Antonia Vega Muñoz', 'reprobado', 'No completó las horas.');
        $this->getJson('/api/actas/pendientes')->assertOk()->assertJsonCount(2, 'data');

        $acta = $this->visar([$camila, $antonia])->assertCreated()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.aprobados', 1)
            ->assertJsonPath('data.reprobados', 1)
            ->json('data.id');

        $this->assertSame($acta, $camila->fresh()->acta_id);
        $this->assertSame($acta, $antonia->fresh()->acta_id);
        $this->getJson('/api/actas/pendientes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/actas')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_si_un_dictamen_ya_fue_visado_no_se_visa_ninguno_del_lote(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $antonia = $this->dictamen('Antonia Vega Muñoz');
        $this->visar([$camila])->assertCreated();

        $this->visar([$camila, $antonia])->assertUnprocessable()->assertJsonValidationErrors('dictamenes');

        $this->assertDatabaseCount('actas', 1);
        $this->assertNull($antonia->fresh()->acta_id);
    }

    public function test_si_una_practica_tiene_dos_dictamenes_solo_se_visa_el_ultimo(): void
    {
        $anterior = $this->dictamen('Camila Rojas Pizarro', 'reprobado', 'Faltaban horas.');
        $ultimo = $this->dictamen('Camila Rojas Pizarro');

        $this->getJson('/api/actas/pendientes')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ultimo->id);
        $this->visar([$anterior])->assertUnprocessable()->assertJsonValidationErrors('dictamenes');
    }

    public function test_el_acta_queda_con_su_pdf_para_descargar(): void
    {
        $id = $this->visar([$this->dictamen('Camila Rojas Pizarro')])->assertCreated()->json('data.id');

        $ruta = Acta::findOrFail($id)->archivo_pdf;
        Storage::assertExists($ruta);
        $this->assertStringStartsWith('%PDF', Storage::get($ruta));
        $this->get("/api/actas/{$id}/pdf")->assertOk()->assertDownload("acta_{$id}.pdf");
    }

    public function test_si_no_se_puede_guardar_el_pdf_no_queda_nada_visado(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        Storage::shouldReceive('exists')->andReturnTrue();
        Storage::shouldReceive('get')->andReturnNull();
        Storage::shouldReceive('put')->once()->andReturnFalse();

        $this->visar([$camila])->assertServerError();

        $this->assertDatabaseCount('actas', 0);
        $this->assertNull($camila->fresh()->acta_id);
    }

    public function test_exporta_una_fila_por_estudiante_para_registraduria(): void
    {
        $this->travelTo('2026-12-10 10:00');
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $antonia = $this->dictamen('Antonia Vega Muñoz', 'reprobado', 'No completó las horas.');
        $this->dictamen('Pedro Lagos Rivas'); // no se visa: no debe aparecer
        $id = $this->visar([$camila, $antonia])->assertCreated()->json('data.id');

        $respuesta = $this->get("/api/actas/{$id}/planilla")->assertOk()->assertDownload("acta_{$id}.xlsx");

        $lector = new Reader;
        $lector->open($respuesta->baseResponse->getFile()->getPathname());
        $filas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = $fila->toArray();
            }
        }
        $lector->close();

        $this->assertSame([
            ['N° acta', 'Fecha de visación', 'Período', 'RUT', 'Estudiante', 'Práctica', 'Centro', 'Resultado', 'Fecha del dictamen'],
            [$id, '10-12-2026', '2º semestre 2026', '21.502.611-6', 'Antonia Vega Muñoz', 'Laboral II', 'Productora Norte Visual', 'Reprobado', '10-12-2026'],
            [$id, '10-12-2026', '2º semestre 2026', '21.334.120-0', 'Camila Rojas Pizarro', 'Laboral I', 'Municipalidad de Arica', 'Aprobado', '10-12-2026'],
        ], $filas);
    }

    public function test_el_seeder_de_prueba_vuelve_a_dejar_sus_casos_por_visar(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $ajena = $this->visar([$camila])->assertCreated()->json('data.id');
        $this->seed(Hu23ActasDemoSeeder::class);

        $pendientes = $this->getJson('/api/actas/pendientes')->assertOk()->assertJsonCount(6, 'data')->json('data');
        $this->assertCount(4, array_filter($pendientes, fn (array $fila) => $fila['resultado'] === 'aprobado'));
        $demo = $this->visar(Dictamen::findMany(array_column($pendientes, 'id'))->all())->assertCreated()->json('data.id');
        $pdf = Acta::findOrFail($demo)->archivo_pdf;

        $this->seed(Hu23ActasDemoSeeder::class);

        $this->getJson('/api/actas/pendientes')->assertOk()->assertJsonCount(6, 'data');
        $this->assertDatabaseMissing('actas', ['id' => $demo]);
        Storage::assertMissing($pdf);
        // El acta de otro estudiante no se toca
        $this->assertSame($ajena, $camila->fresh()->acta_id);
        Storage::assertExists(Acta::findOrFail($ajena)->archivo_pdf);
    }

    private function anular(int $acta, string $motivo = 'Se incluyó a un estudiante que no correspondía.', string $clave = 'password')
    {
        return $this->postJson("/api/actas/{$acta}/anular", ['motivo' => $motivo, 'password' => $clave]);
    }

    public function test_anular_un_acta_devuelve_sus_dictamenes_a_por_visar(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $antonia = $this->dictamen('Antonia Vega Muñoz', 'reprobado', 'No completó las horas.');
        $id = $this->visar([$camila, $antonia])->assertCreated()->json('data.id');
        $pdf = Storage::get(Acta::findOrFail($id)->archivo_pdf);

        $this->anular($id, '  Se incluyó a un estudiante que no correspondía.  ')->assertOk()
            ->assertJsonPath('data.anulada_por', $this->jefe->name)
            ->assertJsonPath('data.motivo_anulacion', 'Se incluyó a un estudiante que no correspondía.');

        $this->assertNull($camila->fresh()->acta_id);
        $this->assertNull($antonia->fresh()->acta_id);
        $this->getJson('/api/actas/pendientes')->assertOk()->assertJsonCount(2, 'data');
        // El acta queda en la lista como registro, con su PDF marcado
        $this->getJson('/api/actas')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.anulada_por', $this->jefe->name);
        $this->assertNotSame($pdf, Storage::get(Acta::findOrFail($id)->archivo_pdf));
        $this->get("/api/actas/{$id}/pdf")->assertOk();

        // Se pueden volver a visar en un acta nueva
        $nueva = $this->visar([$camila])->assertCreated()->json('data.id');
        $this->assertNotSame($id, $nueva);
    }

    public function test_sin_motivo_o_con_la_clave_incorrecta_no_se_anula(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $id = $this->visar([$camila])->assertCreated()->json('data.id');

        $this->anular($id, '   ')->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->anular($id, clave: 'incorrecta')->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertFalse(Acta::findOrFail($id)->estaAnulada());
        $this->assertSame($id, $camila->fresh()->acta_id);
    }

    public function test_un_acta_anulada_no_se_vuelve_a_anular_ni_se_exporta(): void
    {
        $id = $this->visar([$this->dictamen('Camila Rojas Pizarro')])->assertCreated()->json('data.id');
        $this->anular($id)->assertOk();

        $this->anular($id)->assertUnprocessable()->assertJsonPath('errors.acta.0', 'Esta acta ya estaba anulada.');
        $this->getJson("/api/actas/{$id}/planilla")->assertUnprocessable()->assertJsonValidationErrors('acta');
    }

    public function test_solo_el_jefe_puede_ver_visar_y_descargar(): void
    {
        $camila = $this->dictamen('Camila Rojas Pizarro');
        $antonia = $this->dictamen('Antonia Vega Muñoz');
        $id = $this->visar([$antonia])->assertCreated()->json('data.id');
        $this->actingAs($this->coordinadora);

        $this->getJson('/api/actas')->assertForbidden();
        $this->getJson('/api/actas/pendientes')->assertForbidden();
        $this->getJson("/api/actas/{$id}/pdf")->assertForbidden();
        $this->getJson("/api/actas/{$id}/planilla")->assertForbidden();
        $this->visar([$camila])->assertForbidden();
        $this->anular($id)->assertForbidden();
        $this->assertNull($camila->fresh()->acta_id);
        $this->assertFalse(Acta::findOrFail($id)->estaAnulada());
    }
}
