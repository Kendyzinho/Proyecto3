import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';

export type ResultadoDictamen = 'aprobado' | 'reprobado';

// Dictamen de la Coordinadora que falta visar
export interface DictamenPendiente {
  id: number;
  practica_id: number;
  rut: string | null;
  estudiante: string;
  tipo_practica: string;
  periodo: string;
  centro: string | null;
  resultado: ResultadoDictamen;
  motivo: string | null;
  coordinadora: string;
  fecha: string;
}

export interface Acta {
  id: number;
  fecha_visacion: string;
  jefe: string;
  total: number;
  aprobados: number;
  reprobados: number;
  // Vacíos mientras el acta está vigente
  anulada_en: string | null;
  anulada_por: string | null;
  motivo_anulacion: string | null;
}

export interface RespuestaFirma {
  data: string | null;
  message: string;
}

export const RESULTADOS: Record<ResultadoDictamen, { texto: string; clase: string }> = {
  aprobado: { texto: 'Aprobado', clase: 'estado--exito' },
  reprobado: { texto: 'Reprobado', clase: 'estado--error' },
};

// HU-23: visación y actas (solo Jefe de Carrera)
@Injectable({ providedIn: 'root' })
export class ActasApi {
  private readonly http = inject(HttpClient);

  pendientes(): Observable<DictamenPendiente[]> {
    return this.http.get<{ data: DictamenPendiente[] }>('/api/actas/pendientes').pipe(map(({ data }) => data));
  }

  emitidas(): Observable<Acta[]> {
    return this.http.get<{ data: Acta[] }>('/api/actas').pipe(map(({ data }) => data));
  }

  visar(dictamenes: number[], password: string): Observable<{ data: Acta; message: string }> {
    return this.http.post<{ data: Acta; message: string }>('/api/actas', { dictamenes, password });
  }

  // Imagen lista para mostrar; null si no ha subido ninguna
  firma(): Observable<string | null> {
    return this.http.get<RespuestaFirma>('/api/actas/firma').pipe(map(({ data }) => data));
  }

  subirFirma(archivo: File): Observable<RespuestaFirma> {
    const datos = new FormData();
    datos.append('firma', archivo);
    return this.http.post<RespuestaFirma>('/api/actas/firma', datos);
  }

  quitarFirma(): Observable<RespuestaFirma> {
    return this.http.delete<RespuestaFirma>('/api/actas/firma');
  }

  anular(acta: number, motivo: string, password: string): Observable<{ data: Acta; message: string }> {
    return this.http.post<{ data: Acta; message: string }>(`/api/actas/${acta}/anular`, { motivo, password });
  }

  pdf(acta: number): Observable<Blob> {
    return this.http.get(`/api/actas/${acta}/pdf`, { responseType: 'blob' });
  }
}
