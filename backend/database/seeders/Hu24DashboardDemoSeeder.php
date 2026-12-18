<?php

namespace Database\Seeders;

use App\Models\CentroPractica;
use App\Models\Dictamen;
use App\Models\Estudiante;
use App\Models\Habilitacion;
use App\Models\HistorialPractica;
use App\Models\Periodo;
use App\Models\Practica;
use App\Models\Supervisor;
use App\Models\TipoPractica;
use App\Models\User;
use App\Support\Rut;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;

/** Datos ficticios y repetibles para comprobar filtros, gráficos y exportación de HU-24. */
class Hu24DashboardDemoSeeder extends Seeder
{
    private const ANIO = 2026;
    private const EMAIL_COORDINADORA = 'demo.hu24.coordinadora@uta.cl';
    private const EMAIL_JEFE = 'demo.hu24.jefe@uta.cl';
    private const PASSWORD = 'DemoHU2026!';
    private const RUT_INICIAL = 22345678;

    // Nombres ficticios en el orden del género que asigna el seeder (mujer, hombre, otro)
    private const NOMBRES = [
        1 => ['Catalina Morales Díaz', 'Benjamín Rojas Castro', 'Alex Fuentes Araya', 'Francisca Vargas León', 'Sebastián Muñoz Tapia', 'Ariel Soto Navarro'],
        2 => ['Vicente Díaz Romero', 'Dani Contreras Silva', 'Martina Espinoza Reyes', 'Joaquín Castillo Vera', 'Sam Gutiérrez Pino', 'Isidora Núñez Ortiz'],
    ];

