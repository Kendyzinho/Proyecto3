<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltrarInformeCualitativoRequest;
use App\Models\Periodo;
use App\Services\InformeCualitativoService;
use App\Services\LectorPlanilla;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InformeCualitativoController extends Controller
{
    public function __construct(private readonly InformeCualitativoService $service) {}

    public function index(FiltrarInformeCualitativoRequest $request): JsonResponse
    {
        $periodo = Periodo::actual();
        $filtros = $this->filtros($request);
        $resultado = $this->service->listar($periodo, $filtros);

        return response()->json([
            'periodo' => $periodo ? ['id' => $periodo->id, 'nombre' => $periodo->nombre()] : null,
            'catalogo' => $this->service->catalogo($periodo),
            'filtros' => $filtros,
            'data' => $resultado['data'],
            'resumen' => $resultado['resumen'],
        ]);
    }

    public function exportar(FiltrarInformeCualitativoRequest $request, LectorPlanilla $lector): BinaryFileResponse
    {
        $periodo = Periodo::actual();
        abort_if($periodo === null, 404, 'No hay un período académico activo.');

        $filtros = $this->filtros($request);

        return response()
            ->download(
                $this->service->exportar($periodo, $filtros, $lector),
                "informe_cualitativo_{$periodo->anio}-{$periodo->semestre}.xlsx"
            )
            ->deleteFileAfterSend();
    }

    private function filtros(FiltrarInformeCualitativoRequest $request): array
    {
        $v = $request->validated();
        return [
            'centro_id' => isset($v['centro_id']) ? (int) $v['centro_id'] : null,
            'fuente' => $v['fuente'] ?? null,
            'nota' => isset($v['nota']) ? (int) $v['nota'] : null,
        ];
    }
}
