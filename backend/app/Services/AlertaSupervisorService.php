<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\Practica;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

// El supervisor(a) genera alertas sobre sus estudiantes. Las atienden Coordinación o Jefatura en la ficha
class AlertaSupervisorService
{
    // Sus estudiantes, para elegir sobre quién generar la alerta, y las alertas que ya envió
    public function delSupervisor(User $cuenta): array
    {
        $practicas = $this->suyas($cuenta)
            ->with(['habilitacion.estudiante.usuario', 'habilitacion.tipoPractica', 'supervisor.centro'])
            ->get()
            ->map(fn (Practica $practica) => [
                'id' => $practica->id,
                'estudiante' => $practica->habilitacion->estudiante->usuario->name,
                'tipo_practica' => $practica->habilitacion->tipoPractica->nombre,
                'centro' => $practica->supervisor->centro->nombre,
            ])
            ->sortBy('estudiante')->values();

        $enviadas = Alerta::where('tipo', 'supervisor')->where('reportada_por', $cuenta->id)
            ->with('practica.habilitacion.estudiante.usuario')
            ->orderByDesc('fecha_generada')->orderByDesc('id')->get()
            ->map(fn (Alerta $alerta) => [
                'id' => $alerta->id,
                'practica_id' => $alerta->practica_id,
                'estudiante' => $alerta->practica->habilitacion->estudiante->usuario->name,
                'motivo' => $alerta->motivo,
                'descripcion' => $alerta->descripcion,
                'fecha_generada' => $alerta->fecha_generada->toIso8601String(),
                // El supervisor(a) solo sabe si ya la revisaron, no la nota interna
                'fecha_atencion' => $alerta->fecha_atencion?->toIso8601String(),
            ]);

        return ['practicas' => $practicas, 'enviadas' => $enviadas];
    }

    public function generar(User $cuenta, int $practicaId, string $motivo, string $descripcion): Alerta
    {
        // Una práctica que no es suya responde como si no existiera
        $practica = $this->suyas($cuenta)->findOrFail($practicaId);

        return Alerta::create([
            'practica_id' => $practica->id,
            'tipo' => 'supervisor',
            'motivo' => $motivo,
            'descripcion' => $descripcion,
            'reportada_por' => $cuenta->id,
            'fecha_generada' => now(),
        ]);
    }

    // Prácticas formalizadas donde la cuenta es el supervisor(a)
    private function suyas(User $cuenta): Builder
    {
        return Practica::formalizadas()->whereHas('supervisor', fn ($q) => $q->where('user_id', $cuenta->id));
    }
}
