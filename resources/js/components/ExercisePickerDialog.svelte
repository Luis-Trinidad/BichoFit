<script lang="ts">
    import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
    import { Badge } from '@/components/ui/badge';
    import { Input } from '@/components/ui/input';
    import { Spinner } from '@/components/ui/spinner';
    import Heart from '@lucide/svelte/icons/heart';
    import { buscar, similares } from '@/lib/exerciseSearch';
    import { alternarFavorito } from '@/lib/favorites';

    export interface ExerciseOption {
        id: number;
        name: string;
        nameEn?: string | null;
        muscle_group: string;
        imageUrl?: string | null;
        gifUrl?: string | null;
        target?: string | null;
        secondaryMuscles?: string[] | null;
    }

    let {
        open = $bindable(false),
        exercises = [],
        onselect,
        title = 'Añadir ejercicio',
        favoriteIds = [],
    }: {
        open?: boolean;
        exercises?: ExerciseOption[];
        onselect?: (id: number) => void;
        title?: string;
        favoriteIds?: number[];
    } = $props();

    let search = $state('');
    let favoritos = $state<Set<number>>(new Set(favoriteIds));

    const MAX_RESULTS = 60;

    async function toggleFavorito(id: number) {
        const previo = favoritos;
        const siguiente = new Set(previo);
        if (siguiente.has(id)) {
            siguiente.delete(id);
        } else {
            siguiente.add(id);
        }
        favoritos = siguiente; // optimista
        const resultado = await alternarFavorito(id);
        if (resultado === null) favoritos = previo; // revierte si falló
    }

    const results = $derived.by(() => {
        if (exercises.length === 0) return { items: [], total: 0, sugerencias: [] as ExerciseOption[] };

        const term = search.trim();
        if (!term) {
            // Sin búsqueda: favoritos primero (orden estable)
            const ordenados = [...exercises].sort(
                (a, b) => Number(favoritos.has(b.id)) - Number(favoritos.has(a.id)),
            );
            return { items: ordenados.slice(0, MAX_RESULTS), total: ordenados.length, sugerencias: [] as ExerciseOption[] };
        }

        const matches = buscar(exercises, term);
        if (matches.length > 0) {
            return { items: matches.slice(0, MAX_RESULTS), total: matches.length, sugerencias: [] as ExerciseOption[] };
        }
        // Nada exacto: sugiere parecidos en lugar de quedarse vacío
        return { items: [], total: 0, sugerencias: similares(exercises, term) as ExerciseOption[] };
    });
</script>

<Dialog bind:open>
    <DialogContent class="max-h-[85vh] overflow-hidden p-0">
        <div class="flex flex-col gap-3 border-b p-4 pb-3">
            <DialogTitle>{title}</DialogTitle>
            <DialogDescription>Busca por nombre ({results.total} disponibles).</DialogDescription>
            <Input
                type="search"
                placeholder="Buscar ejercicio…"
                bind:value={search}
                aria-label="Buscar ejercicio"
            />
        </div>
        <div class="max-h-[55vh] overflow-y-auto p-2">
            {#if exercises.length === 0}
                <div class="flex flex-col items-center gap-2 py-8 text-muted-foreground">
                    <Spinner class="size-5" />
                    <p class="text-sm">Cargando catálogo…</p>
                </div>
            {:else}
                <div class="flex flex-col">
                    {#each results.items as option (option.id)}
                        <div class="flex items-center gap-1 rounded-lg px-2 py-2 hover:bg-muted/60">
                            <button
                                class="flex min-w-0 flex-1 items-center gap-3 text-left"
                                onclick={() => {
                                    onselect?.(option.id);
                                    open = false;
                                    search = '';
                                }}
                            >
                                {#if option.imageUrl}
                                    <img
                                        src={option.imageUrl}
                                        alt=""
                                        loading="lazy"
                                        class="size-10 shrink-0 rounded-md bg-muted object-contain"
                                    />
                                {:else}
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-xs text-muted-foreground">
                                        {option.name.slice(0, 2)}
                                    </div>
                                {/if}
                                <span class="flex-1 truncate text-sm font-medium">{option.name}</span>
                                <Badge variant="outline" class="shrink-0 text-xs">{option.muscle_group}</Badge>
                            </button>
                            <button
                                class="shrink-0 p-1"
                                aria-label={favoritos.has(option.id) ? 'Quitar de favoritos' : 'Añadir a favoritos'}
                                onclick={() => toggleFavorito(option.id)}
                            >
                                <Heart
                                    class="size-4 {favoritos.has(option.id)
                                        ? 'fill-primary text-primary'
                                        : 'text-muted-foreground'}"
                                />
                            </button>
                        </div>
                    {/each}
                    {#if results.total > results.items.length}
                        <p class="py-3 text-center text-xs text-muted-foreground">
                            Mostrando {results.items.length} de {results.total}. Afina la búsqueda.
                        </p>
                    {:else if results.items.length === 0 && results.sugerencias.length > 0}
                        <p class="px-2 pt-3 text-xs text-muted-foreground">Sin resultados. Quizá buscabas:</p>
                        {#each results.sugerencias as option (option.id)}
                            <button
                                class="flex items-center gap-3 rounded-lg px-2 py-2 text-left hover:bg-muted/60"
                                onclick={() => {
                                    onselect?.(option.id);
                                    open = false;
                                    search = '';
                                }}
                            >
                                <span class="flex-1 truncate text-sm font-medium">{option.name}</span>
                                <Badge variant="outline" class="shrink-0 text-xs">{option.muscle_group}</Badge>
                            </button>
                        {/each}
                    {:else if results.items.length === 0}
                        <p class="py-6 text-center text-sm text-muted-foreground">Sin resultados para “{search}”.</p>
                    {/if}
                </div>
            {/if}
        </div>
    </DialogContent>
</Dialog>
