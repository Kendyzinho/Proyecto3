<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerarAlertaSupervisorRequest;
use App\Services\AlertaSupervisorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// El supervisor(a) genera alertas sobre sus estudiantes para Coordinación y Jefatura
class SupervisorAlertaController extends Controller
{
    public function __construct(private readonly AlertaSupervisorService $service) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service->delSupervisor($request->user())]);
    }

    public function store(GenerarAlertaSupervisorRequest $request): JsonResponse
    {
        $this->service->generar(
            $request->user(),
            (int) $request->validated('practica_id'),
            $request->validated('motivo'),
            $request->validated('descripcion'),
        );

        return response()->json(['message' => 'Alerta enviada a Coordinación y Jefatura.'], 201);
    }
}
