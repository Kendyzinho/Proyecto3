import { Component, computed, effect, inject, signal, viewChild } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatPaginator, MatPaginatorModule } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatTableDataSource, MatTableModule } from '@angular/material/table';

import { descargar } from '../../secretaria/nomina/nomina-api';
import { ComentarioCualitativo, InformeCualitativoApi, InformeCualitativoRespuesta, TipoApreciacion } from './informe-cualitativo-api';

@Component({
  selector: 'app-informe-cualitativo',
  imports: [MatButtonModule, MatFormFieldModule, MatIconModule, MatPaginatorModule, MatSelectModule, MatTableModule],
  templateUrl: './informe-cualitativo.html',
  styleUrl: './informe-cualitativo.scss',
})
export class InformeCualitativo {
  private readonly api = inject(InformeCualitativoApi);

  protected readonly columnas = ['tipo', 'fuente', 'estudiante', 'pregunta', 'respuesta', 'fecha'];
  protected readonly respuesta = signal<InformeCualitativoRespuesta | null>(null);
  protected readonly tipo = signal<TipoApreciacion | null>(null);
  protected readonly cargando = signal(true);
  protected readonly exportando = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly filas = new MatTableDataSource<ComentarioCualitativo>([]);
  private readonly paginador = viewChild(MatPaginator);

  protected readonly periodo = computed(() => this.respuesta()?.periodo ?? null);
  protected readonly tipos = computed(() => this.respuesta()?.catalogo.tipos_apreciacion ?? []);
  protected readonly total = computed(() => this.respuesta()?.data.length ?? 0);

  constructor() {
    this.cargar();
    effect(() => {
      this.filas.data = this.respuesta()?.data ?? [];
    });
    effect(() => {
      this.filas.paginator = this.paginador() ?? null;
    });
  }

  protected cargar(): void {
    this.cargando.set(true);
    this.error.set(null);
    this.api.listar(this.tipo()).subscribe({
      next: (respuesta) => {
        this.respuesta.set(respuesta);
        this.cargando.set(false);
      },
      error: () => {
        this.cargando.set(false);
        this.error.set('No se pudo cargar el informe cualitativo.');
      },
    });
  }

  protected cambiarTipo(valor: TipoApreciacion | null): void {
    this.tipo.set(valor);
    this.cargar();
  }

  protected exportar(): void {
    if (!this.periodo() || this.total() === 0) return;
    this.exportando.set(true);
    this.api.exportar(this.tipo()).subscribe({
      next: (contenido) => {
        this.exportando.set(false);
        const nombre = this.periodo()?.nombre ?? 'informe';
        const slug = nombre.normalize('NFD').replace(/[^\w\s]/g, '').trim().replace(/\s+/g, '_').toLowerCase();
        const sufijo = this.tipo() ? `_${this.tipo()}` : '';
        descargar(contenido, `informe_cualitativo_${slug}${sufijo}.xlsx`);
      },
      error: () => {
        this.exportando.set(false);
        this.error.set('No se pudo exportar el informe cualitativo.');
      },
    });
  }

  protected claseTipo(tipo: string): string {
    switch (tipo) {
      case 'fortaleza':
        return 'tipo--fortaleza';
      case 'debilidad':
        return 'tipo--debilidad';
      default:
        return 'tipo--observacion';
    }
  }
}
