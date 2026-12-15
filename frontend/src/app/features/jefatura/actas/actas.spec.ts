import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MatDialog } from '@angular/material/dialog';
import { of } from 'rxjs';

import { Actas } from './actas';
import { Acta, DictamenPendiente } from './actas-api';
import { VisarActas } from './visar-actas';

const PENDIENTES: DictamenPendiente[] = [
  { id: 4, practica_id: 11, rut: '21.502.611-6', estudiante: 'Antonia Vega', tipo_practica: 'Laboral II', periodo: '2º semestre 2026', centro: 'Productora Norte Visual', resultado: 'reprobado', motivo: 'No completó las horas.', coordinadora: 'Diana Henry', fecha: '2026-12-10' },
  { id: 5, practica_id: 12, rut: '21.334.120-0', estudiante: 'Camila Rojas', tipo_practica: 'Laboral I', periodo: '2º semestre 2026', centro: 'Municipalidad de Arica', resultado: 'aprobado', motivo: null, coordinadora: 'Diana Henry', fecha: '2026-12-11' },
];
const EMITIDAS: Acta[] = [{ id: 3, fecha_visacion: '2026-12-01T10:00:00-03:00', jefe: 'Ignacio Yaña', total: 8, aprobados: 7, reprobados: 1 }];

describe('Actas', () => {
  let fixture: ComponentFixture<Actas>;
  let http: HttpTestingController;
  const elemento = () => fixture.nativeElement as HTMLElement;
  const casillas = () => [...elemento().querySelectorAll<HTMLInputElement>('.pendientes input[type=checkbox]')];
  const boton = (texto: string) => [...elemento().querySelectorAll('button')].find((b) => b.textContent?.includes(texto))!;

  function responder(pendientes = PENDIENTES, emitidas = EMITIDAS): void {
    http.expectOne('/api/actas/pendientes').flush({ data: pendientes });
    http.expectOne('/api/actas').flush({ data: emitidas });
    fixture.detectChanges();
  }

  beforeEach(() => {
    TestBed.configureTestingModule({ imports: [Actas], providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(Actas);
    fixture.detectChanges();
    http.expectOne('/api/actas/firma').flush({ data: null });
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
    expect(elemento().querySelector('.emitidas')?.textContent).toContain('N° 3');
  });

  it('sin dictámenes marcados no se puede visar', () => {
    responder();
    expect(boton('Visar seleccionados').disabled).toBe(true);

    casillas()[1].click();
    fixture.detectChanges();
    expect(boton('Visar seleccionados (1)').disabled).toBe(false);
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

  it('descarga el PDF y el Excel del acta', () => {
    responder();
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:acta') });
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: vi.fn() });
    const nombres: string[] = [];
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      nombres.push(this.download);
    });

    boton('PDF').click();
    http.expectOne('/api/actas/3/pdf').flush(new Blob(['pdf']));
    fixture.detectChanges();
    boton('Excel').click();
    http.expectOne('/api/actas/3/planilla').flush(new Blob(['xlsx']));

    expect(nombres).toEqual(['acta_3.pdf', 'acta_3.xlsx']);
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

  it('si falla la carga permite reintentar', () => {
    http.expectOne('/api/actas').flush({ data: [] });
    http.expectOne('/api/actas/pendientes').flush({}, { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    boton('Reintentar').click();
    responder();
    expect(elemento().textContent).toContain('Camila Rojas');
  });
});
