// HU-14: alertas tempranas sobre una práctica en curso
// 'supervisor' la genera el supervisor(a) a mano; las demás, la revisión diaria
export type TipoAlerta = 'abandono' | 'inasistencia' | 'sin_confirmar' | 'supervisor';

export type MotivoAlerta = 'conducta' | 'desempeno' | 'asistencia' | 'otro';

export const LUZ_ALERTA: Record<TipoAlerta, 'roja' | 'naranja' | 'amarilla'> = {
  abandono: 'roja',
  supervisor: 'roja',
  inasistencia: 'naranja',
  sin_confirmar: 'amarilla',
};

// Motivos que elige el supervisor(a); los mismos del backend
export const MOTIVOS_ALERTA: Record<MotivoAlerta, string> = {
  conducta: 'Conducta o actitud',
  desempeno: 'Desempeño',
  asistencia: 'Asistencia o puntualidad',
  otro: 'Otro',
};

// Qué pasó, contado desde la Coordinación (la fecha es el día o el lunes que originó la alerta)
export function textoAlerta(tipo: TipoAlerta, fecha: string | null, motivo: MotivoAlerta | null = null): string {
  const dia = fechaCorta(fecha);
  switch (tipo) {
    case 'supervisor':
      return `Alerta del supervisor: ${motivo ? MOTIVOS_ALERTA[motivo] : 'Otro'}`;
    case 'abandono':
      return `3 días seguidos sin marcar desde el ${dia}`;
    case 'inasistencia':
      return `Faltó el ${dia} y no lo justificó`;
    case 'sin_confirmar':
      return `Semana del ${dia} sin confirmar por el supervisor`;
  }
}

// 2026-11-16 → 16/11; con hora (ISO) usa la fecha local
export function fechaCorta(fecha: string | null): string {
  if (!fecha) return '';
  if (fecha.length === 10) {
    const [, mes, dia] = fecha.split('-');
    return `${dia}/${mes}`;
  }
  const d = new Date(fecha);
  return `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}`;
}
