import { HttpErrorResponse } from '@angular/common/http';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatSnackBar } from '@angular/material/snack-bar';

import { mensajeDeError } from '../../secretaria/usuarios/usuarios-api';
import { ActasApi } from './actas-api';

// HU-23: imagen de la firma que sale en las actas. Es opcional
@Component({
  selector: 'app-mi-firma',
  imports: [MatButtonModule],
  templateUrl: './mi-firma.html',
  styleUrl: './mi-firma.scss',
})
export class MiFirma {
  private readonly api = inject(ActasApi);
  private readonly aviso = inject(MatSnackBar);
  private readonly destroyRef = inject(DestroyRef);

  protected readonly imagen = signal<string | null>(null);
  protected readonly ocupado = signal(true);
  protected readonly falloCarga = signal(false);
  protected readonly error = signal<string | null>(null);

  constructor() {
    this.cargar();
  }

  protected cargar(): void {
    this.ocupado.set(true);
    this.falloCarga.set(false);
    this.api.firma().pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: (imagen) => {
        this.imagen.set(imagen);
        this.ocupado.set(false);
      },
      error: () => {
        this.falloCarga.set(true);
        this.ocupado.set(false);
      },
    });
  }

  protected elegir(evento: Event): void {
    const campo = evento.target as HTMLInputElement;
    const archivo = campo.files?.[0];
    if (archivo) this.enviar(this.api.subirFirma(archivo));
    // Permite volver a elegir el mismo archivo
    campo.value = '';
  }

  protected quitar(): void {
    if (window.confirm('¿Quitar tu firma? Las próximas actas saldrán con la línea en blanco.')) {
      this.enviar(this.api.quitarFirma());
    }
  }

  private enviar(peticion: ReturnType<ActasApi['subirFirma']>): void {
    this.ocupado.set(true);
    this.error.set(null);
    peticion.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: ({ data, message }) => {
        this.imagen.set(data);
        this.ocupado.set(false);
        this.aviso.open(message, 'Cerrar', { duration: 6000 });
      },
      error: (e: HttpErrorResponse) => {
        this.ocupado.set(false);
        this.error.set(mensajeDeError(e));
      },
    });
  }
}
