import { DatePipe } from '@angular/common';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatDialog } from '@angular/material/dialog';
import { MatIconModule } from '@angular/material/icon';
import { MatSnackBar } from '@angular/material/snack-bar';
import { MatTableModule } from '@angular/material/table';

import { MOTIVOS_ALERTA } from '../../../core/models/alerta';
import { AlertaEnviada, AlertasSupervisorApi, PracticaSupervisada } from './alertas-supervisor-api';
import { GenerarAlerta } from './generar-alerta';

// El supervisor(a) genera alertas sobre sus estudiantes y ve si Coordinación o Jefatura ya las revisaron
@Component({
  selector: 'app-alertas-supervisor',
  imports: [DatePipe, MatButtonModule, MatIconModule, MatTableModule],
  templateUrl: './alertas-supervisor.html',
  styleUrl: './alertas-supervisor.scss',
})
export class AlertasSupervisor {
  private readonly api = inject(AlertasSupervisorApi);
  private readonly dialogo = inject(MatDialog);
  private readonly aviso = inject(MatSnackBar);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly columnas = ['fecha', 'estudiante', 'motivo', 'estado'];
  protected readonly practicas = signal<PracticaSupervisada[]>([]);
  protected readonly enviadas = signal<AlertaEnviada[]>([]);
  protected readonly cargando = signal(true);
  protected readonly error = signal(false);

  constructor() {
    this.cargar();
  }

  protected cargar(): void {
    this.cargando.set(true);
    this.error.set(false);
    this.api.listar().pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: ({ practicas, enviadas }) => {
        this.practicas.set(practicas);
        this.enviadas.set(enviadas);
        this.cargando.set(false);
      },
      error: () => {
        this.cargando.set(false);
        this.error.set(true);
      },
    });
  }

  protected motivo(alerta: AlertaEnviada): string {
    return MOTIVOS_ALERTA[alerta.motivo];
  }

  protected generar(): void {
    this.dialogo
      .open(GenerarAlerta, { data: this.practicas(), width: '520px', maxWidth: 'calc(100vw - 24px)' })
      .afterClosed().pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((mensaje: string | undefined) => {
        if (mensaje) {
          this.aviso.open(mensaje, 'Cerrar', { duration: 6000 });
          this.cargar();
        }
      });
  }
}
