<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnularActaRequest;
use App\Http\Requests\VisarDictamenesRequest;
use App\Models\Acta;
use App\Services\ActaService;
use App\Services\LectorPlanilla;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

// HU-23: visación de dictámenes y actas digitales
class ActaController extends Controller
{
    public function __construct(private readonly ActaService $actas) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->actas->emitidas()]);
    }

    public function pendientes(): JsonResponse
    {
        return response()->json(['data' => $this->actas->pendientes()]);
    }

    public function store(VisarDictamenesRequest $request): JsonResponse
    {
        $acta = $this->actas->visar(
            $request->user(),
            $request->validated('dictamenes'),
            $request->validated('password'),
        );

        return response()->json(['data' => $acta, 'message' => "Acta N° {$acta['id']} emitida."], 201);
    }

    public function anular(AnularActaRequest $request, Acta $acta): JsonResponse
    {
        $resumen = $this->actas->anular(
            $request->user(),
            $acta,
            $request->validated('motivo'),
            $request->validated('password'),
        );

        return response()->json(['data' => $resumen, 'message' => "Acta N° {$acta->id} anulada. Sus dictámenes volvieron a estar por visar."]);
    }

    public function pdf(Acta $acta): StreamedResponse
    {
        abort_unless($acta->archivo_pdf !== null && Storage::exists($acta->archivo_pdf), 404);

        return Storage::download($acta->archivo_pdf, "acta_{$acta->id}.pdf");
    }

    // Archivo para Registraduría
    public function planilla(Acta $acta, LectorPlanilla $lector): BinaryFileResponse
    {
        return response()
            ->download($this->actas->exportar($acta, $lector), "acta_{$acta->id}.xlsx")
            ->deleteFileAfterSend();
    }
}
