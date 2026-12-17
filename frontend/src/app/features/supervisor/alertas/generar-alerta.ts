import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';

import { MOTIVOS_ALERTA, MotivoAlerta } from '../../../core/models/alerta';
import { mensajeDeError } from '../../secretaria/usuarios/usuarios-api';
import { AlertasSupervisorApi, PracticaSupervisada } from './alertas-supervisor-api';

// Ventana donde el supervisor(a) elige al estudiante, el motivo y describe lo que pasó.
// Al cerrarse devuelve el mensaje que muestra la pantalla
@Component({
  selector: 'app-generar-alerta',
  imports: [ReactiveFormsModule, MatButtonModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule],
  templateUrl: './generar-alerta.html',
  styleUrl: './generar-alerta.scss',
})
export class GenerarAlerta {
  private readonly api = inject(AlertasSupervisorApi);
  private readonly referencia = inject(MatDialogRef<GenerarAlerta, string>);
  protected readonly practicas = inject<PracticaSupervisada[]>(MAT_DIALOG_DATA);
  protected readonly motivos = Object.entries(MOTIVOS_ALERTA) as [MotivoAlerta, string][];

  protected readonly form = inject(NonNullableFormBuilder).group({
    // Si tiene un solo estudiante, ya viene elegido
    practica: [this.practicas.length === 1 ? this.practicas[0].id : (null as number | null), Validators.required],
    motivo: [null as MotivoAlerta | null, Validators.required],
    descripcion: ['', [Validators.required, Validators.pattern(/\S/), Validators.maxLength(1000)]],
  });
  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);

  protected enviar(): void {
    if (this.enviando()) return;
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.enviando.set(true);
    this.referencia.disableClose = true;
    this.error.set(null);
    const { practica, motivo, descripcion } = this.form.getRawValue();
    this.api.generar(practica!, motivo!, descripcion.trim()).subscribe({
      next: ({ message }) => this.referencia.close(message),
      error: (e: HttpErrorResponse) => {
        this.enviando.set(false);
        this.referencia.disableClose = false;
        this.error.set(e.status === 429 ? 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.' : mensajeDeError(e));
      },
    });
  }
}
