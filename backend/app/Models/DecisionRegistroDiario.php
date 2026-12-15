<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// HU-26: cada respuesta del supervisor a una jornada se conserva como un evento inmutable.
class DecisionRegistroDiario extends Model
{
    protected $table = 'decisiones_registro_diario';

    protected $fillable = ['registro_diario_id', 'supervisor_id', 'validacion', 'fecha_hora'];

    protected function casts(): array
    {
        return ['fecha_hora' => 'datetime'];
    }

    public function registro(): BelongsTo
    {
        return $this->belongsTo(RegistroDiario::class, 'registro_diario_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Supervisor::class, 'supervisor_id');
    }
}
