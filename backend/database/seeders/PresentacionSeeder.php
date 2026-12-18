<?php

namespace Database\Seeders;

use App\Models\Documento;
use App\Models\HistorialPractica;
use App\Models\Item;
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
                    'actividades' => 'Avance de piezas gráficas y apoyo al equipo del centro.',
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

        $this->prepararAlexParaDictamen();

        $this->command?->info('Demo de presentación lista (clave de todas las cuentas: password).');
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
        $this->command?->line('  1) Estudiante: Lucas Pérez (lucas.perez@alumnos.uta.cl / password) -> "Bitácora": registra jornada.');
        $this->command?->line('  2) Supervisor: Sergio Paredes (sparedes@example.test / password) -> "Asistencia semanal" / "Informe confidencial" (solicitado) / "Alertas".');
        $this->command?->line('  3) Coordinadora (coordinadora@uta.cl / password) -> "Visitas técnicas" + pauta, "Ficha estudiante" (Valentina Soto, valentina.soto@alumnos.uta.cl), "Alertas".');
        $this->command?->line('');
        $this->command?->line('FLUJO 4 - Cierre y acreditación');
        $this->command?->line('  1) Coordinadora (coordinadora@uta.cl / password) -> "Dictamen final".');
        $this->command?->line('  2) Jefe de Carrera (jefe@uta.cl / password) -> "Visación y actas" (6 dictámenes por visar).');
        $this->command?->line('  3) Coordinadora/Jefe -> "Estadísticas de acreditación" e "Informe cualitativo" (filtros/exportación).');
    }

    // Flujo 4: Alex Fuentes Araya (práctica finalizada del 1er semestre) queda listo para el dictamen:
    // 64 h confirmadas en la bitácora, portafolio vinculado e informe confidencial enviado por su supervisora.
    private function prepararAlexParaDictamen(): void
    {
        $practica = Practica::query()
            ->whereHas('habilitacion.estudiante.user', fn ($q) => $q->where('name', 'Alex Fuentes Araya'))
            ->with(['habilitacion.estudiante.user'])
            ->first();
        if (! $practica) {
            $this->command?->warn('No se encontró la práctica de Alex Fuentes Araya: corre antes Hu24DashboardDemoSeeder.');
            return;
        }

        // Bitácora: 16 jornadas de 4 h, todas confirmadas por la supervisora (un martes por semana)
        $actividades = [
            'Inducción con el equipo del centro y revisión de proyectos en curso.',
            'Edición de cápsulas audiovisuales para redes sociales.',
            'Diseño de gráficas para la campaña de difusión del centro.',
            'Apoyo en grabación de entrevistas y registro fotográfico.',
            'Montaje y corrección de color de videos institucionales.',
            'Animación de piezas cortas para el lanzamiento de un taller.',
            'Preparación de material gráfico para un evento del centro.',
            'Revisión de avances con la supervisora y ajustes de piezas.',
        ];
        $practica->registrosDiarios()->delete();
        $fecha = CarbonImmutable::parse($practica->fecha_inicio)->next(CarbonImmutable::TUESDAY);
        for ($n = 0; $n < 16; $n++, $fecha = $fecha->addWeek()) {
            RegistroDiario::create([
                'practica_id' => $practica->id,
                'fecha' => $fecha->toDateString(),
                'hora_entrada' => '09:00:00',
                'hora_salida' => '13:00:00',
                'actividades' => $actividades[$n % count($actividades)],
                'categoria_horas' => 'presencial',
                'validacion' => 'confirmado',
            ]);
        }

        // Portafolio digital vinculado en UTAMed
        Documento::query()->updateOrCreate(
            ['practica_id' => $practica->id, 'tipo' => 'portafolio'],
            [
                'user_id' => $practica->habilitacion->estudiante->user->id,
                'archivo_o_url' => 'https://utamed.uta.cl/portafolio/alex-fuentes',
                'fecha' => now(),
            ],
        );

        // Informe confidencial enviado: notas 4 y 5 y un comentario de la supervisora
        $instrumentos = app(InstrumentoService::class);
        $plantilla = $instrumentos->plantillaVigente('informe', $practica->habilitacion->tipo_practica_id);
        if (! $plantilla) {
            return;
        }
        $respuesta = $instrumentos->respuestaDe($practica->id, 'informe') ?? $instrumentos->crearRespuesta($practica->id, $plantilla);
        if ($respuesta->enviada()) {
            return;
        }
        $filas = [];
        foreach (Item::with('opciones')->where('plantilla_id', $plantilla->id)->orderBy('orden')->get() as $k => $item) {
            if ($item->seRespondeConTexto()) {
                $filas[] = ['item_id' => $item->id, 'texto' => 'Alex fue responsable y propositivo; entregó sus piezas a tiempo y se integró muy bien al equipo.'];
                continue;
            }
            $nota = $k % 3 === 0 ? 4 : 5;
            $opcion = $item->opciones->firstWhere('valor_numerico', $nota) ?? $item->opciones->first();
            if ($opcion) {
                $filas[] = ['item_id' => $item->id, 'opcion_id' => $opcion->id];
            }
        }
        $instrumentos->guardar($respuesta, $filas, true);
    }
}
