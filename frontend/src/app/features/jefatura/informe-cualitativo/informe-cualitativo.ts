import { Component, computed, effect, inject, signal, viewChild } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatPaginator, MatPaginatorModule } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatTableDataSource, MatTableModule } from '@angular/material/table';

import { descargar } from '../../secretaria/nomina/nomina-api';
import { ComentarioCualitativo, FiltrosCualitativos, FuenteCualitativa, InformeCualitativoApi, InformeCualitativoRespuesta } from './informe-cualitativo-api';

@Component({
  selector: 'app-informe-cualitativo',
  imports: [MatButtonModule, MatFormFieldModule, MatIconModule, MatPaginatorModule, MatSelectModule, MatTableModule],
  templateUrl: './informe-cualitativo.html',
  styleUrl: './informe-cualitativo.scss',
})
export class InformeCualitativo {
  private readonly api = inject(InformeCualitativoApi);

  protected readonly columnas = ['centro', 'fuente', 'estudiante', 'pregunta', 'respuesta', 'nota', 'fecha'];
  protected readonly respuesta = signal<InformeCualitativoRespuesta | null>(null);
  protected readonly centroId = signal<number | null>(null);
  protected readonly fuente = signal<FuenteCualitativa | null>(null);
  protected readonly nota = signal<number | null>(null);
  protected readonly ordenCentro = signal<'mejores' | 'peores' | null>(null);
  protected readonly cargando = signal(true);
  protected readonly exportando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly filas = new MatTableDataSource<ComentarioCualitativo>([]);
  private readonly paginador = viewChild(MatPaginator);

  protected readonly periodo = computed(() => this.respuesta()?.periodo ?? null);
  protected readonly catalogo = computed(() => this.respuesta()?.catalogo);
  protected readonly resumen = computed(() => this.respuesta()?.resumen);
  protected readonly total = computed(() => this.respuesta()?.data.length ?? 0);
  protected readonly filtros = computed<FiltrosCualitativos>(() => ({ centro_id: this.centroId(), fuente: this.fuente(), nota: this.nota() }));
  protected readonly centrosOrdenados = computed(() => {
    const lista = [...(this.resumen()?.por_centro ?? [])];
    const orden = this.ordenCentro();
    if (orden === 'mejores') lista.sort((a, b) => (b.promedio ?? -1) - (a.promedio ?? -1));
    if (orden === 'peores') lista.sort((a, b) => (a.promedio ?? 99) - (b.promedio ?? 99));
    return lista;
  });

  constructor() {
    this.cargar();
    effect(() => { this.filas.data = this.respuesta()?.data ?? []; });
    effect(() => { this.filas.paginator = this.paginador() ?? null; });
  }

  protected cargar(): void {
    this.cargando.set(true);
    this.error.set(null);
    this.api.listar(this.filtros()).subscribe({
      next: (respuesta) => { this.respuesta.set(respuesta); this.cargando.set(false); },
      error: () => { this.cargando.set(false); this.error.set('No se pudo cargar el informe cualitativo.'); },
    });
  }

  protected cambiarCentro(valor: number | null): void { this.centroId.set(valor); this.cargar(); }
  protected cambiarFuente(valor: FuenteCualitativa | null): void { this.fuente.set(valor); this.cargar(); }
  protected cambiarNota(valor: number | null): void { this.nota.set(valor); this.cargar(); }
  protected cambiarOrdenCentro(valor: 'mejores' | 'peores' | null): void { this.ordenCentro.set(valor); }

  // Nota en texto de color: 1-2 rojo, 3 ámbar, 4-5 verde
  protected claseNota(nota: number | null): string {
    if (nota == null) return '';
    if (nota <= 2) return 'estado estado--error';
    if (nota === 3) return 'estado estado--advertencia';
    return 'estado estado--exito';
  }

  protected readonly Math = Math;

  protected numero(valor: number | null | undefined): string {
    return valor == null ? '—' : valor.toLocaleString('es-CL', { maximumFractionDigits: 1 });
  }


  protected exportar(): void {
    if (!this.periodo() || this.total() === 0) return;
    this.exportando.set(true);
    this.api.exportar(this.filtros()).subscribe({
      next: (contenido) => {
        this.exportando.set(false);
        const nombre = this.periodo()?.nombre ?? 'informe';
        const slug = nombre.normalize('NFD').replace(/[^\w\s]/g, '').trim().replace(/\s+/g, '_').toLowerCase();
        descargar(contenido, `informe_cualitativo_${slug}.xlsx`);
      },
      error: () => { this.exportando.set(false); this.error.set('No se pudo exportar el informe cualitativo.'); },
    });
  }
}
