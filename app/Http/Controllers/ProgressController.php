<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\MuscleMap;
use App\Support\TrainingStats;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProgressController extends Controller
{
    public function __invoke(Request $request, ?int $exerciseId = null)
    {
        /** @var User $user */
        $user = $request->user();

        // Rango temporal (?rango=semana|30d|90d|todo): filtra las sesiones que
        // alimentan el balance muscular. Un valor desconocido vuelve a 30d.
        $rango = $request->query('rango', '30d');
        if (! in_array($rango, ['semana', '30d', '90d', 'todo'], true)) {
            $rango = '30d';
        }

        // Día desde el que se cuentan las sesiones terminadas; null = sin filtro
        $rangoDesde = match ($rango) {
            'semana' => now()->startOfWeek(),
            '30d' => now()->subDays(30),
            '90d' => now()->subDays(90),
            default => null,
        };

        // Volumen semanal (reps × peso) de las últimas 10 semanas — array plano
        // para poder acumular por referencia
        $weeks = [];
        foreach (range(0, 9) as $i) {
            $start = now()->startOfWeek()->subWeeks(9 - $i);
            $weeks[$start->format('o-W')] = [
                'label' => $start->translatedFormat('d M'),
                'volume' => 0.0,
            ];
        }

        $user->workoutSessions()
            ->whereNotNull('finished_at')
            ->where('date', '>=', now()->startOfWeek()->subWeeks(9))
            ->with('sets')
            ->get()
            ->each(function (WorkoutSession $session) use (&$weeks) {
                $key = $session->date->startOfWeek()->format('o-W');
                if (array_key_exists($key, $weeks)) {
                    $volume = $session->sets->sum(fn ($set) => $set->reps * $set->weight_kg);
                    $weeks[$key]['volume'] += (float) $volume;
                }
            });

        // Progresión por ejercicio: peso máximo y 1RM estimado (Epley) por sesión
        $exerciseProgression = $user->workoutSets()
            ->whereHas('session', fn ($q) => $q->whereNotNull('finished_at'))
            ->with('session:id,date', 'exercise:id,name')
            ->get()
            ->groupBy('exercise_id')
            ->map(function ($sets, $exerciseId) {
                $bySession = $sets
                    ->groupBy('session_id')
                    ->map(fn ($sessionSets) => [
                        'date' => $sessionSets->first()->session->date->toDateString(),
                        'topWeight' => (float) $sessionSets->max('weight_kg'),
                        'best1Rm' => (float) $sessionSets
                            ->map(fn ($set) => $set->weight_kg * (1 + $set->reps / 30))
                            ->max(),
                    ])
                    ->values();

                return [
                    'exerciseId' => $exerciseId,
                    'name' => $sets->first()->exercise->name,
                    'sessions' => $sets->unique('session_id')->count(),
                    'best1Rm' => $bySession->max('best1Rm'),
                    'prWeight' => $bySession->max('topWeight'),
                    'series' => $bySession->all(),
                ];
            })
            ->sortByDesc('sessions')
            ->values();

        $selected = $exerciseId
            ? $exerciseProgression->firstWhere('exerciseId', $exerciseId)
            : $exerciseProgression->first();

        // Composición corporal (báscula): serie por medición
        $bodyComp = $user->bodyScans()
            ->orderBy('scanned_at')
            ->get(['scanned_at', 'weight_kg', 'body_fat_pct', 'muscle_mass_kg', 'water_pct'])
            ->map(fn ($scan) => [
                'date' => $scan->scanned_at->toDateString(),
                'weightKg' => $scan->weight_kg !== null ? (float) $scan->weight_kg : null,
                'bodyFatPct' => $scan->body_fat_pct !== null ? (float) $scan->body_fat_pct : null,
                'muscleMassKg' => $scan->muscle_mass_kg !== null ? (float) $scan->muscle_mass_kg : null,
                'waterPct' => $scan->water_pct !== null ? (float) $scan->water_pct : null,
            ])
            ->values()
            ->all();

        // Tarjetas de estadísticas: sesiones terminadas (patrón del dashboard),
        // racha semanal y variación de peso corporal de los últimos 30 días
        $finishedSessions = $user->workoutSessions()->whereNotNull('finished_at');

        $scans = $user->bodyScans()
            ->where('scanned_at', '>=', now()->subDays(30)->toDateString())
            ->whereNotNull('weight_kg')
            ->orderBy('scanned_at')
            ->get(['weight_kg']);

        $statCards = [
            'totalWorkouts' => $finishedSessions->count(),
            'monthWorkouts' => (clone $finishedSessions)
                ->where('date', '>=', now()->startOfMonth()->toDateString())
                ->count(),
            'streak' => TrainingStats::streak($user),
            'weightDeltaKg' => $scans->count() >= 2
                ? round((float) $scans->last()->weight_kg - (float) $scans->first()->weight_kg, 2)
                : null,
        ];

        // Heatmap de actividad (últimos 365 días): minutos por día sumando la
        // duración (finished_at − started_at) de las sesiones terminadas con
        // ambos timestamps. Se agrupa en PHP con colecciones, igual que la racha.
        $heatmap = $user->workoutSessions()
            ->whereNotNull('finished_at')
            ->whereNotNull('started_at')
            ->where('date', '>=', now()->subDays(365)->toDateString())
            ->get(['date', 'started_at', 'finished_at'])
            ->groupBy(fn (WorkoutSession $session) => $session->date->toDateString())
            ->map(fn ($daySessions, $day) => [
                'date' => $day,
                'minutes' => (int) round($daySessions->sum(
                    fn (WorkoutSession $session) => ($session->finished_at->getTimestamp() - $session->started_at->getTimestamp()) / 60
                )),
            ])
            ->sortBy('date') // orden cronológico ascendente
            ->values()
            ->all();

        // Balance muscular: cada serie de una sesión terminada dentro del
        // rango suma el peso de sus regiones (objetivo 1.0, secundarios 0.5).
        // Las regiones sin series no aparecen (la ausencia también es "0").
        $scores = [];

        $user->workoutSessions()
            ->whereNotNull('finished_at')
            ->when($rangoDesde !== null, fn ($query) => $query->where('date', '>=', $rangoDesde->toDateString()))
            ->with('sets.exercise:id,target,secondary_muscles')
            ->get(['id', 'date'])
            ->each(function (WorkoutSession $session) use (&$scores) {
                foreach ($session->sets as $set) {
                    foreach (MuscleMap::regionsFor($set->exercise->target, $set->exercise->secondary_muscles ?? []) as $region => $weight) {
                        $scores[$region] = ($scores[$region] ?? 0.0) + $weight;
                    }
                }
            });

        // Nivel 0-4 por región, normalizando por la de mayor puntuación
        $maxScore = count($scores) > 0 ? max($scores) : 0.0;

        $muscleBalance = collect($scores)
            ->map(fn (float $score, string $region) => [
                'region' => $region,
                'score' => $score,
                'level' => $maxScore > 0.0 ? (int) round(($score / $maxScore) * 4) : 0,
            ])
            ->values()
            ->sortBy('region') // desempate alfabético (los sorts son estables desde PHP 8)
            ->sortByDesc('score') // orden principal: regiones más trabajadas primero
            ->values()
            ->all();

        return Inertia::render('progress/Index', [
            'bodyComp' => $bodyComp,
            'weeklyVolume' => array_values($weeks),
            'exercises' => $exerciseProgression
                ->map(fn ($exercise) => [
                    'exerciseId' => $exercise['exerciseId'],
                    'name' => $exercise['name'],
                    'sessions' => $exercise['sessions'],
                    'prWeight' => $exercise['prWeight'],
                    'best1Rm' => $exercise['best1Rm'],
                ])
                ->take(30)
                ->all(),
            'selected' => $selected,
            'statCards' => $statCards,
            'heatmap' => $heatmap,
            'muscleBalance' => $muscleBalance,
        ]);
    }
}
