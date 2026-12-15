<?php

namespace App\Services;

use App\Models\Periodo;
use Illuminate\Support\Facades\DB;

/** Indicadores agregados para HU-24. Todas las consultas quedan limitadas al periodo recibido. */
class EstadisticasAcreditacionService
{
    public function construir(Periodo $periodo): array
    {
        $practicas = DB::table('practicas as p')
            ->join('habilitaciones as h', 'h.id', '=', 'p.habilitacion_id')
            ->where('h.periodo_id', $periodo->id)
            ->whereRaw("(select hp.estado_nuevo from historiales_practica hp where hp.practica_id = p.id order by hp.fecha_hora desc, hp.id desc limit 1) in ('confirmada','en_curso','finalizada')")
            ->select('p.id', 'p.modalidad')->get();

        $ids = $practicas->pluck('id')->all();
        $modalidadLabels = ['presencial' => 'Presencial', 'a_distancia' => 'A distancia', 'mixta' => 'Mixta'];
        $modalidad = collect($modalidadLabels)->map(function (string $label, string $key) use ($practicas) {
            $cantidad = $practicas->where('modalidad', $key)->count();
            return ['clave' => $key, 'nombre' => $label, 'cantidad' => $cantidad, 'porcentaje' => $this->porcentaje($cantidad, $practicas->count())];
        })->values()->all();

        $respuestas = $this->respuestasEnviadas($ids);
        $remuneracion = ['si' => 0, 'no' => 0];
        $areas = [];
        if ($respuestas->isNotEmpty()) {
            $respuestaIds = $respuestas->pluck('id')->all();
            $detalles = DB::table('detalles_respuesta as d')
                ->join('items as i', 'i.id', '=', 'd.item_id')
                ->leftJoin('opciones as o', 'o.id', '=', 'd.opcion_id')
                ->whereIn('d.respuesta_id', $respuestaIds)
                ->whereIn('i.clave', ['remuneracion', 'labores_principales'])
                ->select('d.respuesta_id', 'i.clave', 'o.etiqueta')->get();
            $porRespuesta = $respuestas->keyBy('id');
            $areasPorRespuesta = [];
            foreach ($detalles as $detalle) {
                $respuesta = $porRespuesta[$detalle->respuesta_id];
                if ($detalle->clave === 'remuneracion') {
                    $valor = mb_strtolower(trim((string) $detalle->etiqueta));
                    if (in_array($valor, ['sí', 'si'], true)) $remuneracion['si']++;
                    elseif ($valor === 'no') $remuneracion['no']++;
                } elseif ($detalle->etiqueta !== null && ! isset($areasPorRespuesta[$detalle->respuesta_id][$detalle->etiqueta])) {
                    $areasPorRespuesta[$detalle->respuesta_id][$detalle->etiqueta] = true;
                    $areas[$detalle->etiqueta] = ($areas[$detalle->etiqueta] ?? 0) + 1;
                }
            }
        }

        $validasRemuneracion = $remuneracion['si'] + $remuneracion['no'];
        arsort($areas);
        $areasData = collect($areas)->map(fn (int $cantidad, string $nombre) => [
            'nombre' => $nombre, 'cantidad' => $cantidad,
            'porcentaje' => $this->porcentaje($cantidad, $respuestas->count()),
        ])->values()->all();

        $dictamenes = DB::table('dictamenes as d')
            ->join('practicas as p', 'p.id', '=', 'd.practica_id')
            ->join('habilitaciones as h', 'h.id', '=', 'p.habilitacion_id')
            ->where('h.periodo_id', $periodo->id)->whereIn('p.id', $ids)
            ->whereRaw('d.id = (select d2.id from dictamenes d2 where d2.practica_id = d.practica_id order by d2.fecha desc, d2.id desc limit 1)')
            ->select('d.resultado')->get();
        $reprobadas = $dictamenes->where('resultado', 'reprobado')->count();
        $aprobadas = $dictamenes->where('resultado', 'aprobado')->count();
        $totalDictamenes = $reprobadas + $aprobadas;

        return [
            'periodo' => ['id' => $periodo->id, 'anio' => $periodo->anio, 'semestre' => $periodo->semestre, 'nombre' => $periodo->nombre()],
            'resumen' => [
                'practicas_formalizadas' => $practicas->count(),
                'encuestas_enviadas' => $respuestas->count(),
                'cobertura_encuesta_porcentaje' => $this->porcentaje($respuestas->count(), $practicas->count()),
                'dictamenes_finales' => $totalDictamenes,
                'dictamenes_pendientes' => max(0, $practicas->count() - $totalDictamenes),
            ],
            'remuneracion' => [
                'si' => $remuneracion['si'], 'no' => $remuneracion['no'],
                'porcentaje_si' => $this->porcentaje($remuneracion['si'], $validasRemuneracion),
                'respuestas_validas' => $validasRemuneracion,
                'sin_respuesta' => max(0, $practicas->count() - $validasRemuneracion),
            ],
            'modalidades' => $modalidad,
            'areas' => $areasData,
            'reprobacion' => [
                'reprobadas' => $reprobadas, 'aprobadas' => $aprobadas,
                'total' => $totalDictamenes, 'pendientes' => max(0, $practicas->count() - $totalDictamenes),
                'porcentaje' => $this->porcentaje($reprobadas, $totalDictamenes),
            ],
        ];
    }

    /** Una encuesta vigente más reciente por práctica, considerando versiones históricas de la plantilla. */
    private function respuestasEnviadas(array $practicaIds)
    {
        if ($practicaIds === []) return collect();

        return DB::table('respuestas_instrumento as r')
            ->join('plantillas_instrumento as p', 'p.id', '=', 'r.plantilla_id')
            ->join('items as i', 'i.plantilla_id', '=', 'p.id')
            ->whereIn('r.practica_id', $practicaIds)->whereNotNull('r.fecha_envio')
            ->where('p.instrumento', 'encuesta')->whereNull('p.tipo_practica_id')
            ->where('i.clave', 'remuneracion')
            ->whereRaw("r.id = (select r2.id from respuestas_instrumento r2 join plantillas_instrumento p2 on p2.id = r2.plantilla_id join items i2 on i2.plantilla_id = p2.id where r2.practica_id = r.practica_id and r2.fecha_envio is not null and p2.instrumento = 'encuesta' and p2.tipo_practica_id is null and i2.clave = 'remuneracion' order by r2.fecha_envio desc, r2.id desc limit 1)")
            ->select('r.id', 'r.practica_id', 'r.plantilla_id')->get();
    }

    private function porcentaje(int $numerador, int $denominador): float
    {
        return $denominador === 0 ? 0.0 : round($numerador * 100 / $denominador, 1);
    }
}
