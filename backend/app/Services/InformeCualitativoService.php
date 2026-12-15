<?php

namespace App\Services;

use App\Models\Periodo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InformeCualitativoService
{
    public const TIPOS = [
        ['valor' => 'fortaleza', 'texto' => 'Fortaleza'],
        ['valor' => 'debilidad', 'texto' => 'Debilidad'],
        ['valor' => 'observacion', 'texto' => 'Observación'],
    ];

    public const ENCABEZADOS = ['Fuente', 'Tipo de apreciación', 'Estudiante', 'Práctica', 'Centro', 'Pregunta', 'Respuesta', 'Fecha'];

    public function listar(?Periodo $periodo, ?string $tipoApreciacion = null): Collection
    {
        $consulta = $this->consultaBase($periodo);
        if ($tipoApreciacion !== null && $tipoApreciacion !== '') {
            $consulta->where('item.tipo_apreciacion', $tipoApreciacion);
        }

        return $consulta->orderByDesc('respuesta.fecha_envio')->orderBy('usuario.name')
            ->get()
            ->map(fn ($fila) => $this->serializar($fila))
            ->values();
    }

    public function exportar(?Periodo $periodo, ?string $tipoApreciacion, LectorPlanilla $lector): string
    {
        $filas = $this->listar($periodo, $tipoApreciacion)
            ->map(fn (array $fila) => [
                $fila['fuente'], $fila['tipo_texto'], $fila['estudiante'], $fila['practica'],
                $fila['centro'], $fila['pregunta'], $fila['respuesta'], $fila['fecha'],
            ])->all();

        return $lector->crearPlanillaConEncabezados(self::ENCABEZADOS, $filas);
    }

    private function consultaBase(?Periodo $periodo)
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
            ->leftJoin('centros_practica as centro', 'centro.id', '=', 'supervisor.centro_practica_id')
            ->leftJoin('opciones as opcion', 'opcion.id', '=', 'detalle.opcion_id')
            ->whereNotNull('respuesta.fecha_envio')
            ->whereNotNull('item.tipo_apreciacion')
            ->where(function ($q) {
                $q->whereNotNull('detalle.texto')
                    ->orWhereNotNull('detalle.opcion_id');
            });

        if ($periodo) {
            $consulta->where('habilitacion.periodo_id', $periodo->id);
        }

        return $consulta->select([
            'detalle.id',
            'plantilla.instrumento as fuente',
            'item.tipo_apreciacion',
            'item.enunciado as pregunta',
            'item.tipo_respuesta',
            'detalle.texto',
            'opcion.etiqueta as opcion',
            'opcion.valor_numerico',
            'respuesta.fecha_envio',
            'usuario.name as estudiante',
            'tipo.nombre as practica',
            'centro.razon_social as centro',
        ]);
    }

    private function serializar(object $fila): array
    {
        $respuesta = $fila->texto;
        if ($fila->tipo_respuesta !== 'texto') {
            $respuesta = $fila->opcion;
            if ($fila->valor_numerico !== null) {
                $respuesta = trim(((int) $fila->valor_numerico).' - '.($fila->opcion ?? ''));
            }
        }

        return [
            'id' => (int) $fila->id,
            'fuente' => $this->fuente($fila->fuente),
            'tipo_apreciacion' => $fila->tipo_apreciacion,
            'tipo_texto' => $this->tipoTexto($fila->tipo_apreciacion),
            'estudiante' => $fila->estudiante,
            'practica' => $fila->practica,
            'centro' => $fila->centro ?? '',
            'pregunta' => $fila->pregunta,
            'respuesta' => $respuesta ?? '',
            'fecha' => $fila->fecha_envio ? substr((string) $fila->fecha_envio, 0, 10) : '',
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

    private function tipoTexto(string $tipo): string
    {
        return match ($tipo) {
            'fortaleza' => 'Fortaleza',
            'debilidad' => 'Debilidad',
            'observacion' => 'Observación',
            default => $tipo,
        };
    }
}
