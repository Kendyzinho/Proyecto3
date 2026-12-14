import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

export interface PeriodoEstadisticas { id: number; anio: number; semestre: number; nombre: string }
export interface CategoriaEstadistica { clave?: string; nombre: string; cantidad: number; porcentaje: number }
export interface EstadisticasAcreditacion {
  periodo: PeriodoEstadisticas;
  resumen: { practicas_formalizadas: number; encuestas_enviadas: number; cobertura_encuesta_porcentaje: number; dictamenes_finales: number; dictamenes_pendientes: number };
  remuneracion: { si: number; no: number; porcentaje_si: number; respuestas_validas: number; sin_respuesta: number };
  modalidades: CategoriaEstadistica[];
  areas: CategoriaEstadistica[];
  reprobacion: { reprobadas: number; aprobadas: number; total: number; pendientes: number; porcentaje: number };
}

@Injectable({ providedIn: 'root' })
export class EstadisticasAcreditacionApi {
  private readonly http = inject(HttpClient);

  periodos(): Observable<{ data: PeriodoEstadisticas[]; periodo_sugerido_id: number | null }> {
    return this.http.get<{ data: PeriodoEstadisticas[]; periodo_sugerido_id: number | null }>(
      '/api/coordinacion/estadisticas-acreditacion/periodos',
    );
  }

  cargar(periodoId: number): Observable<{ data: EstadisticasAcreditacion }> {
    return this.http.get<{ data: EstadisticasAcreditacion }>('/api/coordinacion/estadisticas-acreditacion', {
      params: new HttpParams().set('periodo_id', periodoId),
    });
  }

  exportar(periodoId: number): Observable<Blob> {
    return this.http.get('/api/coordinacion/estadisticas-acreditacion/exportar', {
      params: new HttpParams().set('periodo_id', periodoId), responseType: 'blob',
    });
  }
}

export function descargarMetricas(blob: Blob, periodo: PeriodoEstadisticas): void {
  const url = URL.createObjectURL(blob);
  const enlace = document.createElement('a');
  enlace.href = url;
  enlace.download = `metricas-acreditacion-${periodo.anio}-${periodo.semestre}.xlsx`;
  enlace.click();
  URL.revokeObjectURL(url);
}
