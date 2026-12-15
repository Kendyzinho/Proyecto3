import { DatePipe } from '@angular/common';
import { Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatDialog } from '@angular/material/dialog';
import { MatIconModule } from '@angular/material/icon';
import { MatSnackBar } from '@angular/material/snack-bar';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { forkJoin } from 'rxjs';

import { descargar } from '../../secretaria/nomina/nomina-api';
import { Acta, ActasApi, DictamenPendiente, RESULTADOS } from './actas-api';
import { AnularActa } from './anular-acta';
import { MiFirma } from './mi-firma';
import { MotivoAnulacion } from './motivo-anulacion';
import { VisarActas } from './visar-actas';

// HU-23: el Jefe de Carrera visa los dictámenes en lote y descarga las actas emitidas en PDF
@Component({
  selector: 'app-actas',
  imports: [DatePipe, MatButtonModule, MatCheckboxModule, MatIconModule, MatTableModule, MatTooltipModule],
  templateUrl: './actas.html',
  styleUrl: './actas.scss',
})
export class Actas {
  private readonly api = inject(ActasApi);
  private readonly aviso = inject(MatSnackBar);
  private readonly dialogo = inject(MatDialog);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly columnasPendientes = ['seleccion', 'estudiante', 'practica', 'centro', 'resultado', 'dictamen'];
  protected readonly columnasEmitidas = ['acta', 'visacion', 'resultados', 'estado', 'acciones'];

  protected readonly pendientes = signal<DictamenPendiente[]>([]);
  protected readonly emitidas = signal<Acta[]>([]);
  protected readonly cargando = signal(true);
  protected readonly error = signal(false);
  protected readonly descargando = signal(false);
  // Sin firma no se puede visar
  protected readonly tieneFirma = signal(false);

  // Ids de los dictámenes marcados
  protected readonly marcados = signal<ReadonlySet<number>>(new Set());
  protected readonly elegidos = computed(() => this.pendientes().filter((d) => this.marcados().has(d.id)));
  protected readonly todos = computed(() => this.pendientes().length > 0 && this.elegidos().length === this.pendientes().length);

  constructor() {
    this.cargar();
  }

  protected cargar(): void {
    this.cargando.set(true);
    this.error.set(false);
    this.marcados.set(new Set());
    forkJoin([this.api.pendientes(), this.api.emitidas(), this.api.firma()]).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: ([pendientes, emitidas, firma]) => {
        this.pendientes.set(pendientes);
        this.emitidas.set(emitidas);
        this.tieneFirma.set(firma !== null);
        this.cargando.set(false);
      },
      error: () => {
        this.cargando.set(false);
        this.error.set(true);
      },
    });
  }

  protected alternar(id: number, marcado: boolean): void {
    const marcados = new Set(this.marcados());
    if (marcado) {
      marcados.add(id);
    } else {
      marcados.delete(id);
    }
    this.marcados.set(marcados);
  }

  protected alternarTodos(marcado: boolean): void {
    this.marcados.set(new Set(marcado ? this.pendientes().map((d) => d.id) : []));
  }

  protected resultado(dictamen: DictamenPendiente): { texto: string; clase: string } {
    return RESULTADOS[dictamen.resultado];
  }

  protected visar(): void {
    this.dialogo
      .open(VisarActas, { data: this.elegidos(), width: '480px', maxWidth: 'calc(100vw - 24px)' })
      .afterClosed().pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((mensaje: string | undefined) => {
        if (mensaje) {
          this.aviso.open(mensaje, 'Cerrar', { duration: 6000 });
          this.cargar();
        }
      });
  }

  // Abre el PDF en una pestaña nueva. Se abre antes de pedirlo para que el navegador no la bloquee
  protected ver(acta: Acta): void {
    const ventana = window.open('', '_blank');
    if (!ventana) {
      this.aviso.open('Permite las ventanas emergentes para ver el acta.', 'Cerrar', { duration: 6000 });
      return;
    }
    this.api.pdf(acta.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (archivo) => {
        const url = URL.createObjectURL(new Blob([archivo], { type: 'application/pdf' }));
        ventana.location.href = url;
        window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
      },
      error: () => {
        ventana.close();
        this.aviso.open('No se pudo abrir el acta. Inténtalo de nuevo.', 'Cerrar', { duration: 6000 });
      },
    });
  }

  // "1 aprobado", "2 aprobados"
  protected cantidad(numero: number, singular: string, plural: string): string {
    return `${numero} ${numero === 1 ? singular : plural}`;
  }

  // Al cerrar la ventana se revisa de nuevo si hay firma
  protected abrirFirma(): void {
    this.dialogo
      .open(MiFirma, { width: '480px', maxWidth: 'calc(100vw - 24px)' })
      .afterClosed().pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => {
        this.api.firma().pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
          next: (firma) => this.tieneFirma.set(firma !== null),
          error: () => undefined,
        });
      });
  }

  protected anular(acta: Acta): void {
    this.dialogo
      .open(AnularActa, { data: acta, width: '480px', maxWidth: 'calc(100vw - 24px)' })
      .afterClosed().pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((mensaje: string | undefined) => {
        if (mensaje) {
          this.aviso.open(mensaje, 'Cerrar', { duration: 6000 });
          this.cargar();
        }
      });
  }

  protected verMotivo(acta: Acta): void {
    this.dialogo.open(MotivoAnulacion, { data: acta, width: '480px', maxWidth: 'calc(100vw - 24px)' });
  }

  protected descargarPdf(acta: Acta): void {
    this.descargando.set(true);
    this.api.pdf(acta.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (archivo) => {
        this.descargando.set(false);
        descargar(archivo, `acta_${acta.id}.pdf`);
      },
      error: () => {
        this.descargando.set(false);
        this.aviso.open('No se pudo descargar el archivo. Inténtalo de nuevo.', 'Cerrar', { duration: 6000 });
      },
    });
  }
}
