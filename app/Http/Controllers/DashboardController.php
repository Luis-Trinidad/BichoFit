<?php

namespace App\Http\Controllers;

use App\Models\RoutineItem;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\TrainingStats;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $weekStart = now()->startOfWeek();

        $recentSessions = $user->workoutSessions()
            ->whereNotNull('finished_at')
            ->with('sets')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return Inertia::render('Dashboard', [
            'activeSession' => $user->workoutSessions()->active()->latest('id')->first(['id', 'started_at']),
            'week' => [
                'sessions' => $user->workoutSessions()
                    ->whereNotNull('finished_at')
                    ->where('date', '>=', $weekStart->toDateString())
                    ->count(),
                // Racha: semanas consecutivas completadas (3+ sesiones terminadas)
                'streak' => TrainingStats::streak($user),
            ],
            'recentSessions' => $recentSessions->map(fn (WorkoutSession $session) => [
                'id' => $session->id,
                'date' => $session->date->toDateString(),
                'exercises' => $session->sets->unique('exercise_id')->count(),
                'sets' => $session->sets->count(),
                'volumeKg' => (float) $session->sets->sum(fn ($set) => $set->reps * $set->weight_kg),
            ])->all(),
            'routines' => $user->routines()
                ->with('items.exercise')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($routine) => [
                    'id' => $routine->id,
                    'name' => $routine->name,
                    'days' => $routine->items->groupBy('day_of_week')->sortKeys()->map(fn ($items, $day) => [
                        'day' => (int) $day,
                        'dayName' => RoutineItem::dayName((int) $day),
                        'items' => $items->map(fn ($item) => [
                            'name' => $item->exercise->name,
                            'target' => $item->target,
                            'imageUrl' => $item->exercise->resolvedImageUrl(),
                        ])->values()->all(),
                    ])->values()->all(),
                ])->all(),
        ]);
    }
}
