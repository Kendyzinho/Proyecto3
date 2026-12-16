<?php

namespace App\Services;

use App\Models\Periodo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** HU-24: calcula visualizaciones y filas de respaldo desde prácticas y encuestas enviadas. */
class EstadisticasAcreditacionService
{
    private const ESCALAS = [
        'satisfaccion_practica' => 'Satisfacción general',
        'satisfaccion_productos' => 'Satisfacción con productos',
        'satisfaccion_trato' => 'Satisfacción con el trato',
        'ambiente_laboral' => 'Ambiente laboral',
        'comunicacion_equipo' => 'Comunicación del equipo',
        'valoracion_aportes' => 'Valoración de los aportes',
        'aprendizajes' => 'Aprendizajes',
    ];

    public function opciones(): array
    {
        return [
            'periodos' => Periodo::query()->orderBy('anio')->orderBy('semestre')->get()
                ->map(fn (Periodo $p) => ['id' => $p->id, 'anio' => $p->anio, 'semestre' => $p->semestre, 'nombre' => $p->nombre()]),
            'anios' => Periodo::query()->distinct()->orderBy('anio')->pluck('anio'),
            'cohortes' => DB::table('estudiantes')->whereNotNull('anio_ingreso')->distinct()->orderBy('anio_ingreso')->pluck('anio_ingreso'),
            'centros' => DB::table('centros_practica')->whereNull('fecha_baja')->orderBy('nombre')->get(['id', 'nombre']),
            'areas' => DB::table('opciones as o')->join('items as i', 'i.id', '=', 'o.item_id')
                ->join('plantillas_instrumento as p', 'p.id', '=', 'i.plantilla_id')
                ->where('p.instrumento', 'encuesta')->whereNull('p.tipo_practica_id')->where('i.clave', 'labores_principales')
                ->distinct()->orderBy('o.etiqueta')->pluck('o.etiqueta'),
            'generos' => ['hombre', 'mujer', 'otro', 'prefiero_no_contestar', 'no_informado'],
            'modalidades' => ['presencial', 'a_distancia', 'mixta'],
            'resultados' => ['aprobado', 'reprobado', 'pendiente'],
        ];
    }

