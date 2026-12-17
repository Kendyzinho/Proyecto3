import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

export type FuenteCualitativa = 'informe' | 'encuesta' | 'pauta';

export interface ComentarioCualitativo {
  id: number;
  fuente: string;
  fuente_valor: FuenteCualitativa;
  centro_id: number | null;
  centro: string;
  supervisor: string;
  estudiante: string;
  practica: string;
  pregunta: string;
  respuesta: string;
  nota: number | null;
  fecha: string;
}

export interface ResumenCualitativo {
  total: number;
  con_nota: number;
  promedio: number | null;
  por_centro: { centro: string; total: number; promedio: number | null }[];
  distribucion_notas: { nota: number; total: number }[];
  por_pregunta: { pregunta: string; total: number; promedio: number }[];
}

export interface FiltrosCualitativos {
  centro_id: number | null;
  fuente: FuenteCualitativa | null;
  nota: number | null;
}

export interface InformeCualitativoRespuesta {
  periodo: { id: number; nombre: string } | null;
  catalogo: { centros: { id: number; nombre: string }[]; fuentes: { valor: FuenteCualitativa; texto: string }[]; notas: number[] };
  filtros: FiltrosCualitativos;
  data: ComentarioCualitativo[];
  resumen: ResumenCualitativo;
}

@Injectable({ providedIn: 'root' })
export class InformeCualitativoApi {
  private readonly http = inject(HttpClient);

  listar(filtros: FiltrosCualitativos): Observable<InformeCualitativoRespuesta> {
    return this.http.get<InformeCualitativoRespuesta>('/api/coordinacion/informe-cualitativo', { params: this.params(filtros) });
  }

  exportar(filtros: FiltrosCualitativos): Observable<Blob> {
    return this.http.get('/api/coordinacion/informe-cualitativo/exportar', { params: this.params(filtros), responseType: 'blob' });
  }

  private params(filtros: FiltrosCualitativos): HttpParams {
    let params = new HttpParams();
    if (filtros.centro_id) params = params.set('centro_id', String(filtros.centro_id));
    if (filtros.fuente) params = params.set('fuente', filtros.fuente);
    if (filtros.nota) params = params.set('nota', String(filtros.nota));
    return params;
  }
}
