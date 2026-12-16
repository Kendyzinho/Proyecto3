<?php

namespace App\Http\Controllers;

use App\Models\Periodo;
use App\Services\EstadisticasAcreditacionService;
use App\Services\LectorPlanilla;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EstadisticasAcreditacionController extends Controller
{
    public function periodos(): JsonResponse
    {
        $periodos = Periodo::query()->orderByDesc('anio')->orderByDesc('semestre')->get();
        $sugerido = Periodo::actual();

        return response()->json([
            'data' => $periodos->map(fn (Periodo $periodo) => [
                'id' => $periodo->id, 'anio' => $periodo->anio,
                'semestre' => $periodo->semestre, 'nombre' => $periodo->nombre(),
            ]),
            'periodo_sugerido_id' => $sugerido?->id,
        ]);
    }

    public function opciones(EstadisticasAcreditacionService $estadisticas): JsonResponse
    {
        return response()->json($estadisticas->opciones() + ['periodo_sugerido_id' => Periodo::actual()?->id]);
    }

    public function show(Request $request, EstadisticasAcreditacionService $estadisticas): JsonResponse
    {
        $filtros = $this->validarFiltros($request);
        return response()->json(['data' => $estadisticas->construir($filtros)]);
    }

    public function exportar(Request $request, EstadisticasAcreditacionService $estadisticas, LectorPlanilla $lector): BinaryFileResponse
    {
        $filtros = $this->validarFiltros($request);
        $metricas = $estadisticas->construir($filtros);
        $filas = array_map(fn (array $f) => [
            $f['periodo'], $f['cohorte'], $f['genero'], $f['modalidad'], $f['centro'], $f['resultado'],
            $f['remuneracion'], implode('; ', $f['areas']),
            ...array_map(fn (array $escala) => $f['escalas'][$escala['clave']] ?? '', $metricas['satisfaccion']),
        ], $metricas['filas_exportacion']);
        $encabezados = ['Período', 'Año de ingreso', 'Género', 'Modalidad', 'Centro', 'Dictamen', 'Remuneración', 'Áreas de desempeño', ...array_column($metricas['satisfaccion'], 'nombre')];
        $ruta = $lector->crearPlanillaConEncabezados($encabezados, $filas);
        $nombre = count($metricas['periodos']) === 1
            ? 'metricas-acreditacion-'.$metricas['periodos'][0]['anio'].'-'.$metricas['periodos'][0]['semestre'].'.xlsx'
            : 'metricas-acreditacion-filtradas.xlsx';

        return response()->download($ruta, $nombre)->deleteFileAfterSend();
    }

    private function validarFiltros(Request $request): array
    {
        return $request->validate([
            'periodos' => ['sometimes', 'array'], 'periodos.*' => ['integer', 'exists:periodos,id'],
            'anios' => ['sometimes', 'array'], 'anios.*' => ['integer', 'min:2000', 'max:2100'],
            'cohortes' => ['sometimes', 'array'], 'cohortes.*' => ['integer', 'min:1990', 'max:2100'],
            'generos' => ['sometimes', 'array'], 'generos.*' => ['in:hombre,mujer,otro,prefiero_no_contestar,no_informado'],
            'modalidades' => ['sometimes', 'array'], 'modalidades.*' => ['in:presencial,a_distancia,mixta'],
            'centros' => ['sometimes', 'array'], 'centros.*' => ['integer', 'exists:centros_practica,id'],
            'resultados' => ['sometimes', 'array'], 'resultados.*' => ['in:aprobado,reprobado,pendiente'],
            'remuneraciones' => ['sometimes', 'array'], 'remuneraciones.*' => ['in:Sí,No,sin_respuesta'],
            'areas' => ['sometimes', 'array'], 'areas.*' => ['string', 'max:255'],
            'pregunta_grafico' => ['sometimes', 'string', 'in:satisfaccion_practica,satisfaccion_productos,satisfaccion_trato,ambiente_laboral,comunicacion_equipo,valoracion_aportes,aprendizajes'],
            'valoraciones' => ['sometimes', 'array'], 'valoraciones.*' => ['integer', 'between:1,5'],
        ]);
    }
}
