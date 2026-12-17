<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// HU-06: datos de una práctica de la malla (nombre, categoría, horas y prerrequisito)
class GuardarTipoPracticaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $presenciales = $this->input('horas_presenciales_requeridas');
        $autonomas = $this->input('horas_autonomas_requeridas');

        // Compatibilidad con clientes/seeders anteriores que solo envían el total.
        if ($presenciales === null && $autonomas === null && $this->input('horas_requeridas') !== null) {
            $presenciales = $this->input('horas_requeridas');
            $autonomas = 0;
        }

        $total = is_numeric($presenciales) && is_numeric($autonomas)
            ? (int) $presenciales + (int) $autonomas
            : $this->input('horas_requeridas');

        $this->merge([
            'nombre' => Str::squish((string) $this->input('nombre')),
            'prerrequisito' => $this->filled('prerrequisito') ? Str::squish((string) $this->input('prerrequisito')) : null,
            'horas_presenciales_requeridas' => $presenciales,
            'horas_autonomas_requeridas' => $autonomas,
            'horas_requeridas' => $total,
        ]);
    }

    public function rules(): array
    {
        $tipo = $this->route('tipo'); // null al agregar
        $mallaId = $tipo?->malla_id ?? $this->route('malla')?->id;

        return [
            'nombre' => [
                'required',
                'string',
                'max:60',
                // Dos prácticas de la misma malla no pueden llamarse igual
                Rule::unique('tipos_practica', 'nombre')
                    ->where('malla_id', $mallaId)
                    ->whereNull('fecha_baja')
                    ->ignore($tipo?->id),
            ],
            'categoria' => ['required', Rule::in(['laboral', 'profesional'])],
            'horas_presenciales_requeridas' => ['required', 'integer', 'between:0,1000'],
            'horas_autonomas_requeridas' => ['required', 'integer', 'between:0,1000'],
            'horas_requeridas' => ['required', 'integer', 'between:1,1000'],
            'prerrequisito' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingresa el nombre de la práctica.',
            'nombre.unique' => 'La malla ya tiene una práctica con ese nombre.',
            'categoria.required' => 'Elige la categoría.',
            'categoria.in' => 'La categoría no es válida.',
            'horas_presenciales_requeridas.required' => 'Ingresa las horas presenciales requeridas.',
            'horas_presenciales_requeridas.integer' => 'Las horas presenciales deben ser un número entero.',
            'horas_presenciales_requeridas.between' => 'Las horas presenciales deben estar entre 0 y 1000.',
            'horas_autonomas_requeridas.required' => 'Ingresa las horas autónomas requeridas.',
            'horas_autonomas_requeridas.integer' => 'Las horas autónomas deben ser un número entero.',
            'horas_autonomas_requeridas.between' => 'Las horas autónomas deben estar entre 0 y 1000.',
            'horas_requeridas.required' => 'El total de horas debe ser mayor que cero.',
            'horas_requeridas.integer' => 'El total de horas no es válido.',
            'horas_requeridas.between' => 'El total de horas debe estar entre 1 y 1000.',
        ];
    }
}
