<?php

namespace Database\Seeders;

use App\Models\Acta;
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
use Illuminate\Support\Facades\Storage;
use LogicException;

// Seis estudiantes ficticios con dictamen por visar, para probar la HU-23 mientras la HU-22 no los crea.
// Al correrlo de nuevo, esos seis vuelven a quedar por visar. No cambia a los demás estudiantes.
// Uso: php artisan db:seed --class=Hu23ActasDemoSeeder
class Hu23ActasDemoSeeder extends Seeder
{
    private const MOTIVO = 'No completó las horas requeridas de la práctica.';

    // El último resultado es el que vale
    private const CASOS = [
        ['nombre' => 'Andrés Molina', 'resultados' => ['aprobado']],
        ['nombre' => 'Beatriz Cortés', 'resultados' => ['aprobado']],
        ['nombre' => 'Carlos Fuenzalida', 'resultados' => ['reprobado']],
        ['nombre' => 'Daniela Ríos', 'resultados' => ['reprobado', 'aprobado']], // dictamen corregido
        ['nombre' => 'Esteban Vera', 'resultados' => ['reprobado']],
        ['nombre' => 'Francisca Lara', 'resultados' => ['aprobado'], 'semestre_anterior' => true],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Este seeder es solo para desarrollo.');
        }

        $coordinadora = User::where('rol', 'coordinadora')->orderBy('id')->first();
        $tipo = TipoPractica::whereNull('fecha_baja')->orderBy('id')->first();
        $actual = Periodo::actual();
        if (! $coordinadora || ! $tipo || ! $actual) {
            throw new LogicException('Faltan los datos base. Ejecuta primero: php artisan db:seed');
        }

        $pdfs = DB::transaction(function () use ($coordinadora, $tipo, $actual) {
            $anterior = Periodo::firstOrCreate($actual->semestre === 2
                ? ['anio' => $actual->anio, 'semestre' => 1]
                : ['anio' => $actual->anio - 1, 'semestre' => 2]);
            $supervisor = $this->supervisor();

            $practicas = [];
            foreach (self::CASOS as $indice => $caso) {
                $esAnterior = $caso['semestre_anterior'] ?? false;
                $practicas[] = $this->practica($indice + 1, $caso['nombre'], $esAnterior ? $anterior : $actual, $esAnterior, $tipo, $supervisor, $coordinadora);
            }

            $pdfs = $this->reiniciar($practicas);
            foreach ($practicas as $indice => $practica) {
                $this->dictaminar($practica, self::CASOS[$indice]['resultados'], $coordinadora);
            }

            return $pdfs;
        });

        Storage::delete($pdfs);
        $this->command?->info('HU-23: 6 dictámenes de prueba por visar (4 aprobados y 2 reprobados).');
    }

    private function supervisor(): Supervisor
    {
        $centro = CentroPractica::firstOrCreate(
            ['nombre' => 'Agencia Pacífico Creativo'],
            ['razon_social' => 'Agencia Pacífico Creativo Ltda.', 'es_interno' => false, 'fecha_alta' => now()->subYear()],
        );

        return Supervisor::firstOrCreate(
            ['centro_id' => $centro->id, 'correo' => 'supervisor.hu23@example.test'],
            ['nombre' => 'Marcelo Rivas Toro', 'cargo' => 'Diseñador', 'fecha_alta' => now()->subYear()],
        );
    }

    private function practica(int $numero, string $nombre, Periodo $periodo, bool $esAnterior, TipoPractica $tipo, Supervisor $supervisor, User $coordinadora): Practica
    {
        $cuerpo = (string) (29000000 + $numero);
        $usuario = User::firstOrCreate(
            ['email' => "demo.hu23.{$numero}@alumnos.uta.cl"],
            [
                'rut' => Rut::normalizar($cuerpo.Rut::digitoVerificador($cuerpo)),
                'name' => $nombre,
                'password' => Hash::make('password'),
                'rol' => null,
            ],
        );
        $estudiante = Estudiante::firstOrCreate(['user_id' => $usuario->id], ['anio_ingreso' => now()->year - 3]);

        // Se busca por estudiante: si cambia el semestre, se reutiliza la misma práctica
        $habilitacion = Habilitacion::updateOrCreate(
            ['estudiante_id' => $estudiante->id],
            [
                'tipo_practica_id' => $tipo->id, 'periodo_id' => $periodo->id,
                'cumple_prerrequisito' => true, 'horas_requeridas' => $tipo->horas_requeridas,
            ],
        );
        $inicio = now()->subWeeks($esAnterior ? 32 : 12);
        $fin = $inicio->copy()->addWeeks(10);
        $practica = Practica::updateOrCreate(
            ['habilitacion_id' => $habilitacion->id],
            [
                'supervisor_id' => $supervisor->id, 'origen' => 'asignacion', 'modalidad' => 'presencial',
                'tareas' => 'Diseño de piezas gráficas.', 'fecha_inicio' => $inicio, 'fecha_fin' => $fin,
            ],
        );

        if ($practica->historiales()->doesntExist()) {
            foreach (['confirmada' => $inicio, 'en_curso' => $inicio, 'finalizada' => $fin] as $estado => $fecha) {
                HistorialPractica::create([
                    'practica_id' => $practica->id, 'user_id' => $coordinadora->id,
                    'fecha_hora' => $fecha, 'estado_nuevo' => $estado,
                ]);
            }
        }

        return $practica;
    }

    // Borra los dictámenes de prueba y las actas que queden vacías. Devuelve los PDF por eliminar
    private function reiniciar(array $practicas): array
    {
        $dictamenes = Dictamen::whereIn('practica_id', array_column($practicas, 'id'));
        $actas = (clone $dictamenes)->whereNotNull('acta_id')->pluck('acta_id')->unique();
        $dictamenes->delete();

        $vacias = Acta::whereKey($actas)->whereDoesntHave('dictamenes')->get();
        Acta::whereKey($vacias->modelKeys())->delete();

        return $vacias->pluck('archivo_pdf')->filter()->values()->all();
    }

    private function dictaminar(Practica $practica, array $resultados, User $coordinadora): void
    {
        $ultimo = count($resultados) - 1;
        foreach ($resultados as $indice => $resultado) {
            Dictamen::create([
                'practica_id' => $practica->id,
                'coordinadora_id' => $coordinadora->id,
                'resultado' => $resultado,
                'motivo' => $resultado === 'reprobado' ? self::MOTIVO : null,
                'fecha' => now()->subDays($ultimo - $indice),
            ]);
        }
    }
}
