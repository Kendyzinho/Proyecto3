<?php

namespace App\Http\Controllers;

use App\Models\Practica;
use App\Services\InformeConfidencialService;
use App\Services\InstrumentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DictamenController extends Controller
{
    public function index(): JsonResponse
    {
        // Solo prácticas en curso (para revisar sus registros) o finalizadas (para emitir el dictamen)
        return response()->json(['data' => Practica::with(['habilitacion.estudiante.user', 'habilitacion.tipoPractica'])
            ->orderByDesc('id')->get()
            ->filter(fn ($p) => in_array($this->estadoActual($p), ['en_curso', 'finalizada'], true))
            ->values()->map(fn ($p) => [
                'id' => $p->id, 'estudiante' => $p->habilitacion?->estudiante?->user?->name,
                'tipo' => $p->habilitacion?->tipoPractica?->nombre,
            ])]);
    }

    public function show(Practica $practica, FichaEstudianteController $ficha, InstrumentoService $instrumentos, InformeConfidencialService $informes): JsonResponse
    {
        $datos = $ficha->show($practica)->getData(true)['data'];
        $respuesta = $instrumentos->respuestaDe($practica->id, 'informe');
        $datos['informe'] = $respuesta?->enviada() ? $informes->enviado($practica)['informe'] : null;
        $datos['portafolio'] = $practica->documentos()->where('tipo', 'portafolio')->orderByDesc('id')->value('archivo_o_url');
        $datos['registros'] = $practica->registrosDiarios()->get(['id', 'fecha', 'hora_entrada', 'hora_salida', 'actividades', 'validacion']);
        $datos['dictamen'] = $practica->dictamenes()->first(['id', 'resultado', 'motivo', 'fecha', 'coordinadora_id']);
        return response()->json(['data' => $datos]);
    }

    public function store(Request $request, Practica $practica): JsonResponse
    {
        $datos = $request->validate([
            'resultado' => ['required', 'in:aprobado,reprobado'],
            'motivo' => ['required', 'string', 'max:5000'],
            'confirmado' => ['required', 'accepted'],
        ]);
        abort_if(trim($datos['motivo']) === '', 422, 'La fundamentación es obligatoria.');
        abort_if($this->estadoActual($practica) !== 'finalizada', 422, 'Solo se puede emitir el dictamen de una práctica finalizada.');
        $dictamen = DB::transaction(function () use ($practica, $request, $datos) {
            $bloqueada = Practica::whereKey($practica->id)->lockForUpdate()->firstOrFail();
            abort_if($bloqueada->dictamenes()->exists(), 409, 'Esta práctica ya tiene un dictamen registrado.');
            return $bloqueada->dictamenes()->create([
                'coordinadora_id' => $request->user()->id,
                'resultado' => $datos['resultado'], 'motivo' => trim($datos['motivo']), 'fecha' => now(),
            ]);
        });
        return response()->json(['data' => $dictamen], 201);
    }

    private function estadoActual(Practica $practica): ?string
    {
        return $practica->historiales()->orderByDesc('fecha_hora')->orderByDesc('id')->value('estado_nuevo');
    }
}
