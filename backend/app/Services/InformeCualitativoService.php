<?php

namespace App\Services;

use App\Models\Periodo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InformeCualitativoService
{
    public const FUENTES = [
        ['valor' => 'informe', 'texto' => 'Informe confidencial'],
        ['valor' => 'encuesta', 'texto' => 'Percepción del centro'],
        ['valor' => 'pauta', 'texto' => 'Pauta de visita'],
    ];

    public const ENCABEZADOS = ['Fuente', 'Centro', 'Supervisor(a)', 'Estudiante', 'Práctica', 'Pregunta', 'Respuesta', 'Nota', 'Fecha'];

    public function listar(?Periodo $periodo, array $filtros = []): array
    {
        $filas = $this->consultaBase($periodo, $filtros)
            ->orderByDesc('respuesta.fecha_envio')->orderBy('usuario.name')
            ->get()
            ->map(fn ($fila) => $this->serializar($fila))
            ->values();

        return [
            'data' => $filas,
            'resumen' => $this->resumen($filas),
        ];
    }

    public function catalogo(?Periodo $periodo): array
    {
        $centros = $this->consultaBase($periodo)
            ->whereNotNull('centro.id')
            ->select('centro.id', 'centro.razon_social as nombre')
            ->distinct()->orderBy('centro.razon_social')->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'nombre' => $c->nombre])->values()->all();

        return [
            'centros' => $centros,
            'fuentes' => self::FUENTES,
            'notas' => [1, 2, 3, 4, 5],
        ];
    }

    public function exportar(?Periodo $periodo, array $filtros, LectorPlanilla $lector): string
    {
        $resultado = $this->listar($periodo, $filtros);
        $filas = $resultado['data']
            ->map(fn (array $fila) => [
                $fila['fuente'], $fila['centro'], $fila['supervisor'], $fila['estudiante'],
                $fila['practica'], $fila['pregunta'], $fila['respuesta'], $fila['nota'] ?? '', $fila['fecha'],
            ])->all();

        return $lector->crearPlanillaConEncabezados(self::ENCABEZADOS, $filas);
    }

    private function consultaBase(?Periodo $periodo, array $filtros = [])
    {
        $consulta = DB::table('detalles_respuesta as detalle')
            ->join('respuestas_instrumento as respuesta', 'respuesta.id', '=', 'detalle.respuesta_id')
            ->join('plantillas_instrumento as plantilla', 'plantilla.id', '=', 'respuesta.plantilla_id')
            ->join('items as item', 'item.id', '=', 'detalle.item_id')
            ->join('practicas as practica', 'practica.id', '=', 'respuesta.practica_id')
            ->join('habilitaciones as habilitacion', 'habilitacion.id', '=', 'practica.habilitacion_id')
            ->join('estudiantes as estudiante', 'estudiante.id', '=', 'habilitacion.estudiante_id')
            ->join('users as usuario', 'usuario.id', '=', 'estudiante.user_id')
            ->join('tipos_practica as tipo', 'tipo.id', '=', 'habilitacion.tipo_practica_id')
            ->leftJoin('supervisores as supervisor', 'supervisor.id', '=', 'practica.supervisor_id')
            ->leftJoin('centros_practica as centro', 'centro.id', '=', 'supervisor.centro_id')
            ->leftJoin('opciones as opcion', 'opcion.id', '=', 'detalle.opcion_id')
            ->whereNotNull('respuesta.fecha_envio')
            ->where(function ($q) {
                $q->whereNotNull('detalle.texto')
                    ->orWhereNotNull('detalle.opcion_id');
            });

        if ($periodo) {
            $consulta->where('habilitacion.periodo_id', $periodo->id);
        }
        if (! empty($filtros['centro_id'])) {
            $consulta->where('centro.id', (int) $filtros['centro_id']);
        }
        if (! empty($filtros['fuente'])) {
            $consulta->where('plantilla.instrumento', $filtros['fuente']);
        }
        if (! empty($filtros['nota'])) {
            $consulta->where('item.tipo_respuesta', 'escala')->where('opcion.valor_numerico', (int) $filtros['nota']);
        }

        return $consulta->select([
            'detalle.id',
            'plantilla.instrumento as fuente',
            'item.enunciado as pregunta',
            'item.tipo_respuesta',
            'detalle.texto',
            'opcion.etiqueta as opcion',
            'opcion.valor_numerico',
            'respuesta.fecha_envio',
            'usuario.name as estudiante',
            'tipo.nombre as practica',
            'centro.id as centro_id',
            'centro.razon_social as centro',
            'supervisor.nombre as supervisor',
        ]);
    }

    private function serializar(object $fila): array
    {
        $respuesta = $fila->texto;
        // Solo las preguntas de escala tienen nota; las de sí/no y selección muestran la opción elegida
        $nota = $fila->tipo_respuesta === 'escala' && $fila->valor_numerico !== null ? (int) $fila->valor_numerico : null;
        if ($fila->tipo_respuesta !== 'texto') {
            $respuesta = $nota !== null ? (string) $nota : ($fila->opcion ?? '');
        }

        return [
            'id' => (int) $fila->id,
            'fuente' => $this->fuente($fila->fuente),
            'fuente_valor' => $fila->fuente,
            'centro_id' => $fila->centro_id ? (int) $fila->centro_id : null,
            'centro' => $fila->centro ?? '',
            'supervisor' => $fila->supervisor ?? '',
            'estudiante' => $fila->estudiante,
            'practica' => $fila->practica,
            'pregunta' => $fila->pregunta,
            'respuesta' => $respuesta ?? '',
            'nota' => $nota,
            'fecha' => $fila->fecha_envio ? Carbon::parse($fila->fecha_envio)->format('d/m/Y') : '',
        ];
    }

    private function resumen(Collection $filas): array
    {
        $conNota = $filas->filter(fn ($f) => $f['nota'] !== null);
        $porCentro = $filas->groupBy(fn ($f) => $f['centro'] !== '' ? $f['centro'] : 'Sin centro')
            ->map(function ($grupo, $centro) {
                $notas = $grupo->filter(fn ($f) => $f['nota'] !== null)->pluck('nota');
                return [
                    'centro' => $centro,
                    'total' => $grupo->count(),
                    'promedio' => $notas->isNotEmpty() ? round($notas->avg(), 2) : null,
                ];
            })->sortByDesc(fn ($c) => $c['promedio'] ?? -1)->values()->all();

        $distribucion = collect([1, 2, 3, 4, 5])->map(fn ($nota) => [
            'nota' => $nota,
            'total' => $conNota->where('nota', $nota)->count(),
        ])->all();

        $porPregunta = $conNota->groupBy('pregunta')->map(function ($grupo, $pregunta) {
            return [
                'pregunta' => $pregunta,
                'total' => $grupo->count(),
                'promedio' => round($grupo->avg('nota'), 2),
            ];
        })->sortBy('promedio')->values()->all();

        return [
            'total' => $filas->count(),
            'con_nota' => $conNota->count(),
            'promedio' => $conNota->isNotEmpty() ? round($conNota->avg('nota'), 2) : null,
            'por_centro' => $porCentro,
            'distribucion_notas' => $distribucion,
            'por_pregunta' => $porPregunta,
        ];
    }

    private function fuente(string $instrumento): string
    {
        return match ($instrumento) {
            'informe' => 'Informe confidencial',
            'encuesta' => 'Percepción del centro',
            'pauta' => 'Pauta de visita',
            default => $instrumento,
        };
    }
}