    private const ESCENARIOS = [
        1 => [
            ['presencial', 'Sí', ['Diseño gráfico y diagramación', 'Branding'], 'finalizada', 'aprobado'],
            ['a_distancia', 'No', ['Diseño y desarrollo web', 'Publicidad y marketing digital'], 'finalizada', 'reprobado'],
            ['mixta', 'Sí', ['Producción audiovisual', 'Fotografía profesional'], 'finalizada', null],
            ['presencial', 'No', ['Animación digital', 'Diseño y desarrollo web'], 'finalizada', 'aprobado'],
            ['a_distancia', 'Sí', ['Diseño gráfico y diagramación', 'Publicidad y marketing digital'], 'finalizada', 'reprobado'],
            ['mixta', 'No', ['Fotografía profesional', 'Producción audiovisual'], 'finalizada', 'aprobado'],
        ],
        2 => [
            ['mixta', 'Sí', ['Animación digital', 'Producción audiovisual'], 'finalizada', 'aprobado'],
            ['mixta', 'No', ['Diseño gráfico y diagramación', 'Publicidad y marketing digital'], 'finalizada', 'reprobado'],
            ['a_distancia', 'No', ['Diseño y desarrollo web', 'Branding'], 'finalizada', 'aprobado'],
            ['presencial', 'Sí', ['Fotografía profesional', 'Diseño gráfico y diagramación'], 'finalizada', 'reprobado'],
            ['a_distancia', 'No', ['Animación digital', 'Publicidad y marketing digital'], 'finalizada', 'aprobado'],
            ['presencial', 'Sí', ['Producción audiovisual', 'Diseño y desarrollo web'], 'finalizada', 'aprobado'],
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local') || ! in_array(DB::connection()->getDatabaseName(), ['practicas', 'practicas_test'], true)) {
            throw new LogicException('El seeder HU-24 solo se permite en APP_ENV=local y en practicas o practicas_test.');
        }
        foreach (['periodos', 'mallas', 'tipos_practica', 'users', 'estudiantes', 'habilitaciones', 'centros_practica',
            'supervisores', 'practicas', 'historiales_practica', 'plantillas_instrumento', 'items', 'opciones',
            'respuestas_instrumento', 'detalles_respuesta', 'dictamenes'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                throw new RuntimeException("Falta la tabla {$tabla}. Ejecuta las migraciones y los seeders de catálogo/instrumentos.");
            }
        }
        foreach ([['tipos_practica', 'horas_presenciales_requeridas'], ['tipos_practica', 'horas_autonomas_requeridas'],
            ['habilitaciones', 'horas_presenciales_requeridas'], ['habilitaciones', 'horas_autonomas_requeridas'], ['estudiantes', 'genero']] as [$tabla, $columna]) {
            if (! Schema::hasColumn($tabla, $columna)) {
                throw new RuntimeException("Falta la columna {$tabla}.{$columna}. Desde backend ejecuta: php artisan migrate");
            }
        }

        DB::transaction(function (): void {
            $this->call(PercepcionCentroSeeder::class);
            $coordinadora = User::query()->updateOrCreate(
                ['email' => self::EMAIL_COORDINADORA],
                ['name' => 'Carolina Díaz Paredes', 'password' => Hash::make(self::PASSWORD), 'rol' => 'coordinadora', 'fecha_baja' => null, 'motivo_baja' => null],
            );
            User::query()->updateOrCreate(
                ['email' => self::EMAIL_JEFE],
                ['name' => 'Hernán Vega Castillo', 'password' => Hash::make(self::PASSWORD), 'rol' => 'jefe', 'fecha_baja' => null, 'motivo_baja' => null],
            );
            $periodos = collect([1, 2])->map(fn (int $semestre) => Periodo::query()->firstOrCreate(
                ['anio' => self::ANIO, 'semestre' => $semestre],
            ));
            $tipo = TipoPractica::query()->where('categoria', 'laboral')->whereNull('fecha_baja')
                ->whereHas('malla', fn ($q) => $q->whereNotNull('vigente_desde')->whereDate('vigente_desde', '<=', today()))
                ->orderBy('id')->first();
            if (! $tipo) throw new RuntimeException('No hay un tipo laboral vigente. Ejecuta CatalogoSeeder o configura una malla vigente.');

            $centro = CentroPractica::query()->updateOrCreate(
                ['nombre' => 'Centro de Diseño UTA'],
                ['rut' => null, 'razon_social' => 'Universidad de Tarapacá', 'direccion' => 'Arica',
                    'telefono' => null, 'es_interno' => true, 'fecha_alta' => '2025-01-01', 'fecha_baja' => null, 'motivo_baja' => null],
            );
            $supervisor = Supervisor::query()->updateOrCreate(
                ['centro_id' => $centro->id, 'correo' => 'supervisor.hu24@example.test'],
                ['nombre' => 'Marcela Tapia Godoy', 'telefono' => null, 'cargo' => 'Supervisión de práctica',
                    'unidad' => 'Diseño multimedia', 'fecha_alta' => '2025-01-01', 'fecha_baja' => null],
            );
            // Si existe el set demo HU-17, se reutiliza solo su supervisor de demostración para variar el centro analizado.
            $supervisoresDemo = Supervisor::query()->whereIn('correo', ['supervisor.hu24@example.test', 'supervisor.hu17@example.test'])
                ->whereNull('fecha_baja')->orderBy('id')->get();
            if ($supervisoresDemo->isEmpty()) $supervisoresDemo = collect([$supervisor]);
            $plantilla = DB::table('plantillas_instrumento')->where('instrumento', 'encuesta')
                ->whereNull('tipo_practica_id')->orderByDesc('vigente_desde')->first();
            if (! $plantilla) throw new RuntimeException('No existe una plantilla de encuesta. Ejecuta PercepcionCentroSeeder.');

            foreach ($periodos as $periodo) {
                foreach (self::ESCENARIOS[$periodo->semestre] as $indice => [$modalidad, $remuneracion, $labores, $estado, $resultado]) {
                    $email = sprintf('demo.hu24.%d.s%d.%d@alumnos.uta.cl', self::ANIO, $periodo->semestre, $indice + 1);
                    $usuario = User::query()->updateOrCreate(['email' => $email], [
                        'rut' => $this->rutDisponible($email), 'name' => self::NOMBRES[$periodo->semestre][$indice],
                        'password' => Hash::make(self::PASSWORD), 'rol' => null, 'fecha_baja' => null, 'motivo_baja' => null,
                    ]);
                    $estudiante = Estudiante::query()->updateOrCreate(['user_id' => $usuario->id], [
                        'anio_ingreso' => self::ANIO - 3 + $indice,
                        'genero' => ['mujer', 'hombre', 'otro'][($indice + $periodo->semestre - 1) % 3],
                    ]);
                    $habilitacion = Habilitacion::query()->updateOrCreate(
                        ['estudiante_id' => $estudiante->id, 'tipo_practica_id' => $tipo->id, 'periodo_id' => $periodo->id],
                        ['cumple_prerrequisito' => true, 'horas_requeridas' => (int) $tipo->horas_requeridas],
                    );
                    $supervisorPractica = $supervisoresDemo[($indice + $periodo->semestre - 1) % $supervisoresDemo->count()];
                    $practica = Practica::query()->updateOrCreate(['habilitacion_id' => $habilitacion->id], [
                        'supervisor_id' => $supervisorPractica->id, 'origen' => 'asignacion', 'modalidad' => $modalidad,
                        'tareas' => 'Actividades de diseño y comunicación visual para datos ficticios de acreditación.',
                        'fecha_inicio' => $periodo->semestre === 1 ? '2026-03-02' : '2026-08-03',
                        'fecha_fin' => $periodo->semestre === 1 ? '2026-06-26' : '2026-12-18',
                    ]);

                    $practica->historiales()->delete();
                    HistorialPractica::query()->create([
                        'practica_id' => $practica->id, 'user_id' => $coordinadora->id,
                        'fecha_hora' => $periodo->semestre === 1 ? '2026-03-02 09:00:00' : '2026-08-03 09:00:00',
                        'estado_nuevo' => 'confirmada',
                    ]);
                    HistorialPractica::query()->create([
                        'practica_id' => $practica->id, 'user_id' => $coordinadora->id,
                        'fecha_hora' => $periodo->semestre === 1 ? '2026-03-02 09:30:00' : '2026-08-03 09:30:00',
                        'estado_nuevo' => $estado,
                    ]);

                    $this->guardarEncuesta($plantilla->id, $practica->id, $remuneracion, $labores, $periodo->semestre, $indice);
                    Dictamen::query()->where('practica_id', $practica->id)->delete();
                    if ($resultado !== null) {
                        Dictamen::query()->create([
                            'practica_id' => $practica->id, 'coordinadora_id' => $coordinadora->id,
                            'acta_id' => null, 'resultado' => $resultado,
                            'motivo' => $resultado === 'reprobado' ? 'No cumplió con las horas requeridas de la práctica.' : null,
                            'fecha' => $periodo->semestre === 1 ? '2026-06-25 12:00:00' : '2026-12-10 12:00:00',
                        ]);
                    }
                }
            }

            $this->command?->info('Datos HU-24 listos: 6 prácticas formalizadas en cada semestre de 2026 (12 en total).');
            $this->command?->line('Coordinación: '.self::EMAIL_COORDINADORA.' / '.self::PASSWORD);
            $this->command?->line('Jefatura: '.self::EMAIL_JEFE.' / '.self::PASSWORD);
            $this->command?->line('Filtra por semestre, cohorte, género, modalidad, remuneración, área o dictamen para comparar grupos. Si ejecutaste Hu17FichaDemoSeeder, también habrá prácticas demo en su centro.');
            $this->command?->warn('Estudiantes, respuestas, centros y resultados HU-24 son datos ficticios de demostración.');
        });
    }

