export type ValidacionDiaria = 'pendiente' | 'confirmado' | 'rechazado';
export type TipoRegistroDiario = 'jornada' | 'inasistencia';
export type CategoriaHoras = 'presencial' | 'autonoma';

export interface RegistroDiario {
  id: number;
  fecha: string;
  hora_entrada: string | null;
  hora_salida: string | null;
  actividades: string | null;
  categoria_horas: CategoriaHoras | null;
  validacion: ValidacionDiaria;
  justificacion: string | null;
  fecha_justificacion: string | null;
  recuperacion_programada: string | null;
  es_inasistencia: boolean;
  es_recuperacion: boolean;
  horas: number;
  editable: boolean;
  decisiones: Array<{ validacion: Exclude<ValidacionDiaria, 'pendiente'>; supervisor: string | null; fecha_hora: string }>;
}

export interface PracticaBitacora {
  id: number;
  tipo_practica: string | null;
  centro: string | null;
  supervisor: string | null;
  estado: string | null;
  fecha_inicio: string | null;
  fecha_fin: string | null;
  horas_requeridas: number;
  horas_presenciales_requeridas: number;
  horas_autonomas_requeridas: number;
  minutos_confirmados: number;
  horas_confirmadas: number;
  porcentaje_avance: number;
  minutos_presenciales_confirmados: number;
  horas_presenciales_confirmadas: number;
  porcentaje_avance_presencial: number;
  minutos_autonomos_confirmados: number;
  horas_autonomas_confirmadas: number;
  porcentaje_avance_autonomo: number;
  puede_registrar: boolean;
  registros?: RegistroDiario[];
  horario?: Array<{ vigente_desde: string; dias: Array<{ dia_semana: number; hora_inicio: string; hora_fin: string }> }>;
}

/** Respuesta de detalle: conserva explícitamente el contrato de progreso y registros de la API. */
export interface PracticaBitacoraDetalle extends PracticaBitacora {
  registros: RegistroDiario[];
}

export interface GuardarJornada {
  tipo: 'jornada';
  hora_entrada: string;
  hora_salida: string;
  categoria_horas: CategoriaHoras;
  actividades: string;
}

export interface InformarInasistencia {
  tipo: 'inasistencia';
  justificacion: string;
  recuperacion_programada: string;
}
