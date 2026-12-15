<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// HU-23: motivo de la anulación y la clave del Jefe para confirmar
class AnularActaRequest extends FormRequest
{
    // La ruta ya exige el rol de Jefe
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'max:1000'],
            // Se llama password para que Laravel no le recorte los espacios
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Escribe el motivo de la anulación.',
            'motivo.string' => 'El motivo debe ser texto.',
            'motivo.max' => 'El motivo no puede tener más de 1000 caracteres.',
            'password.required' => 'Ingresa tu clave para confirmar.',
            'password.string' => 'La clave debe ser texto.',
        ];
    }
}
