<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegistroDiario extends Model
{
    protected $table = 'registros_diarios';

    protected $fillable = [
        'practica_id', 'fecha', 'hora_entrada', 'hora_salida', 'actividades',
        'categoria_horas', 'validacion', 'justificacion', 'fecha_justificacion', 'recuperacion_programada',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'fecha_justificacion' => 'datetime',
            'recuperacion_programada' => 'date',
        ];
    }

    public function practica(): BelongsTo
    {
        return $this->belongsTo(Practica::class, 'practica_id');
    }

    public function decisiones(): HasMany
    {
        return $this->hasMany(DecisionRegistroDiario::class, 'registro_diario_id')->orderBy('fecha_hora')->orderBy('id');
    }
}
