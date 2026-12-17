import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MatDialog } from '@angular/material/dialog';
import { of } from 'rxjs';

import { AlertaEnviada, PracticaSupervisada } from './alertas-supervisor-api';
import { AlertasSupervisor } from './alertas-supervisor';
import { GenerarAlerta } from './generar-alerta';

const PRACTICAS: PracticaSupervisada[] = [
  { id: 4, estudiante: 'Diego Choque Vargas', tipo_practica: 'Laboral I', centro: 'Productora Norte Visual' },
];

const ENVIADAS: AlertaEnviada[] = [
  { id: 1, practica_id: 4, estudiante: 'Diego Choque Vargas', motivo: 'conducta', descripcion: 'Llegó tarde tres veces.', fecha_generada: '2026-12-10T10:00:00-03:00', fecha_atencion: null },
  { id: 2, practica_id: 4, estudiante: 'Diego Choque Vargas', motivo: 'otro', descripcion: 'Se le perdió la credencial.', fecha_generada: '2026-12-01T09:00:00-03:00', fecha_atencion: '2026-12-02T11:00:00-03:00' },
];

describe('AlertasSupervisor', () => {
  let fixture: ComponentFixture<AlertasSupervisor>;
  let http: HttpTestingController;
  const elemento = () => fixture.nativeElement as HTMLElement;
  const generar = () => [...elemento().querySelectorAll('button')].find((b) => b.textContent?.includes('Generar alerta'))!;

  function responder(practicas = PRACTICAS, enviadas = ENVIADAS): void {
    http.expectOne('/api/supervisor/alertas').flush({ data: { practicas, enviadas } });
    fixture.detectChanges();
  }

  beforeEach(() => {
    TestBed.configureTestingModule({ imports: [AlertasSupervisor], providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(AlertasSupervisor);
  });

  afterEach(() => {
    http.verify();
    vi.restoreAllMocks();
  });

  it('muestra las alertas enviadas y si ya las revisaron', () => {
    responder();

    const filas = elemento().querySelectorAll('tr.mat-mdc-row');
    expect(filas).toHaveLength(2);
    expect(filas[0].textContent).toContain('Conducta o actitud');
    expect(filas[0].textContent).toContain('Llegó tarde tres veces.');
    expect(filas[0].textContent).toContain('Por revisar');
    expect(filas[1].textContent).toContain('Revisada');
    expect(filas[1].textContent).toContain('02-12-2026');
  });

  it('abre la ventana con sus estudiantes y recarga después de enviar', () => {
    responder(PRACTICAS, []);
    expect(elemento().textContent).toContain('Todavía no envías alertas.');
    const abrir = vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open')
      .mockReturnValue({ afterClosed: () => of('Alerta enviada a Coordinación y Jefatura.') } as never);

    generar().click();

    expect(abrir).toHaveBeenCalledWith(GenerarAlerta, expect.objectContaining({ data: PRACTICAS }));
    responder();
    expect(elemento().querySelectorAll('tr.mat-mdc-row')).toHaveLength(2);
  });

  it('sin estudiantes a cargo no se puede generar', () => {
    responder([], []);

    expect(elemento().textContent).toContain('No tienes estudiantes en práctica a tu cargo.');
    expect(generar().disabled).toBe(true);
  });

  it('si falla la carga permite reintentar', () => {
    http.expectOne('/api/supervisor/alertas').flush({}, { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    [...elemento().querySelectorAll('button')].find((b) => b.textContent?.includes('Reintentar'))!.click();
    responder();
    expect(elemento().querySelectorAll('tr.mat-mdc-row')).toHaveLength(2);
  });
});
