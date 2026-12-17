<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// HU-23: un acta reúne los dictámenes que el Jefe visó juntos
class Acta extends Model
{
    protected $table = 'actas';

    protected $fillable = ['jefe_id', 'fecha_visacion', 'archivo_pdf', 'anulada_en', 'anulada_por', 'motivo_anulacion'];

    protected function casts(): array
    {
        return ['fecha_visacion' => 'datetime', 'anulada_en' => 'datetime'];
    }

    public function jefe(): BelongsTo
    {
        return $this->belongsTo(User::class, 'jefe_id');
    }

    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    public function estaAnulada(): bool
    {
        return $this->anulada_en !== null;
    }

    public function dictamenes(): HasMany
    {
        return $this->hasMany(Dictamen::class);
    }
}
