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
        $tipo = $request->validated('tipo_apreciacion');

        return response()->json([
            'periodo' => $periodo ? ['id' => $periodo->id, 'nombre' => $periodo->nombre()] : null,
            'catalogo' => ['tipos_apreciacion' => InformeCualitativoService::TIPOS],
            'filtros' => ['tipo_apreciacion' => $tipo ?: null],
            'data' => $this->service->listar($periodo, $tipo)->values(),
        ]);
    }

    public function exportar(FiltrarInformeCualitativoRequest $request, LectorPlanilla $lector): BinaryFileResponse
    {
        $periodo = Periodo::actual();
        abort_if($periodo === null, 404, 'No hay un período académico activo.');

        $tipo = $request->validated('tipo_apreciacion');

        return response()
            ->download(
                $this->service->exportar($periodo, $tipo, $lector),
                "informe_cualitativo_{$periodo->anio}-{$periodo->semestre}.xlsx"
            )
            ->deleteFileAfterSend();
    }
}
