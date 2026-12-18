import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

export interface PeriodoEstadisticas { id: number; anio: number; semestre: number; nombre: string }
export interface OpcionesEstadisticas {
  periodos: PeriodoEstadisticas[]; anios: number[]; cohortes: number[]; centros: { id: number; nombre: string }[];
  areas: string[]; generos: string[]; modalidades: string[]; resultados: string[];
}
export interface FiltrosEstadisticas {
  periodos: number[]; anios: number[]; cohortes: number[]; generos: string[]; modalidades: string[];
  centros: number[]; resultados: string[]; remuneraciones: string[]; areas: string[];
  pregunta_grafico?: string; valoraciones: number[];
}
export interface CategoriaEstadistica { clave?: string; nombre: string; cantidad: number; porcentaje: number }
export interface EstadisticasAcreditacion {
  filtros_aplicados: FiltrosEstadisticas;
  periodos: PeriodoEstadisticas[];
  resumen: { practicas_formalizadas: number; encuestas_enviadas: number; cobertura_encuesta_porcentaje: number; dictamenes_finales: number; dictamenes_pendientes: number };
  remuneracion: { si: number; no: number; porcentaje_si: number; respuestas_validas: number; sin_respuesta: number };
  modalidades: CategoriaEstadistica[]; areas: CategoriaEstadistica[];
  satisfaccion: { clave: string; nombre: string; promedio: number | null; respuestas: number; distribucion: { valor: number; cantidad: number; porcentaje: number }[] }[];
  satisfaccion_por_centro: { centro_id: number | null; centro: string; preguntas: Record<string, { promedio: number | null; respuestas: number }> }[];
  reprobacion: { reprobadas: number; aprobadas: number; total: number; pendientes: number; porcentaje: number };
}

@Injectable({ providedIn: 'root' })
export class EstadisticasAcreditacionApi {
  private readonly http = inject(HttpClient);

  opciones(): Observable<OpcionesEstadisticas & { periodo_sugerido_id: number | null }> {
    return this.http.get<OpcionesEstadisticas & { periodo_sugerido_id: number | null }>('/api/coordinacion/estadisticas-acreditacion/opciones');
  }

  cargar(filtros: FiltrosEstadisticas): Observable<{ data: EstadisticasAcreditacion }> {
    return this.http.get<{ data: EstadisticasAcreditacion }>('/api/coordinacion/estadisticas-acreditacion', { params: parametros(filtros) });
  }

  exportar(filtros: FiltrosEstadisticas): Observable<Blob> {
    return this.http.get('/api/coordinacion/estadisticas-acreditacion/exportar', { params: parametros(filtros), responseType: 'blob' });
  }
}

function parametros(filtros: FiltrosEstadisticas): HttpParams {
  let params = new HttpParams();
  for (const [clave, valores] of Object.entries(filtros)) {
    if (valores === undefined || valores === null) continue;
    // Las listas van como clave[]; un texto suelto (pregunta_grafico) va tal cual, no letra por letra
    if (Array.isArray(valores)) {
      for (const valor of valores) params = params.append(`${clave}[]`, String(valor));
    } else {
      params = params.set(clave, String(valores));
    }
  }
  return params;
}

export function descargarMetricas(blob: Blob): void {
  const url = URL.createObjectURL(blob);
  const enlace = document.createElement('a');
  enlace.href = url;
  enlace.download = 'metricas-acreditacion-filtradas.xlsx';
  enlace.click();
  URL.revokeObjectURL(url);
}
