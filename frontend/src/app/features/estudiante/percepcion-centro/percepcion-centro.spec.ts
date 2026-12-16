import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { TestbedHarnessEnvironment } from '@angular/cdk/testing/testbed';
import { MatRadioGroupHarness } from '@angular/material/radio/testing';
import { PercepcionCentro } from './percepcion-centro';

describe('Percepción del centro', () => {
  async function crearComponente() {
    await TestBed.configureTestingModule({ imports: [PercepcionCentro], providers: [provideHttpClient(), provideHttpClientTesting()] }).compileComponents();
    const fixture = TestBed.createComponent(PercepcionCentro);
    fixture.detectChanges();
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/estudiante/percepciones-centro').flush({ data: [
      { id: 7, tipo: 'Laboral I', centro: 'Centro UTA', estado: 'en_curso', percepcion: null },
    ] });
    fixture.detectChanges();
    return { fixture, http, componente: fixture.componentInstance as any };
  }

  it('presenta las 16 preguntas con sus tipos de respuesta', async () => {
    const { fixture, http, componente } = await crearComponente();
    componente.seleccionar(7);
    fixture.detectChanges();
    expect(componente.preguntas.filter((p: any) => p.key !== 'labores_otros_detalle').length).toBe(16);
    expect(componente.preguntas.find((p: any) => p.key === 'labores_principales').options).toHaveLength(8);
    expect(fixture.nativeElement.textContent).toContain('¿Recibió ayuda para movilización?');
    expect(fixture.nativeElement.textContent).toContain('¿Cuál es su principal reflexión');
    expect(fixture.nativeElement.querySelectorAll('.estrellas')).toHaveLength(7);
    expect(fixture.nativeElement.querySelectorAll('.estrellas input[type="radio"]')).toHaveLength(35);
    expect(fixture.nativeElement.querySelector('mat-select[name="satisfaccion_practica"]')).toBeNull();
    expect(fixture.nativeElement.querySelectorAll('mat-radio-group')).toHaveLength(4);
    expect(fixture.nativeElement.querySelectorAll('mat-radio-button')).toHaveLength(10);
    expect(fixture.nativeElement.querySelectorAll('.opciones-multiples mat-checkbox')).toHaveLength(8);
    http.verify();
  });

  it('muestra Sí y No sin desplegable y permite cambiar la respuesta', async () => {
    const { fixture, http, componente } = await crearComponente();
    componente.seleccionar(7);
    fixture.detectChanges();
    const grupo = fixture.nativeElement.querySelectorAll('mat-radio-group')[0];
    expect(grupo.textContent).toContain('Sí');
    expect(grupo.textContent).toContain('No');
    expect(grupo.querySelectorAll('mat-radio-button')).toHaveLength(2);
    expect(fixture.nativeElement.querySelector('mat-select[name="remuneracion"]')).toBeNull();
    const radio = await TestbedHarnessEnvironment.loader(fixture).getHarness(MatRadioGroupHarness);
    await radio.checkRadioButton({ label: 'Sí' });
    fixture.detectChanges();
    await fixture.whenStable();
    expect(componente.respuesta.remuneracion).toBe('Sí');
    await radio.checkRadioButton({ label: 'No' });
    fixture.detectChanges();
    await fixture.whenStable();
    expect(componente.respuesta.remuneracion).toBe('No');
    http.verify();
  });

  it('selecciona de una a cinco estrellas, permite cambiar la nota y recupera una respuesta guardada', async () => {
    const { fixture, http, componente } = await crearComponente();
    componente.seleccionar(7);
    fixture.detectChanges();
    const estrellas = () => fixture.nativeElement.querySelectorAll('input[name="satisfaccion_practica"]') as NodeListOf<HTMLInputElement>;
    for (const valor of [1, 2, 3, 4, 5, 2]) {
      estrellas()[valor - 1].click();
      fixture.detectChanges();
      const grupo = fixture.nativeElement.querySelector('.estrellas');
      expect(componente.respuesta.satisfaccion_practica).toBe(valor);
      expect(grupo.querySelectorAll('.estrella--activa')).toHaveLength(valor);
      expect(grupo.textContent.trim()).toBe('★'.repeat(valor) + '☆'.repeat(5 - valor));
    }
    componente.practicas.set([{ id: 7, tipo: 'Laboral I', centro: 'Centro UTA', estado: 'en_curso', percepcion: { satisfaccion_practica: 4, ambiente_laboral: 5 } }]);
    componente.seleccionar(7);
    fixture.detectChanges();
    expect(estrellas()[3].checked).toBe(true);
    expect(fixture.nativeElement.querySelector('.estrellas').querySelectorAll('.estrella--activa')).toHaveLength(4);
    http.verify();
  });

  it('valida campos obligatorios y muestra textos condicionales solo cuando corresponden', async () => {
    const { fixture, http, componente } = await crearComponente();
    componente.seleccionar(7);
    componente.respuesta = {
      satisfaccion_practica: 4, satisfaccion_productos: 3, satisfaccion_trato: 5,
      remuneracion: 'Sí', movilizacion: 'No', alimentacion: 'Sí', actividades_ajenas: 'No',
      detalle_actividades_ajenas: '', labores_principales: [], labores_otros_detalle: '',
      ambiente_laboral: 4, comunicacion_equipo: 4, valoracion_aportes: 4, aprendizajes: 5,
      habilidades_tecnicas: 'Edición', habilidades_interpersonales: 'Comunicación', reflexion_practica: 'Buena experiencia',
    };
    expect(componente.valido()).toBe(false); // falta elegir al menos una labor
    componente.cambiarMultiple('labores_principales', 'Branding', true);
    expect(componente.valido()).toBe(true);
    componente.respuesta.ambiente_laboral = null;
    expect(componente.valido()).toBe(false);
    componente.cambiarRespuesta('ambiente_laboral', 4);
    expect(componente.valido()).toBe(true);
    componente.cambiarRespuesta('actividades_ajenas', 'Sí');
    expect(componente.valido()).toBe(false); // aparece y se exige la explicación
    componente.cambiarRespuesta('detalle_actividades_ajenas', 'Apoyo administrativo');
    componente.cambiarMultiple('labores_principales', 'Otros (especificar)', true);
    expect(componente.valido()).toBe(false); // “Otros” requiere detalle
    componente.cambiarRespuesta('labores_otros_detalle', 'Contenido digital');
    expect(componente.valido()).toBe(true);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Si respondió Sí, especifique');
    http.verify();
  });

  it('envía todas las respuestas de la práctica elegida y actualiza la respuesta mostrada', async () => {
    const { fixture, http, componente } = await crearComponente();
    componente.seleccionar(7);
    componente.respuesta = {
      satisfaccion_practica: 4, satisfaccion_productos: 3, satisfaccion_trato: 5,
      remuneracion: 'Sí', movilizacion: 'No', alimentacion: 'Sí', actividades_ajenas: 'Sí',
      detalle_actividades_ajenas: 'Tareas de apoyo', labores_principales: ['Diseño gráfico y diagramación', 'Otros (especificar)'],
      labores_otros_detalle: 'Contenidos', ambiente_laboral: 5, comunicacion_equipo: 4,
      valoracion_aportes: 4, aprendizajes: 5, habilidades_tecnicas: 'Edición audiovisual',
      habilidades_interpersonales: 'Colaboración', reflexion_practica: 'Experiencia valiosa',
    };
    expect(componente.valido()).toBe(true);
    componente.guardar();
    const solicitud = http.expectOne('/api/estudiante/practicas/7/percepcion-centro');
    expect(solicitud.request.method).toBe('PUT');
    expect(solicitud.request.body.labores_principales).toEqual(['Diseño gráfico y diagramación', 'Otros (especificar)']);
    expect(solicitud.request.body.habilidades_tecnicas).toBe('Edición audiovisual');
    solicitud.flush({ data: solicitud.request.body });
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Percepción guardada correctamente.');
    expect(componente.practicas()[0].percepcion.satisfaccion_practica).toBe(4);
    http.verify();
  });
});
