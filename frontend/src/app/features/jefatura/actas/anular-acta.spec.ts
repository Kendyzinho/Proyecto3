import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MAT_DIALOG_DATA, MatDialogRef } from '@angular/material/dialog';

import { AnularActa } from './anular-acta';

describe('AnularActa', () => {
  let fixture: ComponentFixture<AnularActa>;
  let http: HttpTestingController;
  const referencia = { close: vi.fn(), disableClose: false };
  const elemento = () => fixture.nativeElement as HTMLElement;
  const motivo = () => elemento().querySelector<HTMLTextAreaElement>('textarea')!;
  const clave = () => elemento().querySelector<HTMLInputElement>('input[type=password]')!;

  function enviar(textoMotivo: string, valorClave: string): void {
    motivo().value = textoMotivo;
    motivo().dispatchEvent(new Event('input'));
    clave().value = valorClave;
    clave().dispatchEvent(new Event('input'));
    elemento().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  beforeEach(() => {
    referencia.close.mockReset();
    referencia.disableClose = false;
    TestBed.configureTestingModule({
      imports: [AnularActa],
      providers: [
        provideHttpClient(), provideHttpClientTesting(),
        { provide: MatDialogRef, useValue: referencia },
        { provide: MAT_DIALOG_DATA, useValue: { id: 7, total: 3 } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(AnularActa);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('sin motivo no envía nada', () => {
    enviar('   ', 'MiClave1');
    http.expectNone('/api/actas/7/anular');
    expect(elemento().textContent).toContain('Escribe el motivo de la anulación.');
  });

  it('envía el motivo con la clave y se cierra con el mensaje', () => {
    enviar('Faltaba un estudiante.', 'MiClave1');
    const peticion = http.expectOne('/api/actas/7/anular');
    expect(peticion.request.body).toEqual({ motivo: 'Faltaba un estudiante.', password: 'MiClave1' });
    expect(referencia.disableClose).toBe(true);

    peticion.flush({ data: {}, message: 'Acta N° 7 anulada.' });
    expect(referencia.close).toHaveBeenCalledWith('Acta N° 7 anulada.');
  });

  it('con la clave incorrecta conserva el motivo y borra la clave', () => {
    enviar('Faltaba un estudiante.', 'mala');
    http.expectOne('/api/actas/7/anular').flush({ errors: { password: ['La clave no es correcta.'] } }, { status: 422, statusText: 'Error' });
    fixture.detectChanges();

    expect(elemento().querySelector('[role=alert]')?.textContent).toContain('La clave no es correcta.');
    expect(elemento().textContent).not.toContain('Ingresa tu clave para confirmar.');
    expect(motivo().value).toBe('Faltaba un estudiante.');
    expect(clave().value).toBe('');
    expect(referencia.close).not.toHaveBeenCalled();
  });

  it('si ya estaba anulada se cierra para recargar la lista', () => {
    enviar('Faltaba un estudiante.', 'MiClave1');
    http.expectOne('/api/actas/7/anular').flush({ errors: { acta: ['Esta acta ya estaba anulada.'] } }, { status: 422, statusText: 'Error' });

    expect(referencia.close).toHaveBeenCalledWith('Esta acta ya estaba anulada.');
  });
});
