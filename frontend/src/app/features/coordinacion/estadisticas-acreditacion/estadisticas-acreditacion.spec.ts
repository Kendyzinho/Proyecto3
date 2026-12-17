import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { EstadisticasAcreditacionComponent } from './estadisticas-acreditacion';

describe('EstadisticasAcreditacionComponent', () => {
  let fixture: ComponentFixture<EstadisticasAcreditacionComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    Object.defineProperty(URL, 'createObjectURL', { value: vi.fn(() => 'blob:metricas'), configurable: true });
    Object.defineProperty(URL, 'revokeObjectURL', { value: vi.fn(), configurable: true });
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    await TestBed.configureTestingModule({
      imports: [EstadisticasAcreditacionComponent],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    fixture = TestBed.createComponent(EstadisticasAcreditacionComponent);
    http = TestBed.inject(HttpTestingController);
    fixture.detectChanges();
    http.expectOne('/api/coordinacion/estadisticas-acreditacion/periodos').flush({
      data: [
        { id: 1, anio: 2026, semestre: 1, nombre: '1º semestre 2026' },
        { id: 2, anio: 2026, semestre: 2, nombre: '2º semestre 2026' },
      ], periodo_sugerido_id: 1,
    });
    http.expectOne('/api/coordinacion/estadisticas-acreditacion?periodo_id=1').flush({ data: {
      periodo: { id: 1, anio: 2026, semestre: 1, nombre: '1º semestre 2026' },
      resumen: { practicas_formalizadas: 1, encuestas_enviadas: 0, cobertura_encuesta_porcentaje: 0, dictamenes_finales: 0, dictamenes_pendientes: 1 },
      remuneracion: { si: 0, no: 0, porcentaje_si: 0, respuestas_validas: 0, sin_respuesta: 1 },
      modalidades: [{ clave: 'presencial', nombre: 'Presencial', cantidad: 1, porcentaje: 100 }], areas: [],
      reprobacion: { reprobadas: 0, aprobadas: 0, total: 0, pendientes: 1, porcentaje: 0 },
    }});
    fixture.detectChanges();
    await fixture.whenStable();
  });

  afterEach(() => http.verify());

  it('recarga las métricas al cambiar el período y exporta con el mismo filtro', () => {
    const select = (fixture.nativeElement as HTMLElement).querySelector('mat-select');
    expect(select).toBeTruthy();
    fixture.componentInstance['cambiarPeriodo'](2);
    const request = http.expectOne('/api/coordinacion/estadisticas-acreditacion?periodo_id=2');
    request.flush({ data: {
      periodo: { id: 2, anio: 2026, semestre: 2, nombre: '2º semestre 2026' },
      resumen: { practicas_formalizadas: 0, encuestas_enviadas: 0, cobertura_encuesta_porcentaje: 0, dictamenes_finales: 0, dictamenes_pendientes: 0 },
      remuneracion: { si: 0, no: 0, porcentaje_si: 0, respuestas_validas: 0, sin_respuesta: 0 },
      modalidades: [], areas: [], reprobacion: { reprobadas: 0, aprobadas: 0, total: 0, pendientes: 0, porcentaje: 0 },
    }});
    fixture.detectChanges();
    expect((fixture.nativeElement as HTMLElement).textContent).toContain('2º semestre 2026');
    fixture.componentInstance['exportar']();
    const exportacion = http.expectOne('/api/coordinacion/estadisticas-acreditacion/exportar?periodo_id=2');
    expect(exportacion.request.responseType).toBe('blob');
    exportacion.flush(new Blob(['xlsx']));
  });
});
