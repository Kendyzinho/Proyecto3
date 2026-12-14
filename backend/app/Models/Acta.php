<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// HU-23: un acta reúne los dictámenes que el Jefe visó juntos
class Acta extends Model
{
    protected $table = 'actas';

    protected $fillable = ['jefe_id', 'fecha_visacion', 'archivo_pdf'];

    protected function casts(): array
    {
        return ['fecha_visacion' => 'datetime'];
    }

    public function jefe(): BelongsTo
    {
        return $this->belongsTo(User::class, 'jefe_id');
    }

    public function dictamenes(): HasMany
    {
        return $this->hasMany(Dictamen::class);
    }
}
