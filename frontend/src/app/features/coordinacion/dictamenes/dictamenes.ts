import { Component, inject, signal } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { InformeLectura } from '../informes/informe-lectura';
import { RespuestaGuardada } from '../../../core/models/instrumento';

interface Resolucion { resultado: 'aprobado' | 'reprobado'; motivo: string; fecha: string }
interface Resumen {
  estudiante: { nombre: string; rut: string; correo: string };
  practica: { tipo: string; centro: string | null; supervisor: string | null; estado: string | null };
  bitacora: { horas_requeridas: number; horas_confirmadas: number; jornadas: number };
  registros: { id: number; fecha: string; actividades: string | null; validacion: string }[];
  informe: RespuestaGuardada | null;
  portafolio: string | null;
  dictamen: Resolucion | null;
}

@Component({
  selector: 'app-dictamenes',
  imports: [FormsModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatSelectModule, InformeLectura],
  templateUrl: './dictamenes.html',
  styles: `
    :host { display: block; font-family: Inter, sans-serif; }
    .contenido { padding: 24px; }
    .datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
    dt { font-size: 12px; color: #5b6b80; } dd { margin: 4px 0 0; }
    mat-form-field { width: 100%; } .acciones { display: flex; flex-wrap: wrap; gap: 12px; }
    .fundamento { white-space: pre-wrap; overflow-wrap: anywhere; }
    li { margin-bottom: 12px; } .aviso { padding: 16px; background: #f1f5f9; border-radius: 8px; }
  `,
})
export class Dictamenes {
  private readonly http = inject(HttpClient);
  readonly practicas = signal<{ id: number; estudiante: string; tipo: string }[]>([]);
  readonly datos = signal<Resumen | null>(null);
  readonly mensaje = signal('');
  readonly ocupado = signal(false);
  seleccion: number | null = null;
  motivo = '';
  decision: 'aprobado' | 'reprobado' | null = null;

  constructor() {
    this.http.get<{ data: { id: number; estudiante: string; tipo: string }[] }>('/api/coordinacion/dictamenes').subscribe({
      next: r => this.practicas.set(r.data), error: () => this.mensaje.set('No se pudieron cargar las prácticas.'),
    });
  }

  cargar(): void {
    if (this.seleccion === null) return;
    this.datos.set(null); this.decision = null; this.motivo = ''; this.mensaje.set(''); this.ocupado.set(true);
    this.http.get<{ data: Resumen }>(`/api/coordinacion/dictamenes/${this.seleccion}`).subscribe({
      next: r => { this.datos.set(r.data); this.ocupado.set(false); },
      error: () => { this.mensaje.set('No se pudo cargar el resumen.'); this.ocupado.set(false); },
    });
  }

  confirmar(): void {
    if (!this.decision || !this.motivo.trim() || this.ocupado() || this.datos()?.dictamen) return;
    this.ocupado.set(true);
    this.http.post<{ data: Resolucion }>(`/api/coordinacion/dictamenes/${this.seleccion}`, {
      resultado: this.decision, motivo: this.motivo.trim(), confirmado: true,
    }).subscribe({
      next: r => { this.datos.update(d => d ? { ...d, dictamen: r.data } : d); this.decision = null; this.ocupado.set(false); this.mensaje.set('Dictamen registrado correctamente.'); },
      error: (e: HttpErrorResponse) => { this.ocupado.set(false); this.mensaje.set(e.status === 409 ? 'Esta práctica ya tiene un dictamen. Vuelve a cargarla para consultarlo.' : 'No se pudo registrar el dictamen. Revisa la fundamentación e inténtalo nuevamente.'); },
    });
  }

  enlaceSeguro(url: string): boolean { return /^https?:\/\//i.test(url); }

  // "2026-12-08 10:00:00" → "08/12/2026"
  fecha(valor: string): string { return valor ? valor.slice(0, 10).split('-').reverse().join('/') : ''; }

  validacion(valor: string | null): string {
    return valor === 'confirmado' ? 'Confirmado' : valor === 'rechazado' ? 'Rechazado' : 'Por confirmar';
  }

  // "en_curso" → "En curso"
  estado(valor: string | null): string {
    const etiquetas: Record<string, string> = {
      por_revisar: 'Por revisar', devuelta: 'Devuelta', confirmada: 'Confirmada',
      en_curso: 'En curso', finalizada: 'Finalizada', cancelada: 'Cancelada',
    };
    return valor ? etiquetas[valor] ?? valor : 'Sin historial';
  }
}
