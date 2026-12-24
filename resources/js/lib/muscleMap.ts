/**
 * Espejo en TypeScript de app/Support/MuscleMap.php: regiones corporales
 * del balance muscular y normalización de los identificadores anatómicos
 * en inglés del dataset (target y secondary_muscles) a región.
 * Mantén ambos archivos sincronizados.
 */

/** Región → etiqueta legible en español. */
export const REGION_LABELS: Record<string, string> = {
    cuello: 'Cuello',
    hombros: 'Hombros',
    pecho: 'Pecho',
    biceps: 'Bíceps',
    triceps: 'Tríceps',
    antebrazos: 'Antebrazos',
    core: 'Core',
    dorsales: 'Dorsales',
    trapecios: 'Trapecios',
    espalda_alta: 'Espalda alta',
    lumbar: 'Zona lumbar',
    gluteos: 'Glúteos',
    cuadriceps: 'Cuádriceps',
    isquios: 'Isquiotibiales',
    aductores: 'Aductores',
    pantorrillas: 'Pantorrillas',
    tobillos: 'Tobillos',
};

/** Regiones que se pintan en la figura frontal. */
export const FRONT_REGIONS = [
    'cuello',
    'hombros',
    'pecho',
    'biceps',
    'antebrazos',
    'core',
    'cuadriceps',
    'aductores',
    'tobillos',
] as const;

/** Regiones que se pintan en la figura dorsal. */
export const BACK_REGIONS = [
    'cuello',
    'hombros',
    'trapecios',
    'espalda_alta',
    'dorsales',
    'lumbar',
    'triceps',
    'antebrazos',
    'gluteos',
    'isquios',
    'pantorrillas',
] as const;

/** Identificador anatómico (EN, como en la BD) → región. */
export const MUSCLE_TO_REGION: Record<string, string> = {
    // target del dataset
    abs: 'core',
    pectorals: 'pecho',
    biceps: 'biceps',
    glutes: 'gluteos',
    delts: 'hombros',
    triceps: 'triceps',
    'upper back': 'espalda_alta',
    lats: 'dorsales',
    calves: 'pantorrillas',
    quads: 'cuadriceps',
    forearms: 'antebrazos',
    hamstrings: 'isquios',
    spine: 'lumbar',
    traps: 'trapecios',
    adductors: 'aductores',
    'serratus anterior': 'pecho',
    abductors: 'gluteos',
    'levator scapulae': 'cuello',
    // secondary_muscles del dataset
    shoulders: 'hombros',
    quadriceps: 'cuadriceps',
    core: 'core',
    chest: 'pecho',
    'hip flexors': 'core',
    obliques: 'core',
    'lower back': 'lumbar',
    rhomboids: 'espalda_alta',
    trapezius: 'trapecios',
    deltoids: 'hombros',
    'rear deltoids': 'hombros',
    brachialis: 'biceps',
    back: 'espalda_alta',
    ankles: 'tobillos',
    feet: 'tobillos',
    'rotator cuff': 'hombros',
    'latissimus dorsi': 'dorsales',
    'ankle stabilizers': 'tobillos',
    soleus: 'pantorrillas',
    wrists: 'antebrazos',
    'upper chest': 'pecho',
    'wrist flexors': 'antebrazos',
    'wrist extensors': 'antebrazos',
    abdominals: 'core',
    sternocleidomastoid: 'cuello',
    hands: 'antebrazos',
    groin: 'aductores',
    'grip muscles': 'antebrazos',
    'lower abs': 'core',
    'inner thighs': 'aductores',
    shins: 'pantorrillas',
};

/**
 * Regiones que activa un ejercicio según su músculo objetivo y
 * secundarios. Devuelve regiones únicas; los identificadores
 * desconocidos (p. ej. 'cardiovascular system') no mapean a ninguna.
 */
export function regionesDeEjercicio(
    target?: string | null,
    secondaryMuscles?: string[] | null,
): string[] {
    const regiones = new Set<string>();

    if (target) {
        const region = MUSCLE_TO_REGION[target];
        if (region) regiones.add(region);
    }
    for (const musculo of secondaryMuscles ?? []) {
        const region = MUSCLE_TO_REGION[musculo];
        if (region) regiones.add(region);
    }

    return [...regiones];
}
