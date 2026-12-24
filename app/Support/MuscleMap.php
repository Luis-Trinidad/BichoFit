<?php

namespace App\Support;

/**
 * Normaliza los identificadores anatómicos en inglés del dataset de
 * ejercicios (target y secondary_muscles) a regiones corporales con
 * nombre en español snake_case, para pintar el balance muscular.
 *
 * Regiones (17): cuello, hombros, pecho, biceps, triceps, antebrazos,
 * core, dorsales, trapecios, espalda_alta, lumbar, gluteos, cuadriceps,
 * isquios, aductores, pantorrillas, tobillos.
 *
 * Ajustes mínimos documentados (identificadores sin región propia en la
 * lista, agrupados con la más cercana):
 * - 'serratus anterior' → pecho (pared torácica lateral, trabajo vecino al pecho).
 * - 'abductors' → gluteos (glúteo medio/menor; el catálogo propio agrupa la
 *   "Abducción de cadera" en Glúteos).
 * - 'levator scapulae' y 'sternocleidomastoid' → cuello.
 * - 'spine' → lumbar (el trabajo de espina cae en la zona baja).
 * - 'back' (genérica) → espalda_alta (espalda media/alta).
 * - 'hip flexors' → core (psoas, se activa con el trabajo de core).
 * - 'brachialis' → biceps (flexor del codo vecino al bíceps).
 * - 'wrists', 'hands' y 'grip muscles' → antebrazos (grupo del agarre).
 * - 'feet', 'ankles' y 'ankle stabilizers' → tobillos.
 * - 'shins' → pantorrillas (mismo segmento inferior de la pierna).
 * - 'cardiovascular system' no mapea a ninguna región.
 */
class MuscleMap
{
    /** target del dataset → región. 'cardiovascular system' queda fuera a propósito. */
    private const TARGETS = [
        'abs' => 'core',
        'pectorals' => 'pecho',
        'biceps' => 'biceps',
        'glutes' => 'gluteos',
        'delts' => 'hombros',
        'triceps' => 'triceps',
        'upper back' => 'espalda_alta',
        'lats' => 'dorsales',
        'calves' => 'pantorrillas',
        'quads' => 'cuadriceps',
        'forearms' => 'antebrazos',
        'hamstrings' => 'isquios',
        'spine' => 'lumbar',
        'traps' => 'trapecios',
        'adductors' => 'aductores',
        'serratus anterior' => 'pecho',
        'abductors' => 'gluteos',
        'levator scapulae' => 'cuello',
    ];

    /**
     * secondary_muscles del dataset → región. Incluye también los alias del
     * mapa de target (delts, quads, abs…) por robustez, por si algún registro
     * los usa como secundarios.
     */
    private const SECONDARIES = [
        'shoulders' => 'hombros',
        'hamstrings' => 'isquios',
        'forearms' => 'antebrazos',
        'triceps' => 'triceps',
        'biceps' => 'biceps',
        'quadriceps' => 'cuadriceps',
        'calves' => 'pantorrillas',
        'glutes' => 'gluteos',
        'core' => 'core',
        'chest' => 'pecho',
        'hip flexors' => 'core',
        'obliques' => 'core',
        'lower back' => 'lumbar',
        'rhomboids' => 'espalda_alta',
        'trapezius' => 'trapecios',
        'upper back' => 'espalda_alta',
        'traps' => 'trapecios',
        'deltoids' => 'hombros',
        'rear deltoids' => 'hombros',
        'brachialis' => 'biceps',
        'back' => 'espalda_alta',
        'ankles' => 'tobillos',
        'feet' => 'tobillos',
        'rotator cuff' => 'hombros',
        'latissimus dorsi' => 'dorsales',
        'ankle stabilizers' => 'tobillos',
        'soleus' => 'pantorrillas',
        'wrists' => 'antebrazos',
        'upper chest' => 'pecho',
        'wrist flexors' => 'antebrazos',
        'wrist extensors' => 'antebrazos',
        'abdominals' => 'core',
        'sternocleidomastoid' => 'cuello',
        'hands' => 'antebrazos',
        'groin' => 'aductores',
        'grip muscles' => 'antebrazos',
        'lower abs' => 'core',
        'lats' => 'dorsales',
        'inner thighs' => 'aductores',
        'shins' => 'pantorrillas',
        // Alias del mapa de target (ver comentario de arriba)
        'delts' => 'hombros',
        'quads' => 'cuadriceps',
        'abs' => 'core',
        'pectorals' => 'pecho',
        'spine' => 'lumbar',
        'adductors' => 'aductores',
        'abductors' => 'gluteos',
        'serratus anterior' => 'pecho',
        'levator scapulae' => 'cuello',
    ];

    /**
     * Regiones activadas por un ejercicio y su peso: el músculo objetivo
     * puntúa 1.0 y cada secundario 0.5. Los identificadores desconocidos
     * (p. ej. 'cardiovascular system') no mapean a ninguna región.
     *
     * @param  array<int, string>  $secondaries
     * @return array<string, float> región → peso
     */
    public static function regionsFor(?string $target, array $secondaries): array
    {
        $regions = [];

        if ($target !== null && isset(self::TARGETS[$target])) {
            $regions[self::TARGETS[$target]] = 1.0;
        }

        foreach ($secondaries as $muscle) {
            if (isset(self::SECONDARIES[$muscle])) {
                $region = self::SECONDARIES[$muscle];
                $regions[$region] = ($regions[$region] ?? 0.0) + 0.5;
            }
        }

        return $regions;
    }
}
