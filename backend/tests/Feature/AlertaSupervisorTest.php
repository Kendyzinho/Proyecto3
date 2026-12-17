<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Practica;
use App\Models\Supervisor;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\CentrosDemoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BaseDeDatosAislada;
use Tests\TestCase;

// El supervisor(a) genera una alerta sobre su estudiante y la ven Coordinación y Jefatura
class AlertaSupervisorTest extends TestCase
{
    use BaseDeDatosAislada;

    private Practica $practica;

    private User $sergio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Mail::fake();
        Queue::fake();
        $this->seed([CatalogoSeeder::class, CentrosDemoSeeder::class, UsuarioSeeder::class, DemoSeeder::class]);

        $supervisor = Supervisor::where('nombre', 'Sergio Paredes')->firstOrFail();
        $this->sergio = $supervisor->usuario;
        $this->practica = Practica::whereHas('habilitacion.estudiante.usuario', fn ($q) => $q->where('name', 'Diego Choque Vargas'))->firstOrFail();
        $this->practica->update(['supervisor_id' => $supervisor->id]);
    }

    private function usuario(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function generar(array $datos = [])
    {
        return $this->actingAs($this->sergio)->postJson('/api/supervisor/alertas', $datos + [
            'practica_id' => $this->practica->id,
            'motivo' => 'conducta',
            'descripcion' => 'Llegó tarde tres veces y no avisó.',
        ]);
    }

    private function notificaciones(User $usuario): array
    {
        return $this->actingAs($usuario)->getJson('/api/notificaciones')->assertOk()->json('data');
    }

    public function test_el_supervisor_genera_una_alerta_y_la_ven_coordinacion_y_jefatura(): void
    {
        $this->generar()->assertCreated()->assertJsonPath('message', 'Alerta enviada a Coordinación y Jefatura.');

        foreach (['coordinadora@uta.cl', 'jefe@uta.cl'] as $email) {
            $linea = collect($this->notificaciones($this->usuario($email)))->firstWhere('practica_id', $this->practica->id);
            $this->assertSame('supervisor', $linea['tipo']);
            $this->assertSame('conducta', $linea['motivo']);

            $this->getJson("/api/coordinacion/practicas/{$this->practica->id}/alertas")->assertOk()
                ->assertJsonPath('data.pendientes.0.tipo', 'supervisor')
                ->assertJsonPath('data.pendientes.0.descripcion', 'Llegó tarde tres veces y no avisó.')
                ->assertJsonPath('data.pendientes.0.reportada_por', $this->sergio->name);
        }
    }

    public function test_no_la_ven_el_estudiante_la_secretaria_ni_el_supervisor_en_su_campana(): void
    {
        $this->generar()->assertCreated();
        $estudiante = $this->practica->habilitacion->estudiante->usuario;

        $this->assertSame([], $this->notificaciones($estudiante));
        $this->assertSame([], $this->notificaciones($this->sergio));
        $this->actingAs($this->usuario('secretaria@uta.cl'))
            ->getJson("/api/coordinacion/practicas/{$this->practica->id}/alertas")->assertOk()
            ->assertJsonPath('data.pendientes', []);
    }

    public function test_pide_motivo_de_la_lista_y_descripcion(): void
    {
        $this->generar(['motivo' => '', 'descripcion' => '   '])->assertUnprocessable()
            ->assertJsonPath('errors.motivo.0', 'Elige el motivo de la alerta.')
            ->assertJsonPath('errors.descripcion.0', 'Describe lo que pasó.');
        $this->generar(['motivo' => 'inventado'])->assertUnprocessable()->assertJsonValidationErrors('motivo');

        $this->assertDatabaseCount('alertas', 0);
    }

    public function test_solo_genera_alertas_de_sus_propias_practicas(): void
    {
        $this->practica->update(['supervisor_id' => Supervisor::where('nombre', 'Paula Contreras')->value('id')]);

        $this->generar()->assertNotFound();
        $this->actingAs($this->usuario('coordinadora@uta.cl'))->postJson('/api/supervisor/alertas', [])->assertForbidden();

        $this->assertDatabaseCount('alertas', 0);
    }

    public function test_ve_sus_estudiantes_y_si_ya_revisaron_sus_alertas(): void
    {
        $this->generar()->assertCreated();
        $alerta = Alerta::firstOrFail();

        $datos = $this->actingAs($this->sergio)->getJson('/api/supervisor/alertas')->assertOk()->json('data');
        $this->assertContains($this->practica->id, array_column($datos['practicas'], 'id'));
        $this->assertSame('Diego Choque Vargas', $datos['enviadas'][0]['estudiante']);
        $this->assertNull($datos['enviadas'][0]['fecha_atencion']);

        $this->actingAs($this->usuario('coordinadora@uta.cl'))
            ->postJson("/api/coordinacion/alertas/{$alerta->id}/atender", ['nota' => 'Se conversó con el estudiante.'])->assertOk();

        $enviada = $this->actingAs($this->sergio)->getJson('/api/supervisor/alertas')->assertOk()->json('data.enviadas.0');
        $this->assertNotNull($enviada['fecha_atencion']);
        // La nota de Coordinación es interna
        $this->assertArrayNotHasKey('nota', $enviada);
    }

    public function test_la_revision_de_la_manana_no_la_cierra(): void
    {
        $this->generar()->assertCreated();

        $this->artisan('alertas:generar')->assertSuccessful();

        $this->assertNull(Alerta::where('tipo', 'supervisor')->firstOrFail()->fecha_resolucion);
    }
}
