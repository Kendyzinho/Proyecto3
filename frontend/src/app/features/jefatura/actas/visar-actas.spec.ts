import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MAT_DIALOG_DATA, MatDialogRef } from '@angular/material/dialog';

import { VisarActas } from './visar-actas';

describe('VisarActas', () => {
  let fixture: ComponentFixture<VisarActas>;
  let http: HttpTestingController;
  const referencia = { close: vi.fn(), disableClose: false };
  const elemento = () => fixture.nativeElement as HTMLElement;
  const clave = () => elemento().querySelector<HTMLInputElement>('input[type=password]')!;

  function enviar(valor: string): void {
    clave().value = valor;
    clave().dispatchEvent(new Event('input'));
    elemento().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  beforeEach(() => {
    referencia.close.mockReset();
    referencia.disableClose = false;
    TestBed.configureTestingModule({
      imports: [VisarActas],
      providers: [
        provideHttpClient(), provideHttpClientTesting(),
        { provide: MatDialogRef, useValue: referencia },
        { provide: MAT_DIALOG_DATA, useValue: [{ id: 4, resultado: 'reprobado' }, { id: 5, resultado: 'aprobado' }] },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(VisarActas);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('sin clave no envía nada', () => {
    enviar('');
    http.expectNone('/api/actas');
    expect(elemento().textContent).toContain('Ingresa tu clave para confirmar.');
  });

  it('envía los dictámenes con la clave y se cierra con el mensaje', () => {
    enviar('MiClave1');
    const peticion = http.expectOne('/api/actas');
    expect(peticion.request.body).toEqual({ dictamenes: [4, 5], password: 'MiClave1' });

    peticion.flush({ data: {}, message: 'Acta N° 4 emitida.' });
    expect(referencia.close).toHaveBeenCalledWith('Acta N° 4 emitida.');
  });

  it('con la clave incorrecta sigue abierto, muestra el error y borra la clave', () => {
    enviar('mala');
    http.expectOne('/api/actas').flush({ errors: { password: ['La clave no es correcta.'] } }, { status: 422, statusText: 'Error' });
    fixture.detectChanges();

    expect(elemento().querySelector('[role=alert]')?.textContent).toContain('La clave no es correcta.');
    expect(elemento().textContent).not.toContain('Ingresa tu clave para confirmar.');
    expect(clave().value).toBe('');
    expect(referencia.close).not.toHaveBeenCalled();
    expect(referencia.disableClose).toBe(false);
  });

  it('avisa cuando hay demasiados intentos', () => {
    enviar('mala');
    http.expectOne('/api/actas').flush({}, { status: 429, statusText: 'Too Many Requests' });
    fixture.detectChanges();

    expect(elemento().querySelector('[role=alert]')?.textContent).toContain('Demasiados intentos');
  });

  it('si un dictamen ya no está pendiente se cierra para recargar la lista', () => {
    enviar('MiClave1');
    http.expectOne('/api/actas').flush({ errors: { dictamenes: ['Ya no está pendiente.'] } }, { status: 422, statusText: 'Error' });

    expect(referencia.close).toHaveBeenCalledWith('Ya no está pendiente.');
  });

  it('si falta la firma se cierra con el aviso', () => {
    enviar('MiClave1');
    http.expectOne('/api/actas').flush({ errors: { firma: ['Sube tu firma con el botón Mi firma antes de visar.'] } }, { status: 422, statusText: 'Error' });

    expect(referencia.close).toHaveBeenCalledWith('Sube tu firma con el botón Mi firma antes de visar.');
  });
});
