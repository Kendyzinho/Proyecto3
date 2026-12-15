<?php

namespace App\Services;

use App\Models\Acta;
use App\Models\Dictamen;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

// HU-23: el Jefe de Carrera visa los dictámenes en lote y se emite un acta
class ActaService
{
    // Columnas del archivo para Registraduría. El resultado va sin nota: Aprobado o Reprobado
    public const ENCABEZADOS = [
        'N° acta', 'Fecha de visación', 'Período', 'RUT', 'Estudiante', 'Práctica', 'Centro', 'Resultado', 'Fecha del dictamen',
    ];

    private const RELACIONES = [
        'coordinadora',
        'practica.habilitacion.estudiante.usuario',
        'practica.habilitacion.tipoPractica',
        'practica.habilitacion.periodo',
        'practica.supervisor.centro',
    ];

    public function __construct(private readonly FirmaService $firmas) {}

    // Incluye todos los períodos para que ninguno quede sin visar
    public function pendientes(): Collection
    {
        return $this->ordenar(Dictamen::pendientes()->with(self::RELACIONES)->get());
    }

    public function emitidas(): Collection
    {
        return Acta::with(['jefe', 'anuladaPor', 'dictamenes'])->orderByDesc('fecha_visacion')->orderByDesc('id')->get()
            ->map(fn (Acta $acta) => $this->resumen($acta));
    }

    public function visar(User $jefe, array $ids, #[\SensitiveParameter] string $clave): array
    {
        // El acta tiene que salir firmada
        if (! $this->firmas->tiene($jefe)) {
            throw ValidationException::withMessages(['firma' => 'Sube tu firma con el botón Mi firma antes de visar.']);
        }

        if (! Hash::check($clave, $jefe->password)) {
            throw ValidationException::withMessages(['password' => 'La clave no es correcta.']);
        }

        // Se visan todos o ninguno: si falla el PDF, tampoco queda el acta
        $acta = DB::transaction(function () use ($jefe, $ids) {
            $dictamenes = Dictamen::pendientes()->whereKey($ids)->lockForUpdate()->get();
            if ($dictamenes->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'dictamenes' => 'Uno de los dictámenes ya no está pendiente. Revisa la lista e inténtalo de nuevo.',
                ]);
            }

            $acta = Acta::create(['jefe_id' => $jefe->id, 'fecha_visacion' => now()]);
            Dictamen::whereKey($dictamenes->modelKeys())->update(['acta_id' => $acta->id]);
            $acta->update(['archivo_pdf' => $this->generarPdf($acta)]);

            return $acta;
        });

