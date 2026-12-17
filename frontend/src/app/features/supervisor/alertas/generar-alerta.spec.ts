import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MAT_DIALOG_DATA, MatDialogRef } from '@angular/material/dialog';

import { PracticaSupervisada } from './alertas-supervisor-api';
import { GenerarAlerta } from './generar-alerta';

const DIEGO: PracticaSupervisada = { id: 4, estudiante: 'Diego Choque Vargas', tipo_practica: 'Laboral I', centro: 'Productora Norte Visual' };

describe('GenerarAlerta', () => {
  let fixture: ComponentFixture<GenerarAlerta>;
  let http: HttpTestingController;
  const referencia = { close: vi.fn(), disableClose: false };
  const elemento = () => fixture.nativeElement as HTMLElement;
  // Acceso directo al formulario para no depender de las listas desplegables
  const form = () => (fixture.componentInstance as unknown as { form: GenerarAlerta['form'] }).form;

  function crear(practicas: PracticaSupervisada[]): void {
    referencia.close.mockReset();
    referencia.disableClose = false;
    TestBed.configureTestingModule({
      imports: [GenerarAlerta],
      providers: [
        provideHttpClient(), provideHttpClientTesting(),
        { provide: MatDialogRef, useValue: referencia },
        { provide: MAT_DIALOG_DATA, useValue: practicas },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(GenerarAlerta);
    fixture.detectChanges();
  }

  function enviar(): void {
    elemento().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('sin motivo ni descripción no envía nada', () => {
    crear([DIEGO, { ...DIEGO, id: 5, estudiante: 'Camila Rojas' }]);
    form().controls.descripcion.setValue('   ');

    enviar();

    http.expectNone('/api/supervisor/alertas');
    const texto = elemento().textContent ?? '';
    expect(texto).toContain('Elige al estudiante.');
    expect(texto).toContain('Elige el motivo de la alerta.');
    expect(texto).toContain('Describe lo que pasó.');
  });

  it('con un solo estudiante ya viene elegido y envía la alerta', () => {
    crear([DIEGO]);
    expect(form().controls.practica.value).toBe(4);
    form().controls.motivo.setValue('desempeno');
    form().controls.descripcion.setValue('  No entrega a tiempo.  ');

    enviar();

    const peticion = http.expectOne('/api/supervisor/alertas');
    expect(peticion.request.body).toEqual({ practica_id: 4, motivo: 'desempeno', descripcion: 'No entrega a tiempo.' });
    peticion.flush({ message: 'Alerta enviada a Coordinación y Jefatura.' }, { status: 201, statusText: 'Created' });
    expect(referencia.close).toHaveBeenCalledWith('Alerta enviada a Coordinación y Jefatura.');
  });

  it('si el servidor la rechaza sigue abierta y muestra el error', () => {
    crear([DIEGO]);
    form().controls.motivo.setValue('otro');
    form().controls.descripcion.setValue('Algo pasó.');

    enviar();
    http.expectOne('/api/supervisor/alertas').flush({ errors: { motivo: ['Elige un motivo de la lista.'] } }, { status: 422, statusText: 'Error' });
    fixture.detectChanges();

    expect(elemento().querySelector('[role=alert]')?.textContent).toContain('Elige un motivo de la lista.');
    expect(referencia.close).not.toHaveBeenCalled();
    expect(referencia.disableClose).toBe(false);
  });
});
