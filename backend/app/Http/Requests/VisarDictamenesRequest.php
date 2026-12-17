<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// HU-23: dictámenes elegidos y la clave de la cuenta del Jefe para confirmar
class VisarDictamenesRequest extends FormRequest
{
    // La ruta ya exige el rol de Jefe
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dictamenes' => ['required', 'array'],
            'dictamenes.*' => ['integer', 'distinct'],
            // Se llama password para que Laravel no le recorte los espacios
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'dictamenes.required' => 'Elige al menos un dictamen.',
            'dictamenes.array' => 'Los dictámenes elegidos no son válidos.',
            'dictamenes.*.integer' => 'Uno de los dictámenes no es válido.',
            'dictamenes.*.distinct' => 'Hay un dictamen repetido.',
            'password.required' => 'Ingresa tu clave para confirmar.',
            'password.string' => 'La clave debe ser texto.',
        ];
    }
}
