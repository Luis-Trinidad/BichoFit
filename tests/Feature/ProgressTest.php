<?php

namespace Tests\Feature;

use App\Models\BodyScan;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use Carbon\CarbonImmutable;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as InertiaPage;
use Tests\TestCase;

class ProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_es_redirigido_a_login(): void
    {
        $this->get(route('progress.show'))->assertRedirect(route('login'));
    }

    public function test_stat_cards_cuenta_sesiones_racha_y_delta_de_peso(): void
    {
        $user = User::factory()->create();

        // 4 sesiones hoy: cuentan para el mes y para la racha (semana actual)
        foreach (range(1, 4) as $i) {
            $this->sesionTerminada($user, today(), 60);
        }

        // 3 sesiones hace dos meses: cuentan el total pero ni mes ni racha
        foreach (range(1, 3) as $i) {
            $this->sesionTerminada($user, today()->subMonths(2), 45);
        }

        // La sesión activa de hoy no cuenta en ninguna tarjeta
        $this->sesionActiva($user, today());

        // Báscula: una medición fuera de la ventana de 30 días y dos dentro
        BodyScan::factory()->for($user)->create(['scanned_at' => today()->subDays(40), 'weight_kg' => 90.0]);
        BodyScan::factory()->for($user)->create(['scanned_at' => today()->subDays(5), 'weight_kg' => 80.5]);
        BodyScan::factory()->for($user)->create(['scanned_at' => today()->subDay(), 'weight_kg' => 78.0]);

        $this->actingAs($user)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->component('progress/Index')
                ->where('statCards.totalWorkouts', 7)
                ->where('statCards.monthWorkouts', 4)
                ->where('statCards.streak', 1)
                ->where('statCards.weightDeltaKg', -2.5));
    }

    public function test_stat_cards_da_null_sin_dos_mediciones_de_peso(): void
    {
        $user = User::factory()->create();

        // Una sola medición dentro de la ventana: delta no calculable
        BodyScan::factory()->for($user)->create(['scanned_at' => today()->subDay(), 'weight_kg' => 80.5]);
        BodyScan::factory()->for($user)->create(['scanned_at' => today()->subDays(60), 'weight_kg' => 90.0]);

        $this->actingAs($user)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->where('statCards.totalWorkouts', 0)
                ->where('statCards.monthWorkouts', 0)
                ->where('statCards.streak', 0)
                ->whereNull('statCards.weightDeltaKg'));
    }

    public function test_heatmap_suma_los_minutos_por_dia(): void
    {
        $user = User::factory()->create();

        // Dos sesiones hoy: 90 + 45 minutos el mismo día
        $this->sesionTerminada($user, today(), 90);
        $this->sesionTerminada($user, today(), 45);
        // Hace dos días: 60 minutos
        $this->sesionTerminada($user, today()->subDays(2), 60);
        // Fuera de la ventana de 365 días
        $this->sesionTerminada($user, today()->subDays(400), 30);
        // Sesión activa: no suma minutos
        $this->sesionActiva($user, today());

        $this->actingAs($user)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->component('progress/Index')
                ->where('heatmap', [
                    ['date' => today()->subDays(2)->toDateString(), 'minutes' => 60],
                    ['date' => today()->toDateString(), 'minutes' => 135],
                ]));
    }

    public function test_muscle_balance_puntua_objetivo_y_secundarios(): void
    {
        $user = User::factory()->create();

        // 2 series de un ejercicio de pecho con secundarios tríceps y hombros:
        // pecho 2.0 (2 × 1.0), triceps 1.0 y hombros 1.0 (2 × 0.5)
        $press = Exercise::factory()->create([
            'target' => 'pectorals',
            'secondary_muscles' => ['triceps', 'delts'],
        ]);
        $sesion = $this->sesionTerminada($user, today(), 60);
        WorkoutSet::factory()->count(2)->for($sesion, 'session')->create([
            'exercise_id' => $press->id,
            'reps' => 10,
            'weight_kg' => 60,
        ]);

        // Las series de otro usuario no influyen en el balance propio
        $otro = User::factory()->create();
        $sesionAjena = $this->sesionTerminada($otro, today(), 60);
        WorkoutSet::factory()->for($sesionAjena, 'session')->create(['exercise_id' => $press->id]);

        $this->actingAs($user)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->where('muscleBalance', [
                    ['region' => 'pecho', 'score' => 2, 'level' => 4],
                    ['region' => 'hombros', 'score' => 1, 'level' => 2],
                    ['region' => 'triceps', 'score' => 1, 'level' => 2],
                ]));
    }

    public function test_muscle_balance_sin_datos_o_con_cardio_queda_vacio(): void
    {
        $user = User::factory()->create();

        // El catálogo cardíaco no mapea a ninguna región anatómica
        $cinta = Exercise::factory()->create([
            'target' => 'cardiovascular system',
            'secondary_muscles' => [],
        ]);
        $sesion = $this->sesionTerminada($user, today(), 30);
        WorkoutSet::factory()->for($sesion, 'session')->create(['exercise_id' => $cinta->id]);

        $this->actingAs($user)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->where('muscleBalance', []));

        // Sin series, el nivel normalizado no puede dividir entre cero
        $otro = User::factory()->create();
        $this->actingAs($otro)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->where('muscleBalance', []));
    }

    public function test_el_rango_filtra_el_balance_muscular(): void
    {
        $user = User::factory()->create();
        $press = Exercise::factory()->create([
            'target' => 'pectorals',
            'secondary_muscles' => ['triceps'],
        ]);

        // Hoy: 2 series (cuentan en todos los rangos)
        $hoy = $this->sesionTerminada($user, today(), 60);
        WorkoutSet::factory()->count(2)->for($hoy, 'session')->create(['exercise_id' => $press->id]);

        // Hace 10 días: 1 serie (30d, 90d y todo; nunca en la semana actual)
        $reciente = $this->sesionTerminada($user, today()->subDays(10), 60);
        WorkoutSet::factory()->for($reciente, 'session')->create(['exercise_id' => $press->id]);

        // Hace 80 días: 1 serie (90d y todo)
        $antigua = $this->sesionTerminada($user, today()->subDays(80), 60);
        WorkoutSet::factory()->for($antigua, 'session')->create(['exercise_id' => $press->id]);

        // Hace 500 días: 1 serie (solo todo)
        $muyAntigua = $this->sesionTerminada($user, today()->subDays(500), 60);
        WorkoutSet::factory()->for($muyAntigua, 'session')->create(['exercise_id' => $press->id]);

        // 30d por defecto (sin ?rango): hoy + hace 10 días
        $this->assertBalance($user, [
            ['region' => 'pecho', 'score' => 3, 'level' => 4],
            ['region' => 'triceps', 'score' => 1.5, 'level' => 2],
        ]);

        // Un valor desconocido vuelve al 30d por defecto
        $this->assertBalance($user, [
            ['region' => 'pecho', 'score' => 3, 'level' => 4],
            ['region' => 'triceps', 'score' => 1.5, 'level' => 2],
        ], 'no-existe');

        // Semana: solo las sesiones de hoy
        $this->assertBalance($user, [
            ['region' => 'pecho', 'score' => 2, 'level' => 4],
            ['region' => 'triceps', 'score' => 1, 'level' => 2],
        ], 'semana');

        // 90 días: además las de hace 10 y 80 días
        $this->assertBalance($user, [
            ['region' => 'pecho', 'score' => 4, 'level' => 4],
            ['region' => 'triceps', 'score' => 2, 'level' => 2],
        ], '90d');

        // Todo: sin filtro, entran también las de hace 500 días
        $this->assertBalance($user, [
            ['region' => 'pecho', 'score' => 5, 'level' => 4],
            ['region' => 'triceps', 'score' => 2.5, 'level' => 2],
        ], 'todo');
    }

    public function test_la_pagina_mantiene_las_props_existentes(): void
    {
        $user = User::factory()->create();
        $this->seed(ExerciseSeeder::class);
        $exercise = Exercise::whereNull('user_id')->first();

        $sesion = $this->sesionTerminada($user, today(), 60);
        WorkoutSet::factory()->for($sesion, 'session')->create(['exercise_id' => $exercise->id]);

        $this->actingAs($user)->get(route('progress.show'))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->component('progress/Index')
                ->has('weeklyVolume', 10)
                ->has('exercises')
                ->has('selected')
                ->has('bodyComp'));
    }

    /** Sesión terminada con la duración dada, empezando a las 10:00 del día. */
    private function sesionTerminada(User $user, Carbon|CarbonImmutable $dia, int $minutos = 75): WorkoutSession
    {
        $inicio = $dia->setTime(10, 0);

        return WorkoutSession::factory()->for($user)->create([
            'date' => $dia,
            'started_at' => $inicio,
            'finished_at' => $inicio->copy()->addMinutes($minutos),
        ]);
    }

    /** Sesión en curso (sin terminar). */
    private function sesionActiva(User $user, Carbon|CarbonImmutable $dia): WorkoutSession
    {
        return WorkoutSession::factory()->for($user)->active()->create([
            'date' => $dia,
            'started_at' => $dia->setTime(10, 0),
        ]);
    }

    /** Comprueba el balance muscular para el rango solicitado. */
    private function assertBalance(User $user, array $esperado, ?string $rango = null): void
    {
        $parametros = $rango !== null ? ['rango' => $rango] : [];

        $this->actingAs($user)->get(route('progress.show', $parametros))
            ->assertOk()
            ->assertInertia(fn (InertiaPage $page) => $page
                ->where('muscleBalance', $esperado));
    }
}
