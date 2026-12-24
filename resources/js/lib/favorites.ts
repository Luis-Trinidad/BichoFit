/**
 * Alterna el favorito de un ejercicio contra el servidor.
 * Devuelve el nuevo estado (true = favorito), o null si la petición falló
 * para que la UI pueda revertir su cambio optimista.
 */
import { favorite as favoriteUrl } from '@/routes/exercises';

export async function alternarFavorito(id: number): Promise<boolean | null> {
    try {
        const response = await fetch(favoriteUrl({ exercise: id }).url, {
            method: 'POST',
            headers: {
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
                Accept: 'application/json',
            },
        });
        if (!response.ok) return null;
        const data = await response.json();
        return data.favorited === true;
    } catch {
        return null;
    }
}
