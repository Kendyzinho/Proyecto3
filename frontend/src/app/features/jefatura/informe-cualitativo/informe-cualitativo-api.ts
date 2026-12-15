import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

export type TipoApreciacion = 'fortaleza' | 'debilidad' | 'observacion';

export interface ComentarioCualitativo {
  id: number;
  fuente: string;
  tipo_apreciacion: TipoApreciacion;
  tipo_texto: string;
  estudiante: string;
  practica: string;
  centro: string;
  pregunta: string;
  respuesta: string;
  fecha: string;
}

export interface InformeCualitativoRespuesta {
  periodo: { id: number; nombre: string } | null;
  catalogo: { tipos_apreciacion: { valor: TipoApreciacion; texto: string }[] };
  filtros: { tipo_apreciacion: TipoApreciacion | null };
  data: ComentarioCualitativo[];
}

@Injectable({ providedIn: 'root' })
export class InformeCualitativoApi {
  private readonly http = inject(HttpClient);

  listar(tipoApreciacion: TipoApreciacion | null): Observable<InformeCualitativoRespuesta> {
    return this.http.get<InformeCualitativoRespuesta>('/api/coordinacion/informe-cualitativo', {
      params: this.params(tipoApreciacion),
    });
  }

  exportar(tipoApreciacion: TipoApreciacion | null): Observable<Blob> {
    return this.http.get('/api/coordinacion/informe-cualitativo/exportar', {
      params: this.params(tipoApreciacion),
      responseType: 'blob',
    });
  }

  private params(tipoApreciacion: TipoApreciacion | null): HttpParams {
    let params = new HttpParams();
    if (tipoApreciacion) params = params.set('tipo_apreciacion', tipoApreciacion);
    return params;
  }
}
