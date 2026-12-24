<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExerciseRequest;
use App\Models\Exercise;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;

class ExerciseController extends Controller
{
    public function index(Request $request)
    {
        $exercises = Exercise::forUser($request->user()->id)
            ->orderBy('muscle_group')
            ->orderBy('name')
            ->get(['id', 'name', 'name_en', 'muscle_group', 'user_id', 'equipment', 'image_path', 'gif_path', 'target', 'secondary_muscles']);

        $grouped = $exercises
            ->groupBy('muscle_group')
            ->map(fn ($group) => $group->map(fn (Exercise $exercise) => [
                'id' => $exercise->id,
                'name' => $exercise->name,
                'nameEn' => $exercise->name_en,
                'isCustom' => $exercise->user_id !== null,
                'muscleGroup' => $exercise->muscle_group,
                'equipment' => $exercise->equipment,
                'imageUrl' => $exercise->resolvedImageUrl(),
                'hasGuide' => $exercise->gif_path !== null,
                'target' => $exercise->target,
                'secondaryMuscles' => $exercise->secondary_muscles,
            ])->all());

        return Inertia::render('exercises/Index', [
            'groups' => Arr::sortRecursive($grouped->all()),
            'favoriteIds' => $request->user()->favoriteExercises()->pluck('exercises.id')->all(),
        ]);
    }

    /** Marca o desmarca un ejercicio como favorito del usuario. */
    public function toggleFavorite(Request $request, Exercise $exercise)
    {
        $this->authorize('view', $exercise);

        $attached = $request->user()->favoriteExercises()->where('exercises.id', $exercise->id)->exists();
        if ($attached) {
            $request->user()->favoriteExercises()->detach($exercise->id);
        } else {
            $request->user()->favoriteExercises()->syncWithoutDetaching([$exercise->id]);
        }

        return response()->json(['favorited' => ! $attached]);
    }

    /** Detalle completo (guía GIF + pasos) para el diálogo de información. */
    public function show(Request $request, Exercise $exercise)
    {
        $this->authorize('view', $exercise);

        return response()->json([
            'id' => $exercise->id,
            'name' => $exercise->name,
            'muscleGroup' => $exercise->muscle_group,
            'equipment' => $exercise->equipment,
            'target' => $exercise->target,
            'secondaryMuscles' => $exercise->secondary_muscles,
            'description' => $exercise->description_es,
            'steps' => $exercise->instructions_es,
            'imageUrl' => $exercise->resolvedImageUrl(),
            'gifUrl' => $exercise->resolvedGifUrl(),
            'attribution' => $exercise->attribution,
        ]);
    }

    public function store(StoreExerciseRequest $request)
    {
        $exercise = $request->user()->exercises()->create($request->validated());

        return redirect()->route('exercises.index')->with('status', 'exercise-created');
    }

    public function destroy(Request $request, Exercise $exercise)
    {
        $this->authorize('delete', $exercise);

        $exercise->delete();

        return back()->with('status', 'exercise-deleted');
    }
}