    private function guardarEncuesta(int $plantillaId, int $practicaId, string $remuneracion, array $labores, int $semestre, int $indice): void
    {
        $respuesta = DB::table('respuestas_instrumento')->where('plantilla_id', $plantillaId)->where('practica_id', $practicaId)->first();
        $datos = ['fecha_envio' => $semestre === 1 ? '2026-06-20 12:00:00' : '2026-12-08 12:00:00', 'updated_at' => now()];
        if ($respuesta) {
            $respuestaId = $respuesta->id;
            DB::table('respuestas_instrumento')->where('id', $respuestaId)->update($datos);
            DB::table('detalles_respuesta')->where('respuesta_id', $respuestaId)->delete();
        } else {
            $respuestaId = DB::table('respuestas_instrumento')->insertGetId([
                'plantilla_id' => $plantillaId, 'practica_id' => $practicaId, 'visita_id' => null,
                ...$datos, 'created_at' => now(),
            ]);
        }

        $escalasPorEstudiante = [
            [5, 5, 4, 5, 4, 5, 5], [2, 2, 3, 2, 3, 2, 2], [4, 3, 4, 4, 3, 4, 5],
            [3, 4, 3, 3, 4, 3, 4], [1, 2, 2, 1, 2, 1, 2], [5, 4, 5, 4, 5, 5, 4],
        ];
        [$satisfaccion, $productos, $trato, $ambiente, $comunicacion, $aportes, $aprendizajes] = $escalasPorEstudiante[$indice % count($escalasPorEstudiante)];
        $respuestas = [
            'satisfaccion_practica' => $satisfaccion, 'satisfaccion_productos' => $productos, 'satisfaccion_trato' => $trato,
            'remuneracion' => $remuneracion,
            'movilizacion' => $indice === 0 ? 'Sí' : 'No',
            'alimentacion' => $indice === 1 ? 'Sí' : 'No',
            'actividades_ajenas' => 'No',
            'labores_principales' => $labores,
            'ambiente_laboral' => $ambiente, 'comunicacion_equipo' => $comunicacion, 'valoracion_aportes' => $aportes, 'aprendizajes' => $aprendizajes,
            'habilidades_tecnicas' => 'Desarrolló herramientas de diseño, diagramación y producción de contenido digital.',
            'habilidades_interpersonales' => 'Fortaleció la comunicación, el trabajo en equipo y la organización de tareas.',
            'reflexion_practica' => 'La práctica permitió aplicar aprendizajes de la carrera en un contexto de trabajo real.',
        ];
        foreach ($respuestas as $clave => $valor) {
            $itemId = DB::table('items')->where('plantilla_id', $plantillaId)->where('clave', $clave)->value('id');
            if (! $itemId) throw new RuntimeException("La encuesta no tiene el ítem {$clave}.");
            $item = DB::table('items')->where('id', $itemId)->first();
            if ($item->tipo_respuesta === 'texto') {
                DB::table('detalles_respuesta')->insert([
                    'respuesta_id' => $respuestaId, 'item_id' => $itemId, 'opcion_id' => null,
                    'texto' => $valor, 'created_at' => now(), 'updated_at' => now(),
                ]);
                continue;
            }
            foreach (is_array($valor) ? $valor : [$valor] as $seleccion) {
                $opcion = $item->tipo_respuesta === 'escala'
                    ? DB::table('opciones')->where('item_id', $itemId)->where('valor_numerico', $seleccion)->first()
                    : DB::table('opciones')->where('item_id', $itemId)->where('etiqueta', $seleccion)->first();
                if (! $opcion) throw new RuntimeException("No existe la opción de encuesta «{$seleccion}» para {$clave}.");
                DB::table('detalles_respuesta')->insert([
                    'respuesta_id' => $respuestaId, 'item_id' => $itemId, 'opcion_id' => $opcion->id,
                    'texto' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function rutDisponible(string $email): string
    {
        for ($cuerpo = self::RUT_INICIAL; $cuerpo < self::RUT_INICIAL + 10000; $cuerpo++) {
            $rut = Rut::normalizar((string) $cuerpo.Rut::digitoVerificador((string) $cuerpo));
            if ($rut && ! User::query()->where('rut', $rut)->where('email', '!=', $email)->exists()) return $rut;
        }
        throw new RuntimeException('No se pudo reservar un RUT ficticio disponible para HU-24.');
    }
}
