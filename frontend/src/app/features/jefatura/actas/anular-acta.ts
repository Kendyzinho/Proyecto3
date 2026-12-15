import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal, viewChild } from '@angular/core';
import { FormGroupDirective, NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

import { mensajeDeError } from '../../secretaria/usuarios/usuarios-api';
import { Acta, ActasApi } from './actas-api';

// HU-23: el Jefe anula un acta mal visada con un motivo y la clave de su cuenta.
// Al cerrarse devuelve el mensaje que muestra la pantalla
@Component({
  selector: 'app-anular-acta',
  imports: [ReactiveFormsModule, MatButtonModule, MatDialogModule, MatFormFieldModule, MatInputModule],
  templateUrl: './anular-acta.html',
  styleUrl: './anular-acta.scss',
})
export class AnularActa {
  private readonly api = inject(ActasApi);
  private readonly referencia = inject(MatDialogRef<AnularActa, string>);
  protected readonly acta = inject<Acta>(MAT_DIALOG_DATA);

  protected readonly form = inject(NonNullableFormBuilder).group({
    motivo: ['', [Validators.required, Validators.pattern(/\S/), Validators.maxLength(1000)]],
    clave: ['', Validators.required],
  });
  private readonly formulario = viewChild.required(FormGroupDirective);
  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);

  protected anular(): void {
    if (this.enviando()) return;
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.enviando.set(true);
    this.referencia.disableClose = true;
    this.error.set(null);
    const { motivo, clave } = this.form.getRawValue();
    this.api.anular(this.acta.id, motivo, clave).subscribe({
      next: ({ message }) => this.referencia.close(message),
      error: (e: HttpErrorResponse) => {
        // Ya estaba anulada: se cierra para volver a cargar la lista
        if (e.status === 422 && e.error?.errors?.acta) {
          this.referencia.close(mensajeDeError(e));
          return;
        }
        this.enviando.set(false);
        this.referencia.disableClose = false;
        // Borra solo la clave, sin marcar los campos como obligatorios
        this.formulario().resetForm({ motivo, clave: '' });
        this.error.set(e.status === 429 ? 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.' : mensajeDeError(e));
      },
    });
  }
}
