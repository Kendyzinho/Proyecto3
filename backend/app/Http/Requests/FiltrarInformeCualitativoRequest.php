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
            'tipo_apreciacion' => ['sometimes', 'nullable', Rule::in(['fortaleza', 'debilidad', 'observacion'])],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo_apreciacion.in' => 'Selecciona un tipo de apreciación válido.',
        ];
    }
}
