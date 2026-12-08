<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PercepcionCentroSeeder extends Seeder
{
    /** La versión nueva conserva intactas las plantillas y respuestas históricas. */
    private const VIGENTE_DESDE = '2026-12-08';

    public function run(): void
    {
        DB::transaction(function () {
            $plantillaId = DB::table('plantillas_instrumento')->where('instrumento', 'encuesta')
                ->whereNull('tipo_practica_id')->where('vigente_desde', self::VIGENTE_DESDE)->value('id');
            $plantillaId ??= DB::table('plantillas_instrumento')->insertGetId([
                'tipo_practica_id' => null, 'instrumento' => 'encuesta', 'vigente_desde' => self::VIGENTE_DESDE,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $likertSatisfaccion = ['1 — Nada satisfecho/a', '2', '3', '4', '5 — Muy satisfecho/a'];
            $preguntas = [
                ['satisfaccion_practica', '¿Qué tan satisfecho/a está con su práctica en general?', 'escala', true, $likertSatisfaccion],
                ['satisfaccion_productos', '¿Qué tan satisfecho/a está con la calidad de los productos o resultados de su trabajo?', 'escala', true, $likertSatisfaccion],
                ['satisfaccion_trato', '¿Qué tan satisfecho/a está con el trato recibido en el centro de práctica?', 'escala', true, $likertSatisfaccion],
                ['remuneracion', '¿Recibió pago o remuneración durante su práctica?', 'unica', true, ['Sí', 'No']],
                ['movilizacion', '¿Recibió ayuda para movilización?', 'unica', true, ['Sí', 'No', 'No era necesario por la distancia']],
                ['alimentacion', '¿Recibió ayuda para alimentación?', 'unica', true, ['Sí', 'No', 'No era necesario por la distancia']],
                ['actividades_ajenas', '¿Realizó actividades ajenas a Diseño y Multimedia?', 'unica', true, ['Sí', 'No']],
                ['detalle_actividades_ajenas', 'Si respondió Sí, especifique las actividades ajenas realizadas.', 'texto', false, []],
                ['labores_principales', '¿En qué labores participó principalmente? (Puede seleccionar más de una.)', 'varias', true, ['Diseño gráfico y diagramación', 'Fotografía profesional', 'Producción audiovisual', 'Animación digital', 'Diseño y desarrollo web', 'Publicidad y marketing digital', 'Branding', 'Otros (especificar)']],
                ['labores_otros_detalle', 'Si seleccionó “Otros”, especifique.', 'texto', false, []],
                ['ambiente_laboral', '¿Cómo calificaría el ambiente laboral del centro?', 'escala', true, ['1 — Muy malo', '2', '3', '4', '5 — Excelente']],
                ['comunicacion_equipo', '¿Cómo fue la comunicación con el equipo de trabajo?', 'escala', true, ['1 — Nada fluida y muy poco clara', '2', '3', '4', '5 — Muy fluida y clara']],
                ['valoracion_aportes', '¿En qué medida fueron valorados sus aportes?', 'escala', true, ['1 — No los valoraron', '2', '3', '4', '5 — Los valoraron mucho']],
                ['aprendizajes', '¿Cuánto aprendió durante su práctica?', 'escala', true, ['1 — No aprendí nada', '2', '3', '4', '5 — Aprendí mucho']],
                ['habilidades_tecnicas', '¿Qué habilidades técnicas desarrolló o fortaleció?', 'texto', true, []],
                ['habilidades_interpersonales', '¿Qué habilidades interpersonales desarrolló o fortaleció?', 'texto', true, []],
                ['reflexion_practica', '¿Cuál es su principal reflexión sobre la experiencia de práctica?', 'texto', true, []],
            ];

            foreach ($preguntas as $indice => [$clave, $enunciado, $tipo, $obligatorio, $opciones]) {
                $itemId = DB::table('items')->where('plantilla_id', $plantillaId)->where('clave', $clave)->value('id');
                $itemDatos = [
                    'plantilla_id' => $plantillaId, 'clave' => $clave, 'enunciado' => $enunciado,
                    'tipo_respuesta' => $tipo, 'obligatorio' => $obligatorio, 'orden' => $indice + 1,
                    'updated_at' => now(),
                ];
                if ($itemId) {
                    DB::table('items')->where('id', $itemId)->update($itemDatos);
                } else {
                    $itemId = DB::table('items')->insertGetId([...$itemDatos, 'created_at' => now()]);
                }

                foreach ($opciones as $orden => $etiqueta) {
                    $valorNumerico = in_array($tipo, ['escala', 'unica'], true) && preg_match('/^[1-5](?:\s|$)/', $etiqueta)
                        ? (int) $etiqueta[0]
                        : ($tipo === 'unica' && $etiqueta === 'Sí' ? 1 : ($tipo === 'unica' && $etiqueta === 'No' ? 0 : null));
                    DB::table('opciones')->updateOrInsert(
                        ['item_id' => $itemId, 'orden' => $orden + 1],
                        ['etiqueta' => $etiqueta, 'valor_numerico' => $valorNumerico, 'updated_at' => now()],
                    );
                }
            }
        });
    }
}
