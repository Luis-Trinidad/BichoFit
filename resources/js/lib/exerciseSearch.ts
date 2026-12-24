/**
 * Búsqueda de ejercicios compartida por la biblioteca y el selector.
 * Ignora acentos y mayúsculas, exige todas las palabras (AND) y sugiere
 * parecidos cuando la búsqueda exacta no encuentra nada.
 */

export interface EjercicioBuscable {
    name: string;
    nameEn?: string | null;
}

/** Minúsculas y sin diacríticos: "Prensa inclinada" → "prensa inclinada". */
export function normalizar(texto: string): string {
    return texto
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
}

/** Todas las palabras del término deben aparecer en el nombre (ES o EN). */
export function coincide(
    termino: string,
    ejercicio: EjercicioBuscable,
): boolean {
    const palabras = normalizar(termino).split(/\s+/).filter(Boolean);
    if (palabras.length === 0) return true;

    const pajar = normalizar(`${ejercicio.name} ${ejercicio.nameEn ?? ''}`);
    return palabras.every((palabra) => pajar.includes(palabra));
}

/** Filtra un catálogo por el término; catálogo vacío o término vacío = todo. */
export function buscar<T extends EjercicioBuscable>(
    catalogo: T[],
    termino: string,
): T[] {
    const term = termino.trim();
    if (!term) return catalogo;
    return catalogo.filter((ejercicio) => coincide(term, ejercicio));
}

function puntuacion(termino: string, ejercicio: EjercicioBuscable): number {
    const palabras = normalizar(termino).split(/\s+/).filter(Boolean);
    const nombre = normalizar(ejercicio.name);
    const nombreEn = normalizar(ejercicio.nameEn ?? '');

    let puntos = 0;
    for (const palabra of palabras) {
        // Palabra completa presente
        if (nombre.includes(palabra)) puntos += 3;
        else if (nombreEn.includes(palabra)) puntos += 2;
        // Prefijo de 4+ caracteres (tolerando lo que falte al escribir)
        else if (
            palabra.length >= 4 &&
            (nombre.startsWith(palabra.slice(0, 4)) ||
                nombreEn.startsWith(palabra.slice(0, 4)))
        )
            puntos += 1;
        else return 0; // sin relación: fuera
    }
    return puntos;
}

/** Sugerencias parecidas cuando la búsqueda exacta da 0 resultados. */
export function similares<T extends EjercicioBuscable>(
    catalogo: T[],
    termino: string,
    limite = 8,
): T[] {
    const term = termino.trim();
    if (!term) return [];
    return catalogo
        .map((ejercicio) => ({
            ejercicio,
            puntos: puntuacion(term, ejercicio),
        }))
        .filter((r) => r.puntos > 0)
        .sort((a, b) => b.puntos - a.puntos)
        .slice(0, limite)
        .map((r) => r.ejercicio);
}
