<?php

namespace Database\Seeders;

use App\Models\HistorialPractica;
use App\Models\InformeConfidencial;
use App\Models\Periodo;
use App\Models\Practica;
use App\Models\RegistroDiario;
use App\Models\User;
use App\Models\VisitaTecnica;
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
        $practica = Practica::query()
            ->where('origen', 'solicitud')
            ->whereHas('habilitacion.estudiante.usuario', fn ($q) => $q->where('email', 'antonia.vega@alumnos.uta.cl'))
            ->whereHas('habilitacion', fn ($q) => $q->where('periodo_id', $periodo->id))
            ->first();

        if (! $practica) {
            return;
        }

        // Llevarla a en_curso para mostrar bitácora/visita/informe en una práctica real del flujo.
        if ($practica->estadoActual() === 'confirmada') {
            HistorialPractica::create([
                'practica_id' => $practica->id,
                'user_id' => $coordinadora->id,
                'fecha_hora' => now()->subDays(10),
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

        // Informe confidencial solicitado al supervisor (tiene cuenta: sparedes@nortevisual.cl / password).
        InformeConfidencial::query()->firstOrCreate(
            ['practica_id' => $practica->id],
            ['solicitado_por' => $coordinadora->id, 'solicitado_en' => now()->subDays(2)]
        );

        $this->command?->info('Demo de presentación lista.');
        $this->command?->line('Cuentas (clave: password): secretaria@uta.cl | coordinadora@uta.cl | jefe@uta.cl | estudiante@alumnos.uta.cl | supervisor sparedes@nortevisual.cl');
        $this->command?->line('Estudiantes demo extra (clave: DemoHU2026!): valentina.soto.riquelme@alumnos.uta.cl (ficha HU-17) | demo.hu13@alumnos.uta.cl (bitácora HU-13)');
    }
}
