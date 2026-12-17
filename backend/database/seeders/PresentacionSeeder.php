<?php

namespace Database\Seeders;

use App\Models\HistorialPractica;
use App\Models\Periodo;
use App\Models\Practica;
use App\Models\RegistroDiario;
use App\Models\User;
use App\Models\VisitaTecnica;
use App\Services\InstrumentoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

// Datos de apoyo para la presentación: completa los flujos que DemoSeeder no cubre.
// Ejecutar después del seed base: php artisan migrate:fresh --seed && php artisan db:seed --class=PresentacionSeeder
class PresentacionSeeder extends Seeder
{
    public function run(): void
    {
        // Los seeders base ya corren con migrate:fresh --seed (DatabaseSeeder).
        $this->call([
            PercepcionCentroSeeder::class,
            Hu17FichaDemoSeeder::class,
            Hu13BitacoraDemoSeeder::class,
            Hu24DashboardDemoSeeder::class,
            Hu23ActasDemoSeeder::class,
        ]);

        $coordinadora = User::where('rol', 'coordinadora')->orderBy('id')->firstOrFail();
        $periodo = Periodo::actual() ?? Periodo::where('anio', 2026)->where('semestre', 2)->firstOrFail();

        // Práctica confirmada de DemoSeeder (Antonia Vega / supervisor con cuenta) para seguimiento.
        // DemoSeeder la crea por asignación, por eso no se filtra por origen.
        $practica = Practica::query()
            ->whereHas('habilitacion.estudiante.usuario', fn ($q) => $q->where('email', 'antonia.vega@alumnos.uta.cl'))
            ->whereHas('habilitacion', fn ($q) => $q->where('periodo_id', $periodo->id))
            ->first();

        if (! $practica) {
            $this->command?->error('No se encontró la práctica de Antonia Vega: corre antes php artisan migrate:fresh --seed.');

            return;
        }

        // Llevarla a en_curso para mostrar bitácora/visita/informe en una práctica real del flujo.
        $estadoActual = $practica->historiales()->orderByDesc('fecha_hora')->orderByDesc('id')->value('estado_nuevo');
        if ($estadoActual === 'confirmada') {
            HistorialPractica::create([
                'practica_id' => $practica->id,
                'user_id' => $coordinadora->id,
                // Después del 'confirmada' que deja DemoSeeder, para que quede como estado actual.
                'fecha_hora' => now(),
                'estado_nuevo' => 'en_curso',
            ]);
        }

        $inicio = CarbonImmutable::parse($practica->fecha_inicio)->startOfWeek(CarbonImmutable::MONDAY);
        $dias = [];
        for ($f = $inicio; $f->lessThanOrEqualTo(CarbonImmutable::today()) && count($dias) < 6; $f = $f->addDay()) {
            if ($f->isWeekday()) {
                $dias[] = $f;
            }
        }
        foreach ($dias as $i => $fecha) {
            RegistroDiario::query()->updateOrCreate(
                ['practica_id' => $practica->id, 'fecha' => $fecha->toDateString()],
                [
                    'hora_entrada' => '09:00',
                    'hora_salida' => $i === 5 ? '11:00' : '13:00',
                    'actividades' => 'Avance de piezas gráficas y apoyo al equipo del centro (registro demo).',
                    'validacion' => $i < 4 ? 'confirmado' : null,
                    'justificacion' => null,
                    'fecha_justificacion' => null,
                    'recuperacion_programada' => null,
                ],
            );
        }

        // Visita técnica agendada sobre la práctica en curso.
        $visita = VisitaTecnica::query()->firstOrCreate(
            [
                'coordinadora_id' => $coordinadora->id,
                'fecha_hora' => CarbonImmutable::today()->subDays(3)->setTime(11, 0)->toDateTimeString(),
                'modalidad' => 'virtual',
            ],
            ['cancelada' => false]
        );
        $visita->practicas()->syncWithoutDetaching([$practica->id]);

        // Informe confidencial solicitado al supervisor (cuenta sparedes@example.test / password).
        // Se crea la respuesta en borrador igual que HU-19, pero sin enviar el correo de aviso.
        $instrumentos = app(InstrumentoService::class);
        $plantilla = $instrumentos->plantillaVigente('informe', $practica->habilitacion->tipo_practica_id);
        if ($plantilla && ! $instrumentos->respuestaDe($practica->id, 'informe')) {
            $instrumentos->crearRespuesta($practica->id, $plantilla);
        }

        $this->command?->info('Demo de presentación lista (clave general: password | demos HU: DemoHU2026!).');
        $this->command?->line('');
        $this->command?->line('FLUJO 1 - Solicitud profesional -> revisión -> documentos');
        $this->command?->line('  1) Estudiante: Martín López  (martin.lopez@alumnos.uta.cl / password) -> corrige y reenvía su solicitud devuelta.');
        $this->command?->line('     (alternativa) Matías Herrera (estudiante@alumnos.uta.cl / password) -> crea una solicitud nueva.');
        $this->command?->line('  2) Coordinadora (coordinadora@uta.cl / password) -> "Solicitudes de práctica": revisa/aprueba (2 por revisar, 1 devuelta).');
        $this->command?->line('  3) Secretaria (secretaria@uta.cl / password) -> "Documentos": genera/descarga/envía documentos.');
        $this->command?->line('');
        $this->command?->line('FLUJO 2 - Asignación laboral + centros');
        $this->command?->line('  1) Coordinadora (coordinadora@uta.cl / password) -> "Asignación de prácticas": asigna a Fernanda Quispe / Javier Mamani (Laboral I, con áreas y cupos).');
        $this->command?->line('  2) Coordinadora/Secretaria -> "Centros de práctica": revisa centros, cupos y supervisores.');
        $this->command?->line('');
        $this->command?->line('FLUJO 3 - Seguimiento de práctica en curso');
        $this->command?->line('  1) Estudiante: Lucas Pérez (demo.hu13@alumnos.uta.cl / DemoHU2026!) -> "Bitácora": registra jornada.');
        $this->command?->line('  2) Supervisor: Sergio Paredes (sparedes@example.test / password) -> "Asistencia semanal" / "Informe confidencial" (solicitado) / "Alertas".');
        $this->command?->line('  3) Coordinadora (coordinadora@uta.cl / password) -> "Visitas técnicas" + pauta, "Ficha estudiante" (Valentina Soto, valentina.soto.riquelme@alumnos.uta.cl), "Alertas".');
        $this->command?->line('');
        $this->command?->line('FLUJO 4 - Cierre y acreditación');
        $this->command?->line('  1) Coordinadora (coordinadora@uta.cl / password) -> "Dictamen final".');
        $this->command?->line('  2) Jefe de Carrera (jefe@uta.cl / password) -> "Visación y actas" (6 dictámenes por visar).');
        $this->command?->line('  3) Coordinadora/Jefe -> "Estadísticas de acreditación" e "Informe cualitativo" (filtros/exportación).');
    }
}
