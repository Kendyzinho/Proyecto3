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

    public function show(Request $request, EstadisticasAcreditacionService $estadisticas): JsonResponse
    {
        $datos = $request->validate(['periodo_id' => ['required', 'integer', 'exists:periodos,id']]);
        $periodo = Periodo::findOrFail($datos['periodo_id']);

        return response()->json(['data' => $estadisticas->construir($periodo)]);
    }

    public function exportar(Request $request, EstadisticasAcreditacionService $estadisticas, LectorPlanilla $lector): BinaryFileResponse
    {
        $datos = $request->validate(['periodo_id' => ['required', 'integer', 'exists:periodos,id']]);
        $periodo = Periodo::findOrFail($datos['periodo_id']);
        $metricas = $estadisticas->construir($periodo);
        $filas = [
            ['Prácticas formalizadas', $metricas['resumen']['practicas_formalizadas']],
            ['Encuestas enviadas', $metricas['resumen']['encuestas_enviadas']],
            ['Cobertura de encuesta (%)', $metricas['resumen']['cobertura_encuesta_porcentaje']],
            ['Remuneración sí', $metricas['remuneracion']['si']],
            ['Remuneración no', $metricas['remuneracion']['no']],
            ['Remuneración sí (%)', $metricas['remuneracion']['porcentaje_si']],
            ...array_map(fn (array $fila) => ['Modalidad: '.$fila['nombre'], $fila['cantidad'], $fila['porcentaje'].'%'], $metricas['modalidades']),
            ...array_map(fn (array $fila) => ['Área: '.$fila['nombre'], $fila['cantidad'], $fila['porcentaje'].'%'], $metricas['areas']),
            ['Dictámenes aprobados', $metricas['reprobacion']['aprobadas']],
            ['Dictámenes reprobados', $metricas['reprobacion']['reprobadas']],
            ['Tasa de reprobación (%)', $metricas['reprobacion']['porcentaje']],
            ['Dictámenes pendientes', $metricas['reprobacion']['pendientes']],
        ];
        $ruta = $lector->crearPlanillaConEncabezados(['Indicador · '.$periodo->nombre(), 'Cantidad / valor', 'Porcentaje'], $filas);

        return response()->download($ruta, 'metricas-acreditacion-'.$periodo->anio.'-'.$periodo->semestre.'.xlsx')->deleteFileAfterSend();
    }
}
