import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MAT_DIALOG_DATA } from '@angular/material/dialog';

import { Acta } from './actas-api';
import { MotivoAnulacion } from './motivo-anulacion';

const ANULADA: Acta = {
  id: 2, fecha_visacion: '2026-11-20T10:00:00-03:00', jefe: 'Ignacio Yaña', total: 0, aprobados: 0, reprobados: 0,
  anulada_en: '2026-11-21T09:30:00-03:00', anulada_por: 'Ignacio Yaña',
  motivo_anulacion: 'Se incluyó por error a un estudiante que todavía no terminaba su práctica.',
};

describe('MotivoAnulacion', () => {
  let fixture: ComponentFixture<MotivoAnulacion>;

  beforeEach(() => {
    TestBed.configureTestingModule({ imports: [MotivoAnulacion], providers: [{ provide: MAT_DIALOG_DATA, useValue: ANULADA }] });
    fixture = TestBed.createComponent(MotivoAnulacion);
    fixture.detectChanges();
  });

  it('muestra la fecha, quién la anuló y el motivo completo', () => {
    const texto = (fixture.nativeElement as HTMLElement).textContent!;
    expect(texto).toContain('Acta N° 2 anulada');
    expect(texto).toContain('21-11-2026 09:30');
    expect(texto).toContain('Ignacio Yaña');
    expect(texto).toContain('Se incluyó por error a un estudiante que todavía no terminaba su práctica.');
  });
});
