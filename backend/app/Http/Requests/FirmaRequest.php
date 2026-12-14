<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// HU-23: imagen de la firma del Jefe de Carrera
class FirmaRequest extends FormRequest
{
    // La ruta ya exige el rol de Jefe
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'firma' => ['bail', 'required', 'file', 'max:2048', 'mimes:png,jpg,jpeg', 'dimensions:max_width=4000,max_height=4000'],
        ];
    }

    public function messages(): array
    {
        return [
            'firma.required' => 'Sube la imagen de tu firma.',
            'firma.file' => 'Sube la imagen de tu firma.',
            'firma.uploaded' => 'No se pudo subir la imagen. No puede pesar más de 2 MB.',
            'firma.max' => 'La imagen no puede pesar más de 2 MB.',
            'firma.mimes' => 'La firma debe ser una imagen PNG o JPG.',
            'firma.dimensions' => 'La imagen no puede medir más de 4000 × 4000 píxeles.',
        ];
    }
}
