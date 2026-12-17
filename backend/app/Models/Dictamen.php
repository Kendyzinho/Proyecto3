<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dictamen extends Model
{
    protected $table = 'dictamenes';

    protected $fillable = ['practica_id', 'coordinadora_id', 'acta_id', 'resultado', 'motivo', 'fecha'];

    protected function casts(): array
    {
        return ['fecha' => 'datetime'];
    }

    public function practica(): BelongsTo
    {
        return $this->belongsTo(Practica::class);
    }

    public function coordinadora(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinadora_id');
    }

    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class);
    }

    // HU-23: dictámenes sin visar; si la práctica tiene varios, solo cuenta el último
    public function scopePendientes(Builder $consulta): Builder
    {
        return $consulta->whereNull('dictamenes.acta_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dictamenes as posterior')
                ->whereColumn('posterior.practica_id', 'dictamenes.practica_id')
                ->where(fn ($q) => $q->whereColumn('posterior.fecha', '>', 'dictamenes.fecha')
                    ->orWhere(fn ($q) => $q->whereColumn('posterior.fecha', 'dictamenes.fecha')
                        ->whereColumn('posterior.id', '>', 'dictamenes.id'))));
    }
}
