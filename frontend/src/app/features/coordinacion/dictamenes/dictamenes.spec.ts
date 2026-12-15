import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Dictamenes } from './dictamenes';

describe('Dictamen final', () => {
  async function iniciar() {
    await TestBed.configureTestingModule({ imports: [Dictamenes], providers: [provideHttpClient(), provideHttpClientTesting()] }).compileComponents();
    const fixture = TestBed.createComponent(Dictamenes);
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/coordinacion/dictamenes').flush({ data: [{ id: 1, estudiante: 'Estudiante', tipo: 'Laboral I' }] });
    fixture.componentInstance.seleccion = 1;
    fixture.componentInstance.cargar();
    http.expectOne('/api/coordinacion/dictamenes/1').flush({ data: {
      estudiante: { nombre: 'Estudiante', rut: '1-9', correo: 'test@example.org' },
      practica: { tipo: 'Laboral I', centro: 'Centro', supervisor: 'Tutor', estado: 'en_curso' },
      bitacora: { horas_requeridas: 64, horas_confirmadas: 32, jornadas: 1 },
      registros: [{ id: 1, fecha: '2026-12-01', actividades: 'Diseño', validacion: 'confirmado' }],
      informe: null, portafolio: 'https://example.org/portfolio', dictamen: null,
    } });
    fixture.detectChanges();
    return { fixture, http, componente: fixture.componentInstance };
  }

  it('muestra horas y portafolio sin inventar una evaluación pendiente', async () => {
    const { fixture, http } = await iniciar();
    expect(fixture.nativeElement.textContent).toContain('32 / 64');
    expect(fixture.nativeElement.textContent).toContain('todavía no está enviado');
    expect(fixture.nativeElement.querySelector('a').href).toBe('https://example.org/portfolio');
    http.verify();
  });

  it('exige fundamento y confirmación antes de guardar, y muestra la resolución', async () => {
    const { fixture, http, componente } = await iniciar();
    componente.confirmar();
    http.expectNone(r => r.method === 'POST');
    componente.motivo = 'Fundamento académico';
    fixture.detectChanges();
    const aprobar = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>).find(b => b.textContent?.trim() === 'Aprobar')!;
    aprobar.click(); fixture.detectChanges();
    http.expectNone(r => r.method === 'POST');
    expect(fixture.nativeElement.textContent).toContain('¿Confirmas aprobar');
    componente.confirmar();
    const peticion = http.expectOne('/api/coordinacion/dictamenes/1');
    expect(peticion.request.body).toEqual({ resultado: 'aprobado', motivo: 'Fundamento académico', confirmado: true });
    peticion.flush({ data: { resultado: 'aprobado', motivo: 'Fundamento académico', fecha: '2026-12-08' } });
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Aprobada');
    expect(fixture.nativeElement.querySelector('textarea')).toBeNull();
    componente.confirmar(); http.expectNone(r => r.method === 'POST'); http.verify();
  });

  it('permite cancelar la confirmación y avisa de un dictamen concurrente', async () => {
    const { fixture, http, componente } = await iniciar();
    componente.motivo = 'Fundamento'; componente.decision = 'reprobado'; fixture.detectChanges();
    const cancelar = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>).find(b => b.textContent?.trim() === 'Cancelar')!;
    cancelar.click(); expect(componente.decision).toBeNull(); http.expectNone(r => r.method === 'POST');
    componente.decision = 'reprobado'; componente.confirmar();
    http.expectOne('/api/coordinacion/dictamenes/1').flush({}, { status: 409, statusText: 'Conflict' });
    expect(componente.mensaje()).toContain('ya tiene un dictamen'); http.verify();
  });
});
