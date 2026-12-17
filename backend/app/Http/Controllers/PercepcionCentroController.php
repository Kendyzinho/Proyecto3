<?php

namespace App\Http\Controllers;

use App\Models\Practica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PercepcionCentroController extends Controller
{
    private const CLAVES_ESCALA = ['satisfaccion_practica', 'satisfaccion_productos', 'satisfaccion_trato', 'ambiente_laboral', 'comunicacion_equipo', 'valoracion_aportes', 'aprendizajes'];
    private const CLAVES_OPCION = ['remuneracion', 'movilizacion', 'alimentacion', 'actividades_ajenas'];
    private const CLAVES_TEXTO = ['detalle_actividades_ajenas', 'labores_otros_detalle', 'habilidades_tecnicas', 'habilidades_interpersonales', 'reflexion_practica'];

    public function index(Request $request): JsonResponse
    {
        $estudianteId = $request->user()->estudiante?->id;
        $plantillaId = $this->plantillaId();
        $practicas = $estudianteId ? Practica::query()
            ->whereHas('habilitacion', fn ($q) => $q->where('estudiante_id', $estudianteId))
            ->with(['supervisor.centro', 'habilitacion.tipoPractica', 'historiales'])
            ->orderByDesc('id')->get() : collect();

        return response()->json(['data' => $practicas->map(fn (Practica $p) => [
            'id' => $p->id,
            'tipo' => $p->habilitacion->tipoPractica?->nombre,
            'centro' => $p->supervisor?->centro?->razon_social,
            'estado' => $p->historiales->first()?->estado_nuevo,
            'percepcion' => $plantillaId ? $this->leerRespuesta($p->id, $plantillaId) : null,
        ])]);
    }

    public function store(Request $request, Practica $practica): JsonResponse
    {
        $estudianteId = $request->user()->estudiante?->id;
        abort_unless($estudianteId && $practica->habilitacion()->where('estudiante_id', $estudianteId)->exists(), 404);
        abort_unless($practica->supervisor_id && Practica::query()->whereKey($practica->id)->conEstado(['confirmada', 'en_curso', 'finalizada'])->exists(), 422, 'La práctica aún no está confirmada.');

        $plantillaId = $this->plantillaId();
        abort_unless($plantillaId, 503, 'La encuesta todavía no está configurada.');
        $items = DB::table('items')->where('plantilla_id', $plantillaId)->get()->keyBy('clave');
        $claves = [...self::CLAVES_ESCALA, ...self::CLAVES_OPCION, ...self::CLAVES_TEXTO, 'labores_principales'];
        abort_unless(collect($claves)->every(fn ($clave) => $items->has($clave)), 503, 'La encuesta está incompleta.');

        $reglas = [];
        foreach (self::CLAVES_ESCALA as $clave) $reglas[$clave] = ['required', 'integer', 'between:1,5'];
        foreach (self::CLAVES_OPCION as $clave) {
            $reglas[$clave] = ['required', 'string', 'in:'.DB::table('opciones')->where('item_id', $items[$clave]->id)->pluck('etiqueta')->implode(',')];
        }
        $reglas['labores_principales'] = ['required', 'array', 'min:1'];
        $opcionesLabores = DB::table('opciones')->where('item_id', $items['labores_principales']->id)->pluck('etiqueta')->all();
        $reglas['labores_principales.*'] = ['required', 'string', 'distinct', 'in:'.implode(',', $opcionesLabores)];
        foreach (self::CLAVES_TEXTO as $clave) {
            $reglas[$clave] = in_array($clave, ['habilidades_tecnicas', 'habilidades_interpersonales', 'reflexion_practica'], true)
                ? ['required', 'string', 'min:1', 'max:3000']
                : ['nullable', 'string', 'max:3000'];
        }
        $datos = $request->validate($reglas);

        if ($datos['actividades_ajenas'] === 'Sí' && blank($datos['detalle_actividades_ajenas'] ?? null)) {
            throw ValidationException::withMessages(['detalle_actividades_ajenas' => 'Especifique las actividades ajenas realizadas.']);
        }
        if ($datos['actividades_ajenas'] !== 'Sí' && filled($datos['detalle_actividades_ajenas'] ?? null)) {
            throw ValidationException::withMessages(['detalle_actividades_ajenas' => 'Este campo solo corresponde si respondió Sí.']);
        }
        if (in_array('Otros (especificar)', $datos['labores_principales'], true) && blank($datos['labores_otros_detalle'] ?? null)) {
            throw ValidationException::withMessages(['labores_otros_detalle' => 'Especifique las otras labores.']);
        }
        if (! in_array('Otros (especificar)', $datos['labores_principales'], true) && filled($datos['labores_otros_detalle'] ?? null)) {
            throw ValidationException::withMessages(['labores_otros_detalle' => 'Este campo solo corresponde si seleccionó Otros.']);
        }

        DB::transaction(function () use ($practica, $plantillaId, $items, $datos) {
            // Serializa envíos concurrentes de la misma práctica sin cambiar el esquema compartido.
            DB::table('practicas')->where('id', $practica->id)->lockForUpdate()->first();
            $respuesta = DB::table('respuestas_instrumento')->where('plantilla_id', $plantillaId)
                ->where('practica_id', $practica->id)->lockForUpdate()->first();
            $respuestaId = $respuesta?->id ?? DB::table('respuestas_instrumento')->insertGetId([
                'plantilla_id' => $plantillaId, 'practica_id' => $practica->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            DB::table('detalles_respuesta')->where('respuesta_id', $respuestaId)->delete();
            $valores = [];
            foreach (self::CLAVES_ESCALA as $clave) $valores[$clave] = $datos[$clave];
            foreach (self::CLAVES_OPCION as $clave) $valores[$clave] = $datos[$clave];
            foreach (self::CLAVES_TEXTO as $clave) $valores[$clave] = $datos[$clave] ?? null;
            $valores['labores_principales'] = $datos['labores_principales'];

            foreach ($valores as $clave => $valor) {
                $item = $items[$clave];
                if ($item->tipo_respuesta === 'texto') {
                    if ($valor !== null && trim($valor) !== '') $this->insertarDetalle($respuestaId, $item->id, null, $valor);
                    continue;
                }
                foreach (is_array($valor) ? $valor : [$valor] as $seleccion) {
                    $opcionId = DB::table('opciones')->where('item_id', $item->id)->where('etiqueta', (string) $seleccion)->value('id');
                    if (! $opcionId && $item->tipo_respuesta === 'escala') {
                        $opcionId = DB::table('opciones')->where('item_id', $item->id)->where('valor_numerico', $seleccion)->value('id');
                    }
                    abort_unless($opcionId, 422, 'La opción seleccionada no pertenece a la encuesta.');
                    $this->insertarDetalle($respuestaId, $item->id, $opcionId, null);
                }
            }
            DB::table('respuestas_instrumento')->where('id', $respuestaId)->update(['fecha_envio' => now(), 'updated_at' => now()]);
        });

        return response()->json(['data' => $this->leerRespuesta($practica->id, $plantillaId)]);
    }

    private function insertarDetalle(int $respuestaId, int $itemId, ?int $opcionId, ?string $texto): void
    {
        DB::table('detalles_respuesta')->insert([
            'respuesta_id' => $respuestaId, 'item_id' => $itemId, 'opcion_id' => $opcionId,
            'texto' => $texto, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function plantillaId(): ?int
    {
        return DB::table('plantillas_instrumento as plantilla')
            ->join('items as item', 'item.plantilla_id', '=', 'plantilla.id')
            ->where('plantilla.instrumento', 'encuesta')->whereNull('plantilla.tipo_practica_id')
            ->where('item.clave', 'satisfaccion_practica')->orderByDesc('plantilla.vigente_desde')
            ->value('plantilla.id');
    }

    private function leerRespuesta(int $practicaId, int $plantillaId): ?array
    {
        $respuesta = DB::table('respuestas_instrumento')->where('practica_id', $practicaId)
            ->where('plantilla_id', $plantillaId)->whereNotNull('fecha_envio')->first();
        if (! $respuesta) return null;
        $detalles = DB::table('detalles_respuesta as detalle')
            ->join('items as item', 'item.id', '=', 'detalle.item_id')
            ->leftJoin('opciones as opcion', 'opcion.id', '=', 'detalle.opcion_id')
            ->where('detalle.respuesta_id', $respuesta->id)
            ->select('item.clave', 'item.tipo_respuesta', 'opcion.etiqueta', 'opcion.valor_numerico', 'detalle.texto')
            ->orderBy('detalle.id')->get()
            ->groupBy('clave');

        $resultado = [];
        foreach ($detalles as $clave => $filas) {
            $item = $filas->first();
            if ($item->tipo_respuesta === 'texto') $resultado[$clave] = $item->texto;
            elseif ($item->tipo_respuesta === 'varias') $resultado[$clave] = $filas->pluck('etiqueta')->values()->all();
            elseif (in_array($clave, self::CLAVES_ESCALA, true)) $resultado[$clave] = (int) $item->valor_numerico;
            else $resultado[$clave] = $item->etiqueta;
        }
        foreach ([...self::CLAVES_ESCALA, ...self::CLAVES_OPCION, ...self::CLAVES_TEXTO, 'labores_principales'] as $clave) {
            $resultado[$clave] ??= in_array($clave, self::CLAVES_ESCALA, true) ? null : (in_array($clave, self::CLAVES_TEXTO, true) ? '' : (in_array($clave, ['labores_principales'], true) ? [] : null));
        }
        return $resultado;
    }
}