    /** Filtros seleccionados se aplican en conjunto; valores múltiples dentro de un filtro son inclusivos. */
    public function construir(array $filtros): array
    {
        $periodoIds = $filtros['periodos'] ?? [];
        $periodos = Periodo::query()->whereIn('id', $periodoIds)->orderBy('anio')->orderBy('semestre')->get();

        $consulta = DB::table('practicas as p')
            ->join('habilitaciones as h', 'h.id', '=', 'p.habilitacion_id')
            ->join('estudiantes as e', 'e.id', '=', 'h.estudiante_id')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('supervisores as s', 's.id', '=', 'p.supervisor_id')
            ->leftJoin('centros_practica as c', 'c.id', '=', 's.centro_id')
            ->leftJoin('periodos as pe', 'pe.id', '=', 'h.periodo_id')
            ->leftJoin('dictamenes as d', function ($join) {
                $join->on('d.practica_id', '=', 'p.id')->whereRaw('d.id = (select d2.id from dictamenes d2 where d2.practica_id = p.id order by d2.fecha desc, d2.id desc limit 1)');
            })
            ->whereRaw("(select hp.estado_nuevo from historiales_practica hp where hp.practica_id = p.id order by hp.fecha_hora desc, hp.id desc limit 1) in ('confirmada','en_curso','finalizada')")
            ->select('p.id as practica_id', 'p.modalidad', 'h.periodo_id', 'pe.anio as periodo_anio', 'pe.semestre',
                'e.anio_ingreso', 'e.genero', 'c.id as centro_id', 'c.nombre as centro', 'd.resultado', 'u.name as estudiante');

        if ($periodoIds !== []) $consulta->whereIn('h.periodo_id', $periodoIds);
        if (! empty($filtros['anios'])) $consulta->whereIn('pe.anio', $filtros['anios']);
        if (! empty($filtros['cohortes'])) $consulta->whereIn('e.anio_ingreso', $filtros['cohortes']);
        if (! empty($filtros['generos'])) {
            $generos = $filtros['generos'];
            $consulta->where(function ($q) use ($generos) {
                if (in_array('no_informado', $generos, true)) $q->whereNull('e.genero')->orWhereIn('e.genero', array_values(array_diff($generos, ['no_informado'])));
                else $q->whereIn('e.genero', $generos);
            });
        }
        if (! empty($filtros['modalidades'])) $consulta->whereIn('p.modalidad', $filtros['modalidades']);
        if (! empty($filtros['centros'])) $consulta->whereIn('c.id', $filtros['centros']);
        if (! empty($filtros['resultados'])) {
            $resultados = $filtros['resultados'];
            $consulta->where(function ($q) use ($resultados) {
                if (in_array('pendiente', $resultados, true)) $q->whereNull('d.resultado')->orWhereIn('d.resultado', array_values(array_diff($resultados, ['pendiente'])));
                else $q->whereIn('d.resultado', $resultados);
            });
        }

        $practicas = $consulta->orderBy('pe.anio')->orderBy('pe.semestre')->orderBy('p.id')->get();
        $ids = $practicas->pluck('practica_id')->all();
        $encuestas = $this->encuestas($ids);
        $filas = $practicas->map(function ($practica) use ($encuestas) {
            $encuesta = $encuestas->get($practica->practica_id, []);
            return [
                'practica_id' => $practica->practica_id,
                'periodo' => $practica->periodo_anio.'-'.$practica->semestre,
                'anio_periodo' => $practica->periodo_anio,
                'cohorte' => $practica->anio_ingreso,
                'genero' => $practica->genero ?: 'no_informado',
                'modalidad' => $practica->modalidad,
                'centro_id' => $practica->centro_id,
                'centro' => $practica->centro ?: 'Sin centro',
                'resultado' => $practica->resultado ?: 'pendiente',
                'remuneracion' => $encuesta['remuneracion'] ?? 'sin_respuesta',
                'areas' => $encuesta['areas'] ?? [],
                'escalas' => $encuesta['escalas'] ?? [],
                // La tabla detallada se entrega solo en el archivo de extracción, sin nombre, RUT ni correo.
            ];
        });

        if (! empty($filtros['remuneraciones'])) $filas = $filas->filter(fn ($f) => in_array($f['remuneracion'], $filtros['remuneraciones'], true));
        if (! empty($filtros['areas'])) $filas = $filas->filter(fn ($f) => count(array_intersect($f['areas'], $filtros['areas'])) > 0);
        if (! empty($filtros['valoraciones']) && ! empty($filtros['pregunta_grafico'])) {
            $valoraciones = array_map('intval', $filtros['valoraciones']);
            $filas = $filas->filter(fn ($f) => in_array((int) ($f['escalas'][$filtros['pregunta_grafico']] ?? 0), $valoraciones, true));
        }
        $filas = $filas->values();

        $total = $filas->count();
        $conEncuesta = $filas->filter(fn ($f) => $f['remuneracion'] !== 'sin_respuesta' || $f['areas'] !== [] || $f['escalas'] !== [])->count();
        $remSi = $filas->where('remuneracion', 'Sí')->count();
        $remNo = $filas->where('remuneracion', 'No')->count();
        $areas = $filas->flatMap(fn ($f) => array_unique($f['areas']))->countBy()->sortDesc();
        $modalidades = $this->conteos($filas, 'modalidad', ['presencial' => 'Presencial', 'a_distancia' => 'A distancia', 'mixta' => 'Mixta']);
        $dictamenes = $filas->whereIn('resultado', ['aprobado', 'reprobado']);
        $reprobadas = $dictamenes->where('resultado', 'reprobado')->count();
        $promedios = collect(array_keys(self::ESCALAS))->map(function ($clave) use ($filas) {
            $valores = $filas->map(fn ($f) => $f['escalas'][$clave] ?? null)->filter(fn ($v) => is_numeric($v));
            $distribucion = collect(range(1, 5))->map(function (int $valor) use ($valores) {
                $cantidad = $valores->filter(fn ($respuesta) => (int) $respuesta === $valor)->count();
                return ['valor' => $valor, 'cantidad' => $cantidad, 'porcentaje' => $this->porcentaje($cantidad, $valores->count())];
            })->all();
            return ['clave' => $clave, 'nombre' => self::ESCALAS[$clave], 'promedio' => $valores->isEmpty() ? null : round($valores->avg(), 2), 'respuestas' => $valores->count(), 'distribucion' => $distribucion];
        })->values();
        $centrosSatisfaccion = $filas->groupBy('centro_id')->map(function (Collection $grupo, $centroId) {
            $preguntas = collect(array_keys(self::ESCALAS))->mapWithKeys(function (string $clave) use ($grupo) {
                $valores = $grupo->map(fn ($fila) => $fila['escalas'][$clave] ?? null)->filter(fn ($v) => is_numeric($v));
                return [$clave => ['promedio' => $valores->isEmpty() ? null : round($valores->avg(), 2), 'respuestas' => $valores->count()]];
            });
            return ['centro_id' => $centroId === '' ? null : (int) $centroId, 'centro' => $grupo->first()['centro'], 'preguntas' => $preguntas->all()];
        })->values()->all();

        return [
            'filtros_aplicados' => $filtros,
            'periodos' => $periodos->map(fn (Periodo $p) => ['id' => $p->id, 'anio' => $p->anio, 'semestre' => $p->semestre, 'nombre' => $p->nombre()])->values()->all(),
            'resumen' => [
                'practicas_formalizadas' => $total,
                'encuestas_enviadas' => $conEncuesta,
                'cobertura_encuesta_porcentaje' => $this->porcentaje($conEncuesta, $total),
                'dictamenes_finales' => $dictamenes->count(),
                'dictamenes_pendientes' => $filas->where('resultado', 'pendiente')->count(),
            ],
            'remuneracion' => ['si' => $remSi, 'no' => $remNo, 'porcentaje_si' => $this->porcentaje($remSi, $remSi + $remNo), 'respuestas_validas' => $remSi + $remNo, 'sin_respuesta' => $filas->where('remuneracion', 'sin_respuesta')->count()],
            'modalidades' => $modalidades,
            'areas' => $areas->map(fn ($cantidad, $nombre) => ['nombre' => $nombre, 'cantidad' => $cantidad, 'porcentaje' => $this->porcentaje($cantidad, $conEncuesta)])->values()->all(),
            'satisfaccion' => $promedios->all(),
            'satisfaccion_por_centro' => $centrosSatisfaccion,
            'reprobacion' => ['reprobadas' => $reprobadas, 'aprobadas' => $dictamenes->where('resultado', 'aprobado')->count(), 'total' => $dictamenes->count(), 'pendientes' => $filas->where('resultado', 'pendiente')->count(), 'porcentaje' => $this->porcentaje($reprobadas, $dictamenes->count())],
            'filas_exportacion' => $filas->all(),
        ];
    }

