import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MatDialogRef } from '@angular/material/dialog';

import { MiFirma } from './mi-firma';

const FIRMA = 'data:image/png;base64,AAAA';

describe('MiFirma', () => {
  let fixture: ComponentFixture<MiFirma>;
  let http: HttpTestingController;
  const referencia = { close: vi.fn() };
  const elemento = () => fixture.nativeElement as HTMLElement;
  const boton = (texto: string) => [...elemento().querySelectorAll('button')].find((b) => b.textContent?.includes(texto))!;

  function elegir(archivo: File): void {
    const campo = elemento().querySelector<HTMLInputElement>('input[type=file]')!;
    Object.defineProperty(campo, 'files', { configurable: true, value: [archivo] });
    campo.dispatchEvent(new Event('change'));
  }

  function responder(firma: string | null): void {
    http.expectOne('/api/actas/firma').flush({ data: firma });
    fixture.detectChanges();
  }

  beforeEach(() => {
    referencia.close.mockReset();
    TestBed.configureTestingModule({
      imports: [MiFirma],
      providers: [provideHttpClient(), provideHttpClientTesting(), { provide: MatDialogRef, useValue: referencia }],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(MiFirma);
  });

  afterEach(() => {
    http.verify();
    vi.restoreAllMocks();
  });

  it('sube la firma y la muestra', () => {
    responder(null);
    expect(elemento().textContent).toContain('Sin ella no puedes visar.');
    const archivo = new File(['x'], 'firma.png', { type: 'image/png' });

    elegir(archivo);
    const peticion = http.expectOne({ method: 'POST', url: '/api/actas/firma' });
    expect((peticion.request.body as FormData).get('firma')).toEqual(archivo);
    peticion.flush({ data: FIRMA, message: 'Firma guardada.' });
    fixture.detectChanges();

    expect(elemento().querySelector('img')?.getAttribute('src')).toBe(FIRMA);
    expect(boton('Cambiar firma')).toBeTruthy();
  });

  it('si la imagen no sirve muestra el motivo y conserva la firma anterior', () => {
    responder(FIRMA);

    elegir(new File(['x'], 'firma.pdf'));
    http.expectOne({ method: 'POST', url: '/api/actas/firma' })
      .flush({ errors: { firma: ['La firma debe ser una imagen PNG o JPG.'] } }, { status: 422, statusText: 'Error' });
    fixture.detectChanges();

    expect(elemento().querySelector('[role=alert]')?.textContent).toContain('La firma debe ser una imagen PNG o JPG.');
    expect(elemento().querySelector('img')).not.toBeNull();
  });

  it('quita la firma solo si se confirma', () => {
    responder(FIRMA);
    const confirmar = vi.spyOn(window, 'confirm').mockReturnValue(false);
    boton('Quitar').click();

    confirmar.mockReturnValue(true);
    boton('Quitar').click();
    http.expectOne({ method: 'DELETE', url: '/api/actas/firma' }).flush({ data: null, message: 'Firma quitada.' });
    fixture.detectChanges();

    expect(elemento().querySelector('img')).toBeNull();
    expect(boton('Subir firma')).toBeTruthy();
  });

  it('Listo cierra la ventana', () => {
    responder(FIRMA);
    boton('Listo').click();
    expect(referencia.close).toHaveBeenCalled();
  });

  it('si falla la carga permite reintentar', () => {
    http.expectOne('/api/actas/firma').flush({}, { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    boton('Reintentar').click();
    responder(FIRMA);
    expect(elemento().querySelector('img')).not.toBeNull();
  });
});
