import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal, viewChild } from '@angular/core';
import { FormGroupDirective, NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

import { mensajeDeError } from '../../secretaria/usuarios/usuarios-api';
import { ActasApi, DictamenPendiente } from './actas-api';

// HU-23: el Jefe confirma la visación con la clave de su cuenta.
// Al cerrarse devuelve el mensaje que muestra la pantalla
@Component({
  selector: 'app-visar-actas',
  imports: [ReactiveFormsModule, MatButtonModule, MatDialogModule, MatFormFieldModule, MatInputModule],
  templateUrl: './visar-actas.html',
  styleUrl: './visar-actas.scss',
})
export class VisarActas {
  private readonly api = inject(ActasApi);
  private readonly referencia = inject(MatDialogRef<VisarActas, string>);
  protected readonly dictamenes = inject<DictamenPendiente[]>(MAT_DIALOG_DATA);

  protected readonly aprobados = this.dictamenes.filter((d) => d.resultado === 'aprobado').length;
  protected readonly reprobados = this.dictamenes.length - this.aprobados;
  protected readonly form = inject(NonNullableFormBuilder).group({ clave: ['', Validators.required] });
  private readonly formulario = viewChild.required(FormGroupDirective);
  protected readonly enviando = signal(false);
  protected readonly error = signal<string | null>(null);

  protected visar(): void {
    if (this.enviando()) return;
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.enviando.set(true);
    this.referencia.disableClose = true;
    this.error.set(null);
    this.api.visar(this.dictamenes.map((d) => d.id), this.form.getRawValue().clave).subscribe({
      next: ({ message }) => this.referencia.close(message),
      error: (e: HttpErrorResponse) => {
        // La lista cambió o falta la firma: se cierra para volver a cargar la pantalla
        if (e.status === 422 && (e.error?.errors?.dictamenes || e.error?.errors?.firma)) {
          this.referencia.close(mensajeDeError(e));
          return;
        }
        this.enviando.set(false);
        this.referencia.disableClose = false;
        // Borra la clave sin marcar el campo como obligatorio
        this.formulario().resetForm();
        this.error.set(e.status === 429 ? 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.' : mensajeDeError(e));
      },
    });
  }
}
