<?php

namespace App\Support;

use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Support\Collection;

/** Estadísticas de entrenamiento reutilizables del usuario. */
class TrainingStats
{
    /**
     * Racha de semanas completadas seguidas: una semana cuenta cuando
     * tiene al menos 3 sesiones terminadas. La semana en curso entra a
     * la cadena al alcanzar las 3; hacia atrás todas deben cumplirla.
     */
    public static function streak(User $user): int
    {
        /** @var Collection<int, WorkoutSession> $sesiones */
        $sesiones = $user->workoutSessions()
            ->whereNotNull('finished_at')
            ->get(['date']);

        $perWeek = $sesiones
            ->groupBy(fn (WorkoutSession $session) => $session->date->startOfWeek()->format('o-W'))
            ->map->count();

        $cursor = now()->startOfWeek();
        $streak = 0;

        // La semana actual rompe la cadena solo cuando ya pasó y no se completó
        if (($perWeek[$cursor->format('o-W')] ?? 0) < 3) {
            $cursor = $cursor->subWeek();

            if (($perWeek[$cursor->format('o-W')] ?? 0) < 3) {
                return 0;
            }
        }

        while (($perWeek[$cursor->format('o-W')] ?? 0) >= 3) {
            $streak++;
            $cursor = $cursor->subWeek();
        }

        return $streak;
    }
}
