import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MatDialog } from '@angular/material/dialog';
import { of } from 'rxjs';

import { Actas } from './actas';
import { Acta, DictamenPendiente } from './actas-api';
import { AnularActa } from './anular-acta';
import { MiFirma } from './mi-firma';
import { MotivoAnulacion } from './motivo-anulacion';
import { VisarActas } from './visar-actas';

const PENDIENTES: DictamenPendiente[] = [
  { id: 4, practica_id: 11, rut: '21.502.611-6', estudiante: 'Antonia Vega', tipo_practica: 'Laboral II', periodo: '2º semestre 2026', centro: 'Productora Norte Visual', resultado: 'reprobado', motivo: 'No completó las horas.', coordinadora: 'Diana Henry', fecha: '2026-12-10' },
  { id: 5, practica_id: 12, rut: '21.334.120-0', estudiante: 'Camila Rojas', tipo_practica: 'Laboral I', periodo: '2º semestre 2026', centro: 'Municipalidad de Arica', resultado: 'aprobado', motivo: null, coordinadora: 'Diana Henry', fecha: '2026-12-11' },
];
const EMITIDAS: Acta[] = [{ id: 3, fecha_visacion: '2026-12-01T10:00:00-03:00', jefe: 'Ignacio Yaña', total: 8, aprobados: 7, reprobados: 1, anulada_en: null, anulada_por: null, motivo_anulacion: null }];
const ANULADA: Acta = {
  id: 2, fecha_visacion: '2026-11-20T10:00:00-03:00', jefe: 'Ignacio Yaña', total: 0, aprobados: 0, reprobados: 0,
  anulada_en: '2026-11-21T09:30:00-03:00', anulada_por: 'Ignacio Yaña', motivo_anulacion: 'Faltaba un estudiante.',
};

const FIRMA = 'data:image/png;base64,AAAA';

