import { HttpClient } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatRadioModule } from '@angular/material/radio';
import { MatSelectModule } from '@angular/material/select';

type Respuestas = Record<string, string | number | string[] | null>;
type Pregunta = { key: string; label: string; type: 'scale' | 'choice' | 'multiple' | 'text'; options?: string[]; conditional?: string };
interface Practica { id: number; tipo: string; centro: string; estado: string; percepcion: Respuestas | null }

@Component({
  selector: 'app-percepcion-centro',
  imports: [FormsModule, MatButtonModule, MatCheckboxModule, MatFormFieldModule, MatInputModule, MatRadioModule, MatSelectModule],
  templateUrl: './percepcion-centro.html',
  styleUrl: './percepcion-centro.scss',
})
export class PercepcionCentro {
  private readonly http = inject(HttpClient);
  protected readonly practicas = signal<Practica[]>([]);
  protected readonly seleccionada = signal<Practica | null>(null);
  protected readonly aviso = signal('');
  protected readonly guardando = signal(false);
  protected readonly cargando = signal(true);
  // "en_curso" → "en curso", para la lista de prácticas
  protected estadoPractica(valor: string | null): string {
    const etiquetas: Record<string, string> = {
      por_revisar: 'por revisar', devuelta: 'devuelta', confirmada: 'confirmada',
      en_curso: 'en curso', finalizada: 'finalizada', cancelada: 'cancelada',
    };
    return valor ? etiquetas[valor] ?? valor : 'pendiente';
  }
  protected readonly errorCarga = signal(false);
  protected readonly preguntas: Pregunta[] = [
    { key: 'satisfaccion_practica', label: '¿Qué tan satisfecho/a está con su práctica en general?', type: 'scale', options: ['1 — Nada satisfecho/a', '2', '3', '4', '5 — Muy satisfecho/a'] },
    { key: 'satisfaccion_productos', label: '¿Qué tan satisfecho/a está con la calidad de los productos o resultados de su trabajo?', type: 'scale', options: ['1 — Nada satisfecho/a', '2', '3', '4', '5 — Muy satisfecho/a'] },
    { key: 'satisfaccion_trato', label: '¿Qué tan satisfecho/a está con el trato recibido en el centro de práctica?', type: 'scale', options: ['1 — Nada satisfecho/a', '2', '3', '4', '5 — Muy satisfecho/a'] },
    { key: 'remuneracion', label: '¿Recibió pago o remuneración durante su práctica?', type: 'choice', options: ['Sí', 'No'] },
    { key: 'movilizacion', label: '¿Recibió ayuda para movilización?', type: 'choice', options: ['Sí', 'No', 'No era necesario por la distancia'] },
    { key: 'alimentacion', label: '¿Recibió ayuda para alimentación?', type: 'choice', options: ['Sí', 'No', 'No era necesario por la distancia'] },
    { key: 'actividades_ajenas', label: '¿Realizó actividades ajenas a Diseño y Multimedia?', type: 'choice', options: ['Sí', 'No'] },
    { key: 'detalle_actividades_ajenas', label: 'Si respondió Sí, especifique las actividades ajenas realizadas.', type: 'text', conditional: 'actividades_ajenas' },
    { key: 'labores_principales', label: '¿En qué labores participó principalmente? (Puede seleccionar más de una.)', type: 'multiple', options: ['Diseño gráfico y diagramación', 'Fotografía profesional', 'Producción audiovisual', 'Animación digital', 'Diseño y desarrollo web', 'Publicidad y marketing digital', 'Branding', 'Otros (especificar)'] },
    { key: 'labores_otros_detalle', label: 'Si seleccionó “Otros”, especifique.', type: 'text', conditional: 'labores_principales' },
    { key: 'ambiente_laboral', label: '¿Cómo calificaría el ambiente laboral del centro?', type: 'scale', options: ['1 — Muy malo', '2', '3', '4', '5 — Excelente'] },
    { key: 'comunicacion_equipo', label: '¿Cómo fue la comunicación con el equipo de trabajo?', type: 'scale', options: ['1 — Nada fluida y muy poco clara', '2', '3', '4', '5 — Muy fluida y clara'] },
    { key: 'valoracion_aportes', label: '¿En qué medida fueron valorados sus aportes?', type: 'scale', options: ['1 — No los valoraron', '2', '3', '4', '5 — Los valoraron mucho'] },
    { key: 'aprendizajes', label: '¿Cuánto aprendió durante su práctica?', type: 'scale', options: ['1 — No aprendí nada', '2', '3', '4', '5 — Aprendí mucho'] },
    { key: 'habilidades_tecnicas', label: '¿Qué habilidades técnicas desarrolló o fortaleció?', type: 'text' },
    { key: 'habilidades_interpersonales', label: '¿Qué habilidades interpersonales desarrolló o fortaleció?', type: 'text' },
    { key: 'reflexion_practica', label: '¿Cuál es su principal reflexión sobre la experiencia de práctica?', type: 'text' },
  ];
  protected readonly numeracion: Record<string, number> = {
    satisfaccion_practica: 1, satisfaccion_productos: 2, satisfaccion_trato: 3, remuneracion: 4,
    movilizacion: 5, alimentacion: 6, actividades_ajenas: 7, detalle_actividades_ajenas: 8,
    labores_principales: 9, labores_otros_detalle: 9, ambiente_laboral: 10, comunicacion_equipo: 11,
    valoracion_aportes: 12, aprendizajes: 13, habilidades_tecnicas: 14, habilidades_interpersonales: 15,
    reflexion_practica: 16,
  };
  protected readonly opcionesEscala = [1, 2, 3, 4, 5];
  protected readonly hoverEscala: Record<string, number> = {};
  protected respuesta: Respuestas = this.respuestaVacia();

