import { Component, computed, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatSelectModule } from '@angular/material/select';
import { finalize } from 'rxjs';
import { descargarMetricas, EstadisticasAcreditacionApi, EstadisticasAcreditacion, PeriodoEstadisticas } from './estadisticas-api';

@Component({
  selector: 'app-estadisticas-acreditacion',
  imports: [MatButtonModule, MatFormFieldModule, MatIconModule, MatSelectModule],
  templateUrl: './estadisticas-acreditacion.html',
  styleUrl: './estadisticas-acreditacion.scss',
})
export class EstadisticasAcreditacionComponent {
  private readonly api = inject(EstadisticasAcreditacionApi);
  protected readonly periodos = signal<PeriodoEstadisticas[]>([]);
  protected readonly periodoId = signal<number | null>(null);
  protected readonly datos = signal<EstadisticasAcreditacion | null>(null);
  protected readonly cargando = signal(true);
  protected readonly exportando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly periodo = computed(() => this.periodos().find(p => p.id === this.periodoId()) ?? null);

  constructor() {
    this.api.periodos().subscribe({
      next: (respuesta) => {
        this.periodos.set(respuesta.data);
        const sugerido = respuesta.periodo_sugerido_id ?? respuesta.data[0]?.id ?? null;
        this.periodoId.set(sugerido);
        if (sugerido !== null) this.cargar(sugerido);
        else this.cargando.set(false);
      },
      error: () => { this.error.set('No se pudieron cargar los períodos académicos.'); this.cargando.set(false); },
    });
  }

  protected cambiarPeriodo(id: number): void { this.periodoId.set(id); this.cargar(id); }

  protected exportar(): void {
    const periodo = this.periodo();
    if (!periodo || this.exportando()) return;
    this.exportando.set(true);
    this.api.exportar(periodo.id).pipe(finalize(() => this.exportando.set(false))).subscribe({
      next: blob => descargarMetricas(blob, periodo),
      error: () => this.error.set('No se pudo exportar el resumen del período.'),
    });
  }

  protected ancho(porcentaje: number): string { return `${Math.max(0, Math.min(100, porcentaje))}%`; }

  private cargar(id: number): void {
    this.cargando.set(true); this.error.set(null); this.datos.set(null);
    this.api.cargar(id).pipe(finalize(() => this.cargando.set(false))).subscribe({
      next: respuesta => this.datos.set(respuesta.data),
      error: () => this.error.set('No se pudieron cargar las métricas del período seleccionado.'),
    });
  }
}