        return $this->resumen($acta->load(['jefe', 'dictamenes']));
    }

    // Deja el acta como registro y sus dictámenes vuelven a estar por visar
    public function anular(User $jefe, Acta $acta, string $motivo, #[\SensitiveParameter] string $clave): array
    {
        if (! Hash::check($clave, $jefe->password)) {
            throw ValidationException::withMessages(['password' => 'La clave no es correcta.']);
        }

        $acta = DB::transaction(function () use ($jefe, $acta, $motivo) {
            $acta = Acta::whereKey($acta->id)->lockForUpdate()->firstOrFail();
            if ($acta->estaAnulada()) {
                throw ValidationException::withMessages(['acta' => 'Esta acta ya estaba anulada.']);
            }

            $acta->update(['anulada_en' => now(), 'anulada_por' => $jefe->id, 'motivo_anulacion' => trim($motivo)]);
            // El PDF se rehace con la marca de anulada mientras todavía tiene su lista de estudiantes
            $this->generarPdf($acta->load('jefe', 'anuladaPor'));
            Dictamen::where('acta_id', $acta->id)->update(['acta_id' => null]);

            return $acta;
        });

        return $this->resumen($acta->load(['jefe', 'anuladaPor', 'dictamenes']));
    }

    // Excel con una fila por estudiante
    public function exportar(Acta $acta, LectorPlanilla $lector): string
    {
        if ($acta->estaAnulada()) {
            throw ValidationException::withMessages(['acta' => 'El acta está anulada: no se envía a Registraduría.']);
        }

        $filas = $this->filasDelActa($acta)->map(fn (array $fila) => [
            $acta->id, $acta->fecha_visacion->format('d-m-Y'), $fila['periodo'], $fila['rut'], $fila['estudiante'],
            $fila['tipo_practica'], $fila['centro'] ?? '', ucfirst($fila['resultado']), Carbon::parse($fila['fecha'])->format('d-m-Y'),
        ])->all();

        return $lector->crearPlanillaConEncabezados(self::ENCABEZADOS, $filas);
    }

    // Guarda el PDF y devuelve su ruta
    private function generarPdf(Acta $acta): string
    {
        $pdf = Pdf::loadView('pdf.acta', ['contenido' => $this->contenido($acta)])
            ->setPaper('letter')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();

        $ruta = "actas/acta_{$acta->id}.pdf";
        if (! Storage::put($ruta, $pdf)) {
            throw new RuntimeException('No se pudo guardar el PDF del acta.');
        }

        return $ruta;
    }

    // Datos que muestra el PDF
    private function contenido(Acta $acta): array
    {
        $filas = $this->filasDelActa($acta);
        $aprobados = $filas->where('resultado', 'aprobado')->count();
        $fecha = $acta->fecha_visacion->locale('es')->translatedFormat('j \d\e F \d\e Y');
        $anulada = $acta->estaAnulada();

        return [
            'titulo' => "Acta de calificación de prácticas N° {$acta->id}",
            'lugar_fecha' => "Arica, {$fecha}",
            'parrafo' => 'Por la presente, la Jefatura de la Carrera de Diseño Multimedia visa los dictámenes emitidos por la '
                .'Coordinación de Prácticas y autoriza el traspaso de los siguientes resultados a Registraduría:',
            'filas' => $filas,
            'totales' => "Total: {$filas->count()}. Aprobados: {$aprobados}. Reprobados: ".($filas->count() - $aprobados).'.',
            // Un acta anulada no lleva la imagen de la firma
            'imagen_firma' => $anulada ? null : $this->firmas->imagen($acta->jefe),
            'firma' => [$acta->jefe->name, 'Jefe de Carrera - Diseño Multimedia', 'Universidad de Tarapacá'],
            'visacion' => "Visado digitalmente en el sistema el {$fecha} a las {$acta->fecha_visacion->format('H:i')} horas.",
            'anulacion' => $anulada
                ? 'Acta anulada el '.$acta->anulada_en->locale('es')->translatedFormat('j \d\e F \d\e Y')
                    ." a las {$acta->anulada_en->format('H:i')} horas por {$acta->anuladaPor->name}. Motivo: {$acta->motivo_anulacion}"
                : null,
            'pie' => DocumentoService::PIE,
        ];
    }

    private function filasDelActa(Acta $acta): Collection
    {
        return $this->ordenar($acta->dictamenes()->with(self::RELACIONES)->get());
    }

    private function ordenar(Collection $dictamenes): Collection
    {
        return $dictamenes->map(fn (Dictamen $dictamen) => $this->fila($dictamen))
            ->sortBy('estudiante')->values();
    }

    private function fila(Dictamen $dictamen): array
    {
        $practica = $dictamen->practica;
        $habilitacion = $practica->habilitacion;

        return [
            'id' => $dictamen->id,
            'practica_id' => $practica->id,
            'rut' => $habilitacion->estudiante->usuario->rut,
            'estudiante' => $habilitacion->estudiante->usuario->name,
            'tipo_practica' => $habilitacion->tipoPractica->nombre,
            'periodo' => $habilitacion->periodo->nombre(),
            'centro' => $practica->supervisor?->centro?->nombre,
            'resultado' => $dictamen->resultado,
            'motivo' => $dictamen->motivo,
            'coordinadora' => $dictamen->coordinadora->name,
            'fecha' => $dictamen->fecha->toDateString(),
        ];
    }

    private function resumen(Acta $acta): array
    {
        return [
            'id' => $acta->id,
            'fecha_visacion' => $acta->fecha_visacion->toIso8601String(),
            'jefe' => $acta->jefe->name,
            'total' => $acta->dictamenes->count(),
            'aprobados' => $acta->dictamenes->where('resultado', 'aprobado')->count(),
            'reprobados' => $acta->dictamenes->where('resultado', 'reprobado')->count(),
            'anulada_en' => $acta->anulada_en?->toIso8601String(),
            'anulada_por' => $acta->anuladaPor?->name,
            'motivo_anulacion' => $acta->motivo_anulacion,
        ];
    }
}
