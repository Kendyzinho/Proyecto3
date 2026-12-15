# HU-22: comprobación local

La pantalla `/coordinacion/dictamenes` reutiliza Marco y el componente InformeLectura de HU-19. Solo Coordinadora puede consultar y registrar dictámenes. La etiqueta Desaprobar se almacena como `reprobado`, conforme al enum existente.

## Persistencia y reglas

Se reutilizan Practica, Dictamen, Documento, registros_diarios y los instrumentos existentes. No hay nuevas tablas ni migraciones. El resumen utiliza las horas confirmadas calculadas por FichaEstudianteController. Los borradores del supervisor no se exponen.

POST exige resultado, fundamentación no vacía (máximo 5000 caracteres) y confirmación explícita. Un bloqueo transaccional de la práctica serializa los envíos y devuelve 409 si existe cualquier dictamen previo. No hay endpoint de modificación. La autoría proviene de Sanctum. No se generan actas ni historiales.

Pendiente de definición académica: horas mínimas para dictaminar, obligatoriedad de informe y portafolio para cada resultado, estados elegibles y eventual visado de Jefatura. El PDF `02-ficha-practica-coordinadora` menciona terminar o suspender la práctica y un visto bueno posterior; no existe ese bloqueo en el código de dictámenes revisado. No se interpreta la referencia visual como una regla implementada. Los datos faltantes se muestran y no bloquean por criterios inventados. El equipo debe resolver esta dependencia antes de habilitar la funcionalidad en producción.

## Prueba manual

1. Iniciar Laravel y Angular con las conexiones locales habituales. No se requiere migración ni seeder de HU-22.
2. Iniciar sesión como Coordinadora y abrir Dictamen final.
3. Seleccionar una práctica y cotejar datos, horas confirmadas, bitácora, informe enviado y portafolio. Si faltan, la pantalla debe indicarlo.
4. Usar una práctica de prueba: escribir fundamento, elegir Aprobar o Desaprobar y cancelar primero. No debe aparecer ningún dictamen nuevo.
5. Repetir y confirmar. Recargar la pantalla: debe conservarse la resolución y no ofrecer edición.
6. En HeidiSQL, sobre la base a la que esté conectado ese backend, consultar (solo lectura): `SELECT id, practica_id, coordinadora_id, resultado, motivo, fecha, acta_id FROM dictamenes WHERE practica_id = <id>;`. Debe haber una resolución, con acta_id nulo. El historial de la práctica debe permanecer igual.
7. Otros roles deben recibir 403 en los endpoints `/api/coordinacion/dictamenes`, GET y POST `/{practica}`.

## Automatización aislada

`php artisan test --filter=DictamenTest` verifica el nombre configurado y SELECT DATABASE() antes de abrir una transacción en practicas_test. Revierte sus fixtures al terminar y no ejecuta migraciones ni migrate:fresh. Requiere el esquema de pruebas existente.

`npx ng test --watch=false --include='src/app/features/coordinacion/dictamenes/dictamenes.spec.ts'` comprueba antecedentes, confirmación, cancelación y conflictos de concurrencia.
