import type { Rol } from '../../core/models/usuario';
import type { OpcionMenu } from './marco';

export const MENUS_POR_ROL: Record<Rol, OpcionMenu[]> = {
  coordinadora: [
    { texto: 'Inicio', icono: 'home', ruta: '/coordinacion' },
    { texto: 'Prácticas', icono: 'work', ruta: '/coordinacion/asignaciones' },
    { texto: 'Lista general', icono: 'list_alt', ruta: '/coordinacion/practicas' },
    { texto: 'Solicitudes', icono: 'inbox', ruta: '/coordinacion/solicitudes' },
    { texto: 'Visitas', icono: 'event', ruta: '/coordinacion/visitas' },
    { texto: 'Informes confidenciales', icono: 'assignment', ruta: '/coordinacion/informes' },
    { texto: 'Dictamen final', icono: 'gavel', ruta: '/coordinacion/dictamenes' },
    { texto: 'Centros de práctica', icono: 'domain', ruta: '/coordinacion/centros' },
    { texto: 'Documentos', icono: 'description', ruta: '/coordinacion/documentos' },
    { texto: 'Estadísticas de acreditación', icono: 'bar_chart', ruta: '/coordinacion/estadisticas-acreditacion' },
  ],
  secretaria: [
    { texto: 'Inicio', icono: 'home', ruta: '/secretaria' },
    { texto: 'Usuarios', icono: 'group', ruta: '/secretaria/usuarios' },
    { texto: 'Nómina de estudiantes', icono: 'table_view', ruta: '/secretaria/nomina' },
    { texto: 'Documentos', icono: 'description', ruta: '/secretaria/documentos' },
  ],
  // El Jefe de Carrera ve y hace todo lo de la Coordinadora y la Secretaría (reunión 4), dentro de su propio marco
  jefe: [
    { texto: 'Inicio', icono: 'home', ruta: '/jefatura' },
    { texto: 'Prácticas', icono: 'work', ruta: '/jefatura/asignaciones' },
    { texto: 'Lista general', icono: 'list_alt', ruta: '/jefatura/practicas' },
    { texto: 'Solicitudes', icono: 'inbox', ruta: '/jefatura/solicitudes' },
    { texto: 'Visitas', icono: 'event', ruta: '/jefatura/visitas' },
    { texto: 'Informes confidenciales', icono: 'assignment', ruta: '/jefatura/informes' },
    { texto: 'Centros de práctica', icono: 'domain', ruta: '/jefatura/centros' },
    { texto: 'Usuarios', icono: 'group', ruta: '/jefatura/usuarios' },
    { texto: 'Nómina de estudiantes', icono: 'table_view', ruta: '/jefatura/nomina' },
    { texto: 'Documentos', icono: 'description', ruta: '/jefatura/documentos' },
    { texto: 'Informe cualitativo', icono: 'forum', ruta: '/jefatura/informe-cualitativo' },
    { texto: 'Visación y actas', icono: 'verified', ruta: '/jefatura/actas' },
    { texto: 'Mallas y prácticas', icono: 'account_tree', ruta: '/jefatura/mallas' },
    { texto: 'Estadísticas de acreditación', icono: 'bar_chart', ruta: '/jefatura/estadisticas-acreditacion' },
  ],
  estudiante: [
    { texto: 'Inicio', icono: 'home', ruta: '/estudiante' },
    { texto: 'Mi bitácora', icono: 'schedule', ruta: '/estudiante/bitacora' },
    { texto: 'Portafolio digital', icono: 'link', ruta: '/estudiante/portafolio' },
    { texto: 'Solicitud de práctica', icono: 'send', ruta: '/estudiante/solicitud' },
    { texto: 'Percepción del centro', icono: 'rate_review', ruta: '/estudiante/percepcion-centro' },
  ],
  // HU-19: el supervisor(a) solo ve los informes que le pidieron
  supervisor: [
    { texto: 'Informes confidenciales', icono: 'assignment', ruta: '/supervisor' },
    { texto: 'Asistencia semanal', icono: 'fact_check', ruta: '/supervisor/asistencia' },
    { texto: 'Alertas', icono: 'add_alert', ruta: '/supervisor/alertas' },

  ],
};

// Título del menú de cada rol; lo usan sus rutas y el perfil, que es común a todos
export const GRUPOS_POR_ROL: Record<Rol, string> = {
  coordinadora: 'Coordinación de Prácticas',
  secretaria: 'Secretaría de Jefatura',
  jefe: 'Jefatura de Carrera',
  estudiante: 'Estudiante',
  supervisor: 'Supervisión de Prácticas',
};
