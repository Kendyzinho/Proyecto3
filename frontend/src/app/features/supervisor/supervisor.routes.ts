import { Routes } from '@angular/router';

import { authGuard } from '../../core/guards/auth-guard';
import { Marco } from '../../shared/marco/marco';
import { MENUS_POR_ROL } from '../../shared/marco/menus-por-rol';

export default [

  // HU-19: el supervisor entra con su cuenta
  {
    path: '',
    canMatch: [authGuard],
    data: { rol: 'supervisor', grupo: 'Supervisión de Prácticas', menu: MENUS_POR_ROL.supervisor, adaptable: true },
    component: Marco,
    children: [
      { path: '', title: 'Informes confidenciales', loadComponent: () => import('./informes/informes-supervisor').then((m) => m.InformesSupervisor) },
      {
        path: 'informes/:practica',
        title: 'Informe confidencial',
        loadComponent: () => import('./informes/informe-supervisor').then((m) => m.InformeSupervisor),
      },
            // HU-26: asistencia semanal 
      {
        path: 'asistencia',
        title: 'Asistencia semanal',
        loadComponent: () => import('./confirmacion-semanal/asistencia-supervisor').then((m) => m.AsistenciaSupervisor),
      },
      {
        path: 'asistencia/:practica/:semana',
        title: 'Confirmar asistencia',
        loadComponent: () => import('./confirmacion-semanal/confirmacion-semanal').then((m) => m.ConfirmacionSemanal),
      },
      // Alertas que el supervisor(a) genera sobre sus estudiantes
      {
        path: 'alertas',
        title: 'Alertas',
        loadComponent: () => import('./alertas/alertas-supervisor').then((m) => m.AlertasSupervisor),
      },
    
    ],
    
  },
  
] satisfies Routes;
