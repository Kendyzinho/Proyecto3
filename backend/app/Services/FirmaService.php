<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

// HU-23: firma del Jefe de Carrera. Se guarda en la carpeta privada, una por cuenta
class FirmaService
{
    // Tamaño máximo con que se guarda, en píxeles
    private const ANCHO = 900;

    private const ALTO = 450;

    // Imagen lista para mostrar en la pantalla o en el PDF; null si no ha subido ninguna
    public function imagen(User $usuario): ?string
    {
        $contenido = Storage::get($this->ruta($usuario));

        return $contenido === null ? null : 'data:image/png;base64,'.base64_encode($contenido);
    }

    public function tiene(User $usuario): bool
    {
        return Storage::exists($this->ruta($usuario));
    }

    // Reemplaza la firma anterior
    public function guardar(User $usuario, UploadedFile $archivo): string
    {
        if (! Storage::put($this->ruta($usuario), $this->ajustar($archivo))) {
            throw new RuntimeException('No se pudo guardar la firma.');
        }

        return $this->imagen($usuario);
    }

    public function quitar(User $usuario): void
    {
        Storage::delete($this->ruta($usuario));
    }

    // Achica la imagen si es muy grande y la deja en PNG, sin perder el fondo transparente
    private function ajustar(UploadedFile $archivo): string
    {
        $original = @imagecreatefromstring($archivo->get());
        if (! $original) {
            throw ValidationException::withMessages(['firma' => 'No se pudo leer la imagen. Prueba con otra.']);
        }

        $escala = min(1, self::ANCHO / imagesx($original), self::ALTO / imagesy($original));
        $ancho = max(1, (int) round(imagesx($original) * $escala));
        $alto = max(1, (int) round(imagesy($original) * $escala));

        $imagen = imagecreatetruecolor($ancho, $alto);
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);
        imagecopyresampled($imagen, $original, 0, 0, 0, 0, $ancho, $alto, imagesx($original), imagesy($original));

        ob_start();
        imagepng($imagen);

        return ob_get_clean();
    }

    private function ruta(User $usuario): string
    {
        return "firmas/{$usuario->id}.png";
    }
}
