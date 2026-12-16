<?php

use App\Http\Controllers\ActaController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\PortafolioController;
use App\Http\Controllers\AsignacionPracticaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarioPracticaController;
use App\Http\Controllers\CentroPracticaController;
use App\Http\Controllers\DocumentoController;
use App\Http\Controllers\EstadisticasAcreditacionController;
use App\Http\Controllers\FichaEstudianteController;
use App\Http\Controllers\FirmaController;
use App\Http\Controllers\InformeCualitativoController;
use App\Http\Controllers\ListadoPracticasController;
use App\Http\Controllers\MallaController;
use App\Http\Controllers\InformeConfidencialController;
use App\Http\Controllers\NominaController;
use App\Http\Controllers\PracticaExcepcionalController;
use App\Http\Controllers\PautaVisitaController;
use App\Http\Controllers\PercepcionCentroController;
use App\Http\Controllers\SolicitudPracticaController;
use App\Http\Controllers\SupervisorAlertaController;
use App\Http\Controllers\SupervisorInformeController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VisitaTecnicaController;
use App\Models\Periodo;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ConfirmacionSemanalController;
use App\Http\Controllers\AlertaController;




// HU-01: máximo 6 intentos por minuto para frenar ataques de fuerza bruta
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

// HU-02: recuperación de contraseña sin sesión iniciada
Route::post('/recuperar-contrasena', [AuthController::class, 'solicitarRecuperacion'])->middleware('throttle:6,1');
Route::post('/restablecer-contrasena', [AuthController::class, 'restablecerContrasena'])->middleware('throttle:6,1');


Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('rol:coordinadora')->prefix('coordinacion/dictamenes')->group(function () {
        Route::get('/', [\App\Http\Controllers\DictamenController::class, 'index']);
        Route::get('/{practica}', [\App\Http\Controllers\DictamenController::class, 'show'])->whereNumber('practica');
        Route::post('/{practica}', [\App\Http\Controllers\DictamenController::class, 'store'])->whereNumber('practica');
    });
    Route::middleware('rol:estudiante')->group(function () {
        // HU-13: registro diario de asistencia, actividades, inasistencias y progreso.
        Route::get('/estudiante/bitacora', [BitacoraController::class, 'index']);
        Route::get('/estudiante/practicas/{practica}/bitacora', [BitacoraController::class, 'show']);
        Route::put('/estudiante/practicas/{practica}/bitacora/{fecha}', [BitacoraController::class, 'guardar']);
        Route::get('/estudiante/portafolios', [PortafolioController::class, 'index']);
        Route::put('/estudiante/practicas/{practica}/portafolio', [PortafolioController::class, 'update']);
        Route::get('/estudiante/percepciones-centro', [PercepcionCentroController::class, 'index']);
        Route::put('/estudiante/practicas/{practica}/percepcion-centro', [PercepcionCentroController::class, 'store']);
    });
    // El Jefe de Carrera puede hacer todo lo que hacen la Coordinadora y la Secretaría (reunión 4)
    // HU-17: expediente de consulta para Coordinación, Jefatura y Secretaría (Acta 5).
    // Las rutas de gestión siguen limitadas a Coordinación y Jefatura.
    Route::middleware('rol:coordinadora,jefe,secretaria')->prefix('coordinacion')->group(function () {
        Route::get('/practicas/{practica}/ficha', [FichaEstudianteController::class, 'show']);
        Route::get('/practicas/{practica}/documentos/{tipo}', [DocumentoController::class, 'descargar']);
        // En la ficha, Secretaría puede consultar alertas; solo Coordinación/Jefatura las atienden.
        Route::get('/practicas/{practica}/alertas', [AlertaController::class, 'dePractica'])->whereNumber('practica');
    });
    Route::middleware('rol:coordinadora,jefe')->prefix('coordinacion')->group(function () {
        // HU-24: indicadores agregados y exportación para acreditación, filtrados por período.
        Route::get('/estadisticas-acreditacion/periodos', [EstadisticasAcreditacionController::class, 'periodos']);
        Route::get('/estadisticas-acreditacion/opciones', [EstadisticasAcreditacionController::class, 'opciones']);
        Route::get('/estadisticas-acreditacion', [EstadisticasAcreditacionController::class, 'show']);
        Route::get('/estadisticas-acreditacion/exportar', [EstadisticasAcreditacionController::class, 'exportar']);
        // HU-17: expediente consolidado de una práctica para Coordinación y Jefatura.
        Route::get('/metricas', [PracticaExcepcionalController::class, 'metricas']);
        Route::get('/practicas-excepcionales/catalogo', [PracticaExcepcionalController::class, 'catalogo']);
        Route::post('/practicas-excepcionales', [PracticaExcepcionalController::class, 'store']);

        // HU-08: asignación de prácticas laborales por perfil.
        Route::get('/asignaciones/habilitaciones', [AsignacionPracticaController::class, 'habilitaciones']);
        Route::get('/asignaciones/habilitaciones/{habilitacion}/centros', [AsignacionPracticaController::class, 'centros']);
        Route::put('/asignaciones/habilitaciones/{habilitacion}/areas', [AsignacionPracticaController::class, 'actualizarAreas']);
        Route::post('/asignaciones', [AsignacionPracticaController::class, 'asignar']);

        // Fechas y horario de las prácticas confirmadas (Art. 17)
        Route::get('/calendarios', [CalendarioPracticaController::class, 'index']);
        // HU-14: alertas de la práctica en la ficha del estudiante
        Route::post('/alertas/{alerta}/atender', [AlertaController::class, 'atender'])->whereNumber('alerta');
        Route::put('/calendarios/{practica}', [CalendarioPracticaController::class, 'update']);

        Route::get('/practicas', [ListadoPracticasController::class, 'index']);
        Route::get('/practicas/exportar', [ListadoPracticasController::class, 'exportar']);

        Route::get('/informe-cualitativo', [InformeCualitativoController::class, 'index']);
        Route::get('/informe-cualitativo/exportar', [InformeCualitativoController::class, 'exportar']);

        // HU-15: agenda de visitas técnicas
        Route::get('/visitas', [VisitaTecnicaController::class, 'index']);
        Route::get('/visitas/centros-sin-visita', [VisitaTecnicaController::class, 'sinVisita']);
        Route::get('/visitas/practicas-disponibles', [VisitaTecnicaController::class, 'disponibles']);
        Route::post('/visitas', [VisitaTecnicaController::class, 'store']);
        Route::put('/visitas/{visita}', [VisitaTecnicaController::class, 'update'])->whereNumber('visita');
        Route::post('/visitas/{visita}/cancelar', [VisitaTecnicaController::class, 'cancelar'])->whereNumber('visita');

        // HU-16: pauta de la visita, una por práctica
        Route::get('/visitas/{visita}/pautas', [PautaVisitaController::class, 'index'])->whereNumber('visita');
        Route::put('/visitas/{visita}/pautas/{practica}', [PautaVisitaController::class, 'update'])->whereNumber(['visita', 'practica']);
        Route::get('/practicas/{practica}/pautas', [PautaVisitaController::class, 'dePractica'])->whereNumber('practica');

        // HU-19: informe confidencial del supervisor(a)
        Route::get('/informes', [InformeConfidencialController::class, 'index']);
        Route::post('/informes/{practica}/solicitar', [InformeConfidencialController::class, 'solicitar'])->whereNumber('practica');
        Route::get('/informes/{practica}', [InformeConfidencialController::class, 'show'])->whereNumber('practica');
    });
    // HU-19: el supervisor(a) externo entra con su cuenta y solo ve los informes de sus prácticas
    Route::middleware('rol:supervisor')->prefix('supervisor')->group(function () {
        Route::get('/informes', [SupervisorInformeController::class, 'index']);
        Route::get('/informes/{practica}', [SupervisorInformeController::class, 'show'])->whereNumber('practica');
        Route::put('/informes/{practica}', [SupervisorInformeController::class, 'update'])->whereNumber('practica');

        // HU-26: asistencia semanal de sus estudiantes
        Route::get('/asistencia', [ConfirmacionSemanalController::class, 'index']);
        Route::get('/asistencia/{practica}/{semana}', [ConfirmacionSemanalController::class, 'show'])
            ->whereNumber('practica')->where('semana', '\d{4}-\d{2}-\d{2}');
        Route::post('/asistencia/{practica}/{semana}', [ConfirmacionSemanalController::class, 'store'])
            ->whereNumber('practica')->where('semana', '\d{4}-\d{2}-\d{2}');

        // Alertas que genera el supervisor(a) sobre sus estudiantes
        Route::get('/alertas', [SupervisorAlertaController::class, 'index']);
        Route::post('/alertas', [SupervisorAlertaController::class, 'store'])->middleware('throttle:10,1');
    });
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    // HU-14: campana de notificaciones; cada rol recibe lo suyo
    Route::get('/notificaciones', [AlertaController::class, 'notificaciones']);
    Route::put('/me/password', [AuthController::class, 'cambiarContrasena'])->middleware('throttle:6,1');

    // HU-19: el supervisor(a) externo no entra a estas rutas (cada controlador revisa además el rol exacto)
    Route::middleware('rol:estudiante,secretaria,coordinadora,jefe')->group(function () {
        // HU-09: solicitud profesional del estudiante y revisión por Coordinación.
        Route::get('/practicas/solicitud-profesional', [SolicitudPracticaController::class, 'estudiante']);
        Route::post('/practicas/solicitud-profesional', [SolicitudPracticaController::class, 'guardar']);
        Route::get('/solicitudes-practica', [SolicitudPracticaController::class, 'bandeja']);
        Route::post('/practicas/{practica}/decision', [SolicitudPracticaController::class, 'decidir']);
    });

    Route::get('/periodos/actual', function () {
        $periodo = Periodo::actual();

        return response()->json($periodo ? ['id' => $periodo->id, 'nombre' => $periodo->nombre()] : null);
    });

    // HU-05: cuentas de usuario (Secretaria de Jefatura y Jefe de Carrera).
    Route::middleware('rol:secretaria,jefe')->prefix('usuarios')->group(function () {
        Route::get('/', [UsuarioController::class, 'index']);
        Route::post('/', [UsuarioController::class, 'store']);
        Route::put('/{usuario}', [UsuarioController::class, 'update']);
        Route::post('/{usuario}/desactivar', [UsuarioController::class, 'desactivar']);
        Route::post('/{usuario}/reactivar', [UsuarioController::class, 'reactivar']);
    });
    // HU-06: mallas y prácticas (Jefe de Carrera)
    Route::middleware('rol:jefe')->group(function () {
        Route::get('/mallas', [MallaController::class, 'index']);
        Route::post('/mallas', [MallaController::class, 'store']);
        Route::post('/mallas/{malla}/publicar', [MallaController::class, 'publicar']);
        Route::post('/mallas/{malla}/practicas', [MallaController::class, 'agregarPractica']);
        Route::put('/tipos-practica/{tipo}', [MallaController::class, 'editarPractica']);
        Route::delete('/tipos-practica/{tipo}', [MallaController::class, 'quitarPractica']);
    });

    // HU-23: visación en lote y actas digitales (Jefe de Carrera)
    Route::middleware('rol:jefe')->prefix('actas')->group(function () {
        Route::get('/', [ActaController::class, 'index']);
        Route::get('/pendientes', [ActaController::class, 'pendientes']);
        // Pide la clave: máximo 6 intentos por minuto
        Route::post('/', [ActaController::class, 'store'])->middleware('throttle:6,1');
        Route::get('/firma', [FirmaController::class, 'show']);
        Route::post('/firma', [FirmaController::class, 'store']);
        Route::delete('/firma', [FirmaController::class, 'destroy']);
        // También pide la clave
        Route::post('/{acta}/anular', [ActaController::class, 'anular'])->whereNumber('acta')->middleware('throttle:6,1');
        Route::get('/{acta}/pdf', [ActaController::class, 'pdf'])->whereNumber('acta');
        Route::get('/{acta}/planilla', [ActaController::class, 'planilla'])->whereNumber('acta');
    });

    // HU-07: nómina de estudiantes (Secretaria de Jefatura y Jefe de Carrera)
    Route::middleware('rol:secretaria,jefe')->prefix('nomina')->group(function () {
        Route::get('/', [NominaController::class, 'index']);
        Route::get('/catalogo', [NominaController::class, 'catalogo']);
        Route::get('/plantilla', [NominaController::class, 'plantilla']);
        Route::get('/exportar', [NominaController::class, 'exportar']);
        Route::post('/revisar', [NominaController::class, 'revisar']);
        Route::post('/confirmar', [NominaController::class, 'confirmar']);
        Route::get('/estudiantes', [NominaController::class, 'buscar']);
        Route::post('/estudiantes', [NominaController::class, 'agregar']);
    });

    // HU-10: documentos de prácticas y acuerdos de colaboración.
    Route::middleware('rol:secretaria,coordinadora,jefe')->group(function () {
        Route::get('/documentos', [DocumentoController::class, 'index']);
        Route::get('/practicas/{practica}/documentos', [DocumentoController::class, 'show']);
        Route::get('/practicas/{practica}/documentos/{tipo}', [DocumentoController::class, 'descargar']);
        Route::post('/practicas/{practica}/documentos/enviar', [DocumentoController::class, 'enviar']);
        Route::post('/centros/{centro}/acuerdo', [DocumentoController::class, 'guardarAcuerdo']);
        Route::post('/centros/{centro}/acuerdo/borrador', [DocumentoController::class, 'borradorAcuerdo']);
        Route::get('/acuerdos/{acuerdo}/archivo', [DocumentoController::class, 'archivoAcuerdo']);
    });

    // HU-19: el catálogo de centros es interno; un supervisor(a) externo no ve otros centros (Art. 28)
    Route::middleware('rol:estudiante,secretaria,coordinadora,jefe')->group(function () {
        // HU-12: catálogo de centros; las mutaciones y bajas verifican rol coordinadora o jefe.
        Route::get('/areas', [CentroPracticaController::class, 'areas']);
        Route::post('/areas', [CentroPracticaController::class, 'storeArea']);
        Route::get('/periodos', [CentroPracticaController::class, 'periodos']);
        Route::get('/centros-practica', [CentroPracticaController::class, 'index']);
        Route::get('/centros-practica/{centroPractica}', [CentroPracticaController::class, 'show']);
        Route::post('/centros-practica', [CentroPracticaController::class, 'store']);
        Route::put('/centros-practica/{centroPractica}', [CentroPracticaController::class, 'update']);
        Route::post('/centros-practica/{centroPractica}/dar-de-baja', [CentroPracticaController::class, 'darDeBaja']);
        Route::post('/centros-practica/{centroPractica}/reactivar', [CentroPracticaController::class, 'reactivar']);
        Route::post('/centros-practica/{centroPractica}/supervisores', [CentroPracticaController::class, 'storeSupervisor']);
        // Asignar o crear un supervisor(a) desde la ficha del centro, reutilizando su cuenta si ya existe
        Route::get('/centros-practica/{centroPractica}/supervisores/cuenta', [CentroPracticaController::class, 'cuentaSupervisor']);
        Route::get('/centros-practica/{centroPractica}/supervisores/cuentas', [CentroPracticaController::class, 'buscarCuentasSupervisor']);
        Route::post('/centros-practica/{centroPractica}/supervisores/asignar', [CentroPracticaController::class, 'asignarSupervisor']);
        Route::post('/centros-practica/{centroPractica}/supervisores/{supervisor}/activar', [CentroPracticaController::class, 'activarSupervisor']);
        Route::post('/centros-practica/{centroPractica}/supervisores/{supervisor}/dar-de-baja', [CentroPracticaController::class, 'darDeBajaSupervisor']);
    });
});
