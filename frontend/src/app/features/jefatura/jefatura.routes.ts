import { Routes } from '@angular/router';

import { Marco } from '../../shared/marco/marco';
import { MENUS_POR_ROL } from '../../shared/marco/menus-por-rol';

// Las pantallas de Coordinación y Secretaría se reutilizan tal cual; solo cambia el marco
export default [
  {
    path: '',
    component: Marco,
    data: { grupo: 'Jefatura de Carrera', menu: MENUS_POR_ROL.jefe, adaptable: true },
    children: [
      { path: '', title: 'Inicio', loadComponent: () => import('../coordinacion/inicio').then((m) => m.InicioCoordinacion) },
      {
        path: 'asignaciones',
        title: 'Asignación de prácticas',
        loadComponent: () => import('../coordinacion/asignacion-practicas/asignacion-practicas').then((m) => m.AsignacionPracticas),
      },
      {
        path: 'practicas',
        title: 'Lista general de prácticas',
        loadComponent: () => import('../coordinacion/listado-practicas/listado-practicas').then((m) => m.ListadoPracticas),
      },
      {
        path: 'solicitudes',
        title: 'Solicitudes de práctica',
        loadComponent: () => import('../coordinacion/solicitudes-practica/revision-solicitudes').then((m) => m.RevisionSolicitudes),
      },
      {
        path: 'centros',
        title: 'Centros de práctica',
        loadComponent: () => import('../coordinacion/centros-practica/centros-practica').then((m) => m.CentrosPractica),
      },
      { path: 'visitas', title: 'Visitas técnicas', loadComponent: () => import('../coordinacion/visitas/visitas').then((m) => m.Visitas) },
      { path: 'estadisticas-acreditacion', title: 'Estadísticas de acreditación', loadComponent: () => import('../coordinacion/estadisticas-acreditacion/estadisticas-acreditacion').then((m) => m.EstadisticasAcreditacionComponent) },
      {
        path: 'visitas/:id/pauta',
        title: 'Pauta de la visita',
        loadComponent: () => import('../coordinacion/visitas/pauta-visita').then((m) => m.PautaVisita),
      },
      { path: 'informes', title: 'Informes confidenciales', loadComponent: () => import('../coordinacion/informes/informes').then((m) => m.Informes) },
      {
        path: 'informes/:practica',
        title: 'Informe confidencial',
        loadComponent: () => import('../coordinacion/informes/informe-confidencial').then((m) => m.InformeConfidencial),
      },
      { path: 'usuarios', title: 'Usuarios', loadComponent: () => import('../secretaria/usuarios/usuarios').then((m) => m.Usuarios) },
      { path: 'nomina', title: 'Nómina de estudiantes', loadComponent: () => import('../secretaria/nomina/nomina').then((m) => m.Nomina) },
      { path: 'documentos', title: 'Documentos', loadComponent: () => import('../secretaria/documentos/documentos').then((m) => m.Documentos) },
      { path: 'actas', title: 'Visación y actas', loadComponent: () => import('./actas/actas').then((m) => m.Actas) },
      { path: 'mallas', title: 'Mallas y prácticas', loadComponent: () => import('./mallas/mallas').then((m) => m.Mallas) },
      { path: 'informe-cualitativo', title: 'Informe cualitativo', loadComponent: () => import('./informe-cualitativo/informe-cualitativo').then((m) => m.InformeCualitativo) },
    ],
  },
] satisfies Routes;