    private function encuestas(array $practicaIds): Collection
    {
        if ($practicaIds === []) return collect();
        $respuestas = DB::table('respuestas_instrumento as r')
            ->join('plantillas_instrumento as p', 'p.id', '=', 'r.plantilla_id')
            ->whereIn('r.practica_id', $practicaIds)->whereNotNull('r.fecha_envio')
            ->where('p.instrumento', 'encuesta')->whereNull('p.tipo_practica_id')
            ->whereRaw('r.id = (select r2.id from respuestas_instrumento r2 join plantillas_instrumento p2 on p2.id = r2.plantilla_id where r2.practica_id = r.practica_id and r2.fecha_envio is not null and p2.instrumento = \'encuesta\' and p2.tipo_practica_id is null order by r2.fecha_envio desc, r2.id desc limit 1)')
            ->select('r.id', 'r.practica_id')->get();
        if ($respuestas->isEmpty()) return collect();
        $detalles = DB::table('detalles_respuesta as d')->join('items as i', 'i.id', '=', 'd.item_id')
            ->leftJoin('opciones as o', 'o.id', '=', 'd.opcion_id')->whereIn('d.respuesta_id', $respuestas->pluck('id'))
            ->select('d.respuesta_id', 'i.clave', 'o.etiqueta', 'o.valor_numerico')->get();
        $porRespuesta = $respuestas->keyBy('id');
        $porPractica = [];
        foreach ($detalles as $d) {
            $practicaId = $porRespuesta[$d->respuesta_id]->practica_id;
            $porPractica[$practicaId] ??= ['areas' => [], 'escalas' => []];
            if ($d->clave === 'remuneracion') $porPractica[$practicaId]['remuneracion'] = $d->etiqueta;
            elseif ($d->clave === 'labores_principales' && $d->etiqueta !== null) $porPractica[$practicaId]['areas'][] = $d->etiqueta;
            elseif (array_key_exists($d->clave, self::ESCALAS)) $porPractica[$practicaId]['escalas'][$d->clave] = (int) $d->valor_numerico;
        }
        return collect($porPractica);
    }

    private function conteos(Collection $filas, string $clave, array $labels): array
    {
        return collect($labels)->map(function ($nombre, $valor) use ($filas, $clave) {
            $cantidad = $filas->where($clave, $valor)->count();
            return ['clave' => $valor, 'nombre' => $nombre, 'cantidad' => $cantidad, 'porcentaje' => $this->porcentaje($cantidad, $filas->count())];
        })->values()->all();
    }

    private function porcentaje(int $numerador, int $denominador): float
    {
        return $denominador === 0 ? 0.0 : round($numerador * 100 / $denominador, 1);
    }
}
