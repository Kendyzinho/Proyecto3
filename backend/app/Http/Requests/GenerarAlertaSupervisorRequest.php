<?php

namespace App\Http\Requests;

use App\Models\Alerta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// El supervisor(a) elige al estudiante, un motivo de la lista y describe lo que pasó
class GenerarAlertaSupervisorRequest extends FormRequest
{
    // La ruta ya exige el rol de supervisor(a)
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'practica_id' => ['required', 'integer'],
            'motivo' => ['required', Rule::in(array_keys(Alerta::MOTIVOS))],
            'descripcion' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'practica_id.required' => 'Elige al estudiante.',
            'motivo.required' => 'Elige el motivo de la alerta.',
            'motivo.in' => 'Elige un motivo de la lista.',
            'descripcion.required' => 'Describe lo que pasó.',
            'descripcion.max' => 'La descripción no puede superar los 1000 caracteres.',
        ];
    }
}