describe('Actas', () => {
  let fixture: ComponentFixture<Actas>;
  let http: HttpTestingController;
  const elemento = () => fixture.nativeElement as HTMLElement;
  const casillas = () => [...elemento().querySelectorAll<HTMLInputElement>('.pendientes input[type=checkbox]')];
  const boton = (texto: string) =>
    [...elemento().querySelectorAll('button')].find((b) => b.textContent?.includes(texto) || b.getAttribute('aria-label')?.includes(texto))!;

  function responder(pendientes = PENDIENTES, emitidas = EMITIDAS, firma: string | null = FIRMA): void {
    http.expectOne('/api/actas/pendientes').flush({ data: pendientes });
    http.expectOne('/api/actas').flush({ data: emitidas });
    http.expectOne('/api/actas/firma').flush({ data: firma, message: '' });
    fixture.detectChanges();
  }

  beforeEach(() => {
    TestBed.configureTestingModule({ imports: [Actas], providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(Actas);
  });

  afterEach(() => {
    http.verify();
    vi.restoreAllMocks();
  });

  it('muestra los dictámenes por visar y las actas emitidas', () => {
    responder();

    const filas = elemento().querySelectorAll('.pendientes tr.mat-mdc-row');
    expect(filas).toHaveLength(2);
    expect(filas[0].textContent).toContain('Antonia Vega');
    expect(filas[0].textContent).toContain('No completó las horas.');
    expect(filas[0].textContent).toContain('10-12-2026');
    const acta = elemento().querySelector('.emitidas tr.mat-mdc-row')!.textContent!.replace(/\s+/g, ' ');
    expect(acta).toContain('N° 3');
    expect(acta).toContain('8 estudiantes');
    expect(acta).toContain('Aprobados: 7, Reprobados: 1');
    expect(acta).toContain('Vigente');
  });

  it('el botón Mi firma abre la ventana de la firma', () => {
    responder();
    const abrir = vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open')
      .mockReturnValue({ afterClosed: () => of(undefined) } as never);

    boton('Mi firma').click();
    http.expectOne('/api/actas/firma').flush({ data: FIRMA, message: '' });

    expect(abrir).toHaveBeenCalledWith(MiFirma, expect.anything());
  });

  it('sin firma no se puede visar hasta subirla', () => {
    responder(PENDIENTES, EMITIDAS, null);
    vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open').mockReturnValue({ afterClosed: () => of(undefined) } as never);

    casillas()[1].click();
    fixture.detectChanges();
    expect(elemento().textContent).toContain('Para visar necesitas subir tu firma. Súbela con el botón Mi firma');
    expect(boton('Visar seleccionados (1)').disabled).toBe(true);

    boton('Mi firma').click();
    http.expectOne('/api/actas/firma').flush({ data: FIRMA, message: '' });
    fixture.detectChanges();

    expect(elemento().textContent).not.toContain('Para visar necesitas subir tu firma.');
    expect(boton('Visar seleccionados (1)').disabled).toBe(false);
  });

  it('sin dictámenes marcados no se puede visar', () => {
    responder();
    expect(boton('Visar seleccionados').disabled).toBe(true);

    casillas()[1].click();
    fixture.detectChanges();
    expect(boton('Visar seleccionados (1)').disabled).toBe(false);
  });

  it('la casilla de arriba se marca solo cuando están todas las filas elegidas', () => {
    responder();

    casillas()[1].click();
    fixture.detectChanges();
    expect(casillas()[0].checked).toBe(false);
    expect(casillas()[0].indeterminate).toBe(false);
    expect(casillas()[0].getAttribute('aria-label')).toBe('Seleccionar todos');

    casillas()[0].click();
    fixture.detectChanges();
    expect(casillas().every((c) => c.checked)).toBe(true);
    expect(casillas()[0].getAttribute('aria-label')).toBe('Quitar todos');
  });

  it('marca todos, los envía al diálogo y recarga la lista después de visar', () => {
    responder();
    const abrir = vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open')
      .mockReturnValue({ afterClosed: () => of('Acta N° 4 emitida.') } as never);

    casillas()[0].click();
    fixture.detectChanges();
    boton('Visar seleccionados (2)').click();

    expect(abrir).toHaveBeenCalledWith(VisarActas, expect.objectContaining({ data: PENDIENTES }));
    responder([]);
    expect(elemento().textContent).toContain('No hay dictámenes por visar.');
    expect(boton('Visar seleccionados (0)').disabled).toBe(true);
  });

  it('descarga el acta solo en PDF', () => {
    responder();
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:acta') });
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: vi.fn() });
    const nombres: string[] = [];
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      nombres.push(this.download);
    });

    boton('Descargar PDF').click();
    http.expectOne('/api/actas/3/pdf').flush(new Blob(['pdf']));

    expect(nombres).toEqual(['acta_3.pdf']);
    const acciones = [...elemento().querySelectorAll('.emitidas tr.mat-mdc-row button')].map((b) => b.getAttribute('aria-label'));
    expect(acciones).toEqual(['Ver', 'Descargar PDF', 'Anular']);
  });

  it('abre el acta en una pestaña nueva sin descargarla', () => {
    responder();
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:acta') });
    const ventana = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(ventana as never);

    boton('Ver').click();
    http.expectOne('/api/actas/3/pdf').flush(new Blob(['pdf']));

    expect(ventana.location.href).toBe('blob:acta');
    expect(ventana.close).not.toHaveBeenCalled();
  });

  it('si no se puede abrir el acta cierra la pestaña y avisa', () => {
    responder();
    const ventana = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(ventana as never);

    boton('Ver').click();
    http.expectOne('/api/actas/3/pdf').flush(new Blob(), { status: 404, statusText: 'Not Found' });

    expect(ventana.close).toHaveBeenCalled();
    expect(document.body.textContent).toContain('No se pudo abrir el acta.');
  });

  it('un acta anulada ofrece ver el motivo completo y no se puede volver a anular', () => {
    responder(PENDIENTES, [ANULADA]);
    const abrir = vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open').mockReturnValue({} as never);

    const fila = elemento().querySelector('.emitidas tr.mat-mdc-row')!;
    expect(fila.textContent).toContain('Anulada');
    expect(fila.textContent).toContain('Volvieron a estar por visar');
    expect(fila.textContent).toContain('21-11-2026');
    expect(fila.textContent).not.toContain('Faltaba un estudiante.');
    const acciones = [...fila.querySelectorAll('.acciones button')].map((b) => b.getAttribute('aria-label'));
    expect(acciones).toEqual(['Ver', 'Descargar PDF']);

    boton('Ver motivo').click();
    expect(abrir).toHaveBeenCalledWith(MotivoAnulacion, expect.objectContaining({ data: ANULADA }));
  });

  it('anula un acta y recarga la lista', () => {
    responder();
    const abrir = vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open')
      .mockReturnValue({ afterClosed: () => of('Acta N° 3 anulada.') } as never);

    boton('Anular').click();

    expect(abrir).toHaveBeenCalledWith(AnularActa, expect.objectContaining({ data: EMITIDAS[0] }));
    responder(PENDIENTES, [{ ...EMITIDAS[0], ...ANULADA, id: 3 }]);
    expect(elemento().querySelector('.emitidas')?.textContent).toContain('Anulada');
  });

  it('si falla la carga permite reintentar', () => {
    http.expectOne('/api/actas').flush({ data: [] });
    http.expectOne('/api/actas/firma').flush({ data: FIRMA, message: '' });
    http.expectOne('/api/actas/pendientes').flush({}, { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    boton('Reintentar').click();
    responder();
    expect(elemento().textContent).toContain('Camila Rojas');
  });
});
