import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';

import { MotivoAlerta } from '../../../core/models/alerta';

// Estudiante sobre el que el supervisor(a) puede generar una alerta
export interface PracticaSupervisada {
  id: number;
  estudiante: string;
  tipo_practica: string;
  centro: string;
}

export interface AlertaEnviada {
  id: number;
  practica_id: number;
  estudiante: string;
  motivo: MotivoAlerta;
  descripcion: string;
  fecha_generada: string;
  // Vacía mientras Coordinación o Jefatura no la revisan
  fecha_atencion: string | null;
}

export interface AlertasSupervisor {
  practicas: PracticaSupervisada[];
  enviadas: AlertaEnviada[];
}

// El supervisor(a) genera alertas sobre sus estudiantes para Coordinación y Jefatura
@Injectable({ providedIn: 'root' })
export class AlertasSupervisorApi {
  private readonly http = inject(HttpClient);

  listar(): Observable<AlertasSupervisor> {
    return this.http.get<{ data: AlertasSupervisor }>('/api/supervisor/alertas').pipe(map(({ data }) => data));
  }

  generar(practica_id: number, motivo: MotivoAlerta, descripcion: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>('/api/supervisor/alertas', { practica_id, motivo, descripcion });
  }
}
