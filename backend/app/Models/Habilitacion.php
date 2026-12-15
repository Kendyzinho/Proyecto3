<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Habilitacion extends Model
{
    protected $table = 'habilitaciones';

    protected $fillable = [
        'carga_id', 'estudiante_id', 'tipo_practica_id', 'periodo_id', 'cumple_prerrequisito',
        'horas_requeridas', 'horas_presenciales_requeridas', 'horas_autonomas_requeridas', 'fecha_induccion', 'observacion',
    ];

    protected static function booted(): void
    {
        static::creating(function (Habilitacion $habilitacion): void {
            $tipo = TipoPractica::find($habilitacion->tipo_practica_id);
            $presenciales = (int) ($tipo?->horas_presenciales_requeridas ?? 0);
            $autonomas = (int) ($tipo?->horas_autonomas_requeridas ?? 0);

            // Los clientes antiguos solo guardaban el total: se conserva como presencial.
            if ($presenciales + $autonomas === 0) {
                $presenciales = (int) ($habilitacion->horas_requeridas ?? $tipo?->horas_requeridas ?? 0);
            }

            $habilitacion->horas_presenciales_requeridas ??= $presenciales;
            $habilitacion->horas_autonomas_requeridas ??= $autonomas;
            $habilitacion->horas_requeridas ??= $presenciales + $autonomas;
        });
    }

    protected function casts(): array
    {
        return ['cumple_prerrequisito' => 'boolean', 'fecha_induccion' => 'date'];
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function tipoPractica(): BelongsTo
    {
        return $this->belongsTo(TipoPractica::class);
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class);
    }

    public function practicas(): HasMany
    {
        return $this->hasMany(Practica::class);
    }

    public function carga(): BelongsTo
    {
        return $this->belongsTo(CargaNomina::class, 'carga_id');
    }
}
