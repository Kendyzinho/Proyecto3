<?php

namespace App\Http\Controllers;

use App\Http\Requests\FirmaRequest;
use App\Services\FirmaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// HU-23: cada Jefe de Carrera ve y cambia solo su propia firma
class FirmaController extends Controller
{
    public function __construct(private readonly FirmaService $firmas) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->firmas->imagen($request->user())]);
    }

    public function store(FirmaRequest $request): JsonResponse
    {
        $imagen = $this->firmas->guardar($request->user(), $request->file('firma'));

        return response()->json(['data' => $imagen, 'message' => 'Firma guardada.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->firmas->quitar($request->user());

        return response()->json(['data' => null, 'message' => 'Firma quitada.']);
    }
}
