<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltrarInformeCualitativoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'centro_id' => ['sometimes', 'nullable', 'integer', 'exists:centros_practica,id'],
            'fuente' => ['sometimes', 'nullable', Rule::in(['informe', 'encuesta', 'pauta'])],
            'nota' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
        ];
    }

    public function messages(): array
    {
        return [
            'centro_id.exists' => 'Selecciona un centro válido.',
            'fuente.in' => 'Selecciona una fuente válida.',
            'nota.between' => 'La nota debe estar entre 1 y 5.',
        ];
    }
}
