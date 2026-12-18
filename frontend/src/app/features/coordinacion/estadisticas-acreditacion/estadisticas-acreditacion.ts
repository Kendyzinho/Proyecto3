import { Component, computed, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatSelectModule } from '@angular/material/select';
import { TitleCasePipe } from '@angular/common';
import { finalize } from 'rxjs';
import { descargarMetricas, EstadisticasAcreditacionApi, EstadisticasAcreditacion, FiltrosEstadisticas, OpcionesEstadisticas } from './estadisticas-api';

@Component({
  selector: 'app-estadisticas-acreditacion',
  imports: [MatButtonModule, MatFormFieldModule, MatIconModule, MatSelectModule, TitleCasePipe],
  templateUrl: './estadisticas-acreditacion.html',
  styleUrl: './estadisticas-acreditacion.scss',
})
export class EstadisticasAcreditacionComponent {
  private readonly api = inject(EstadisticasAcreditacionApi);
  protected readonly opciones = signal<OpcionesEstadisticas | null>(null);
  protected readonly filtros = signal<FiltrosEstadisticas>(filtrosVacios());
  protected readonly datos = signal<EstadisticasAcreditacion | null>(null);
  protected readonly cargando = signal(true);
  protected readonly exportando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly preguntaSeleccionada = signal('');
  protected readonly tituloPeriodos = computed(() => {
    const periodos = this.datos()?.periodos ?? [];
    return periodos.length ? periodos.map(p => p.nombre).join(', ') : 'Todos los períodos';
  });
  protected readonly preguntaActiva = computed(() => {
    const datos = this.datos();
    return datos?.satisfaccion.find(p => p.clave === this.preguntaSeleccionada()) ?? datos?.satisfaccion[0] ?? null;
  });
  protected readonly centrosPregunta = computed(() => {
    const clave = this.preguntaActiva()?.clave;
    if (!clave) return [];
    return (this.datos()?.satisfaccion_por_centro ?? [])
      .map(c => ({ centro: c.centro, centro_id: c.centro_id, ...(c.preguntas[clave] ?? { promedio: null, respuestas: 0 }) }))
      .filter(c => c.respuestas > 0)
      .sort((a, b) => (b.promedio ?? 0) - (a.promedio ?? 0));
  });

  constructor() {
    this.api.opciones().subscribe({
      next: opciones => {
        const { periodo_sugerido_id, ...catalogos } = opciones;
        this.opciones.set(catalogos);
        // La vista abre en el período actual; después permite selección múltiple o consultar todos.
        this.filtros.update(f => ({ ...f, periodos: periodo_sugerido_id ? [periodo_sugerido_id] : [] }));
        this.aplicar();
      },
      error: () => { this.error.set('No se pudieron cargar las opciones de filtros.'); this.cargando.set(false); },
    });
  }

  protected cambiar<K extends keyof FiltrosEstadisticas>(clave: K, valor: FiltrosEstadisticas[K]): void {
    this.filtros.update(actual => ({ ...actual, [clave]: valor }));
  }

  protected aplicar(): void {
    this.cargando.set(true); this.error.set(null); this.datos.set(null);
    this.api.cargar(this.filtros()).pipe(finalize(() => this.cargando.set(false))).subscribe({
      next: respuesta => {
        this.datos.set(respuesta.data);
        if (!respuesta.data.satisfaccion.some(p => p.clave === this.preguntaSeleccionada())) {
          this.preguntaSeleccionada.set(respuesta.data.satisfaccion[0]?.clave ?? '');
        }
      },
      error: () => this.error.set('No se pudieron cargar las métricas con los filtros seleccionados.'),
    });
  }

  protected limpiar(): void {
    this.filtros.set(filtrosVacios());
    this.aplicar();
  }

  protected exportar(): void {
    if (this.exportando() || !this.datos()) return;
    this.exportando.set(true);
    this.api.exportar(this.filtros()).pipe(finalize(() => this.exportando.set(false))).subscribe({
      next: blob => descargarMetricas(blob),
      error: () => this.error.set('No se pudo exportar la extracción filtrada.'),
    });
  }

  protected seleccionarPregunta(clave: string): void {
    if (this.preguntaSeleccionada() === clave) return;
    this.preguntaSeleccionada.set(clave);
    if (this.filtros().valoraciones.length) {
      this.filtros.update(actual => ({ ...actual, pregunta_grafico: undefined, valoraciones: [] }));
      this.aplicar();
    }
  }

  protected filtrarValoracion(clave: string, valor: number): void {
    this.preguntaSeleccionada.set(clave);
    const actual = this.filtros();
    const previas = actual.pregunta_grafico === clave ? actual.valoraciones : [];
    const valoraciones = previas.includes(valor) ? previas.filter(item => item !== valor) : [...previas, valor];
    this.filtros.set({ ...actual, pregunta_grafico: valoraciones.length ? clave : undefined, valoraciones });
    this.aplicar();
  }

  protected alternarFiltroGrafico(clave: 'modalidades' | 'areas' | 'remuneraciones' | 'resultados' | 'centros', valor: string | number): void {
    const actual = this.filtros();
    const seleccion = [...actual[clave]] as (string | number)[];
    const existe = seleccion.includes(valor);
    const nuevos = existe ? seleccion.filter(item => item !== valor) : [...seleccion, valor];
    this.filtros.set({ ...actual, [clave]: nuevos } as FiltrosEstadisticas);
    this.aplicar();
  }

  protected graficoActivo(clave: 'modalidades' | 'areas' | 'remuneraciones' | 'resultados' | 'centros', valor: string | number): boolean {
    return (this.filtros()[clave] as (string | number)[]).includes(valor);
  }

  // Números con coma decimal: 3.33 → "3,3"
  protected numero(valor: number | null): string {
    return valor === null ? '—' : valor.toLocaleString('es-CL', { maximumFractionDigits: 1 });
  }

  protected ancho(porcentaje: number): string { return `${Math.max(0, Math.min(100, porcentaje))}%`; }
  protected porcentajeCuenta(cantidad: number, total: number): number { return total ? Math.max(0, Math.min(100, cantidad * 100 / total)) : 0; }
  // Gráfico circular de remuneración: verde remunerada, rojo no remunerada, gris sin respuesta
  protected estiloTorta(si: number, no: number, sinRespuesta: number): string {
    const total = si + no + sinRespuesta;
    if (!total) return 'conic-gradient(#e2e8f0 0 100%)';
    const corteSi = si * 100 / total;
    const corteNo = (si + no) * 100 / total;
    return `conic-gradient(#15803d 0 ${corteSi}%, #b91c1c ${corteSi}% ${corteNo}%, #cbd5e1 ${corteNo}% 100%)`;
  }
  protected anchoLikert(promedio: number | null): string { return `${promedio === null ? 0 : Math.max(0, Math.min(100, promedio * 20))}%`; }
  // La columna más alta ocupa todo el alto; las demás en proporción
  protected altoColumna(cantidad: number, distribucion: { cantidad: number }[]): string {
    const mayor = Math.max(...distribucion.map(p => p.cantidad), 0);
    return `${mayor ? cantidad * 100 / mayor : 0}%`;
  }
}

function filtrosVacios(): FiltrosEstadisticas {
  return { periodos: [], anios: [], cohortes: [], generos: [], modalidades: [], centros: [], resultados: [], remuneraciones: [], areas: [], valoraciones: [] };
}
