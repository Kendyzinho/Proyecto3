<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TipoPractica extends Model
{
    protected $table = 'tipos_practica';

    protected $fillable = [
        'malla_id', 'nombre', 'categoria', 'horas_requeridas', 'horas_presenciales_requeridas',
        'horas_autonomas_requeridas', 'prerrequisito', 'fecha_baja',
    ];

    protected static function booted(): void
    {
        static::creating(function (TipoPractica $tipo): void {
            if ($tipo->horas_presenciales_requeridas === null && $tipo->horas_autonomas_requeridas === null) {
                $tipo->horas_presenciales_requeridas = (int) $tipo->horas_requeridas;
                $tipo->horas_autonomas_requeridas = 0;
            }
        });
    }

    protected function casts(): array
    {
        return ['fecha_baja' => 'date'];
    }

    public function malla(): BelongsTo
    {
        return $this->belongsTo(Malla::class);
    }
}