  constructor() {
    this.http.get<{ data: Practica[] }>('/api/estudiante/percepciones-centro').subscribe({
      next: ({ data }) => { this.practicas.set(data); this.cargando.set(false); },
      error: () => { this.errorCarga.set(true); this.cargando.set(false); this.aviso.set('No se pudieron cargar tus prácticas.'); },
    });
  }

  protected seleccionar(id: number): void {
    const practica = this.practicas().find((item) => item.id === id) ?? null;
    this.seleccionada.set(practica);
    this.respuesta = { ...this.respuestaVacia(), ...(practica?.percepcion ?? {}) };
    this.aviso.set('');
  }

  protected valorTexto(key: string): string { return String(this.respuesta[key] ?? ''); }
  protected numeroPregunta(key: string): number { return this.numeracion[key]; }
  protected valorNumero(key: string): number | null { const valor = this.respuesta[key]; return typeof valor === 'number' ? valor : valor ? Number(valor) : null; }
  protected valorMostrado(key: string): number { return this.hoverEscala[key] || this.valorNumero(key) || 0; }
  protected estaMarcada(key: string, opcion: string): boolean { return Array.isArray(this.respuesta[key]) && (this.respuesta[key] as string[]).includes(opcion); }

  protected cambiarRespuesta(key: string, valor: string | number): void {
    this.respuesta[key] = valor;
    if (key === 'actividades_ajenas' && valor !== 'Sí') this.respuesta['detalle_actividades_ajenas'] = '';
    if (key === 'labores_principales' && !this.estaMarcada(key, 'Otros (especificar)')) this.respuesta['labores_otros_detalle'] = '';
  }

  protected cambiarMultiple(key: string, opcion: string, checked: boolean): void {
    const actuales = Array.isArray(this.respuesta[key]) ? this.respuesta[key] as string[] : [];
    this.respuesta[key] = checked ? [...new Set([...actuales, opcion])] : actuales.filter((valor) => valor !== opcion);
    if (key === 'labores_principales' && !this.estaMarcada(key, 'Otros (especificar)')) this.respuesta['labores_otros_detalle'] = '';
  }

  protected mostrarCondicional(key: string): boolean {
    if (key === 'detalle_actividades_ajenas') return this.respuesta['actividades_ajenas'] === 'Sí';
    if (key === 'labores_otros_detalle') return this.estaMarcada('labores_principales', 'Otros (especificar)');
    return true;
  }

  protected valido(): boolean {
    for (const pregunta of this.preguntas) {
      if (!this.mostrarCondicional(pregunta.key)) continue;
      const valor = this.respuesta[pregunta.key];
      if (pregunta.type === 'multiple' && (!Array.isArray(valor) || valor.length === 0)) return false;
      if (pregunta.type === 'scale' && (typeof valor !== 'number' || valor < 1 || valor > 5)) return false;
      if ((pregunta.type === 'choice' || pregunta.type === 'text') && (valor === null || valor === undefined || String(valor).trim() === '')) return false;
    }
    return true;
  }

  protected guardar(): void {
    const practica = this.seleccionada();
    if (!practica || !this.valido()) return;
    this.guardando.set(true);
    this.http.put<{ data: Respuestas }>(`/api/estudiante/practicas/${practica.id}/percepcion-centro`, this.respuesta).subscribe({
      next: ({ data }) => {
        this.respuesta = { ...this.respuestaVacia(), ...data };
        this.practicas.update((items) => items.map((item) => item.id === practica.id ? { ...item, percepcion: data } : item));
        this.aviso.set('Percepción guardada correctamente.');
        this.guardando.set(false);
      },
      error: () => { this.aviso.set('No se pudo guardar la percepción.'); this.guardando.set(false); },
    });
  }

  private respuestaVacia(): Respuestas {
    return Object.fromEntries(this.preguntas.map((pregunta) => [pregunta.key, pregunta.type === 'multiple' ? [] : pregunta.type === 'scale' ? null : '']));
  }
}
