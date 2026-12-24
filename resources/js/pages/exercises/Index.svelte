<script module lang="ts">
    import { index } from '@/routes/exercises';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Ejercicios',
                href: index(),
            },
        ],
    };
</script>

<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import AppHead from '@/components/AppHead.svelte';
    import ExerciseDetailDialog from '@/components/ExerciseDetailDialog.svelte';
    import BodyMap from '@/components/body/BodyMap.svelte';
    import Heart from '@lucide/svelte/icons/heart';
    import X from '@lucide/svelte/icons/x';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { Card, CardContent } from '@/components/ui/card';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { destroy as destroyExercise, store as storeExercise } from '@/routes/exercises';
    import { page } from '@inertiajs/svelte';
    import InputError from '@/components/InputError.svelte';
    import { buscar, similares } from '@/lib/exerciseSearch';
    import { alternarFavorito } from '@/lib/favorites';
    import { REGION_LABELS, regionesDeEjercicio } from '@/lib/muscleMap';
    import { cn } from '@/lib/utils';

    interface ExerciseItem {
        id: number;
        name: string;
        nameEn?: string | null;
        isCustom: boolean;
        muscleGroup: string;
        equipment?: string | null;
        imageUrl?: string | null;
        hasGuide: boolean;
        target?: string | null;
        secondaryMuscles?: string[] | null;
    }

    let {
        groups,
        favoriteIds = [],
    }: {
        groups: Record<string, ExerciseItem[]>;
        favoriteIds?: number[];
    } = $props();

    const MUSCLE_GROUPS = [
        'Pecho',
        'Espalda',
        'Hombros',
        'Bíceps',
        'Tríceps',
        'Piernas',
        'Glúteos',
        'Core',
        'Cardio',
        'Antebrazo',
        'Cuello',
        'Otro',
    ];

    let search = $state('');
    let expandedGroups = $state<string[]>([]);
    let detailExerciseId = $state<number | null>(null);
    let favoritos = $state<Set<number>>(new Set(favoriteIds));

    // --- filtros combinables con la búsqueda ---
    let filtroGrupo = $state<string | null>(null);
    let filtroEquipo = $state('');
    let filtroRegion = $state<string | null>(null);

    const MAX_SEARCH_RESULTS = 80;

    const todos = $derived(Object.values(groups).flat());

    const equipos = $derived(
        [...new Set(todos.map((e) => e.equipment).filter((equipo) => Boolean(equipo)))].sort((a, b) =>
            a!.localeCompare(b!, 'es'),
        ),
    );

    const favoritosItems = $derived(todos.filter((e) => favoritos.has(e.id)));

    const hayFiltros = $derived(Boolean(search.trim() || filtroGrupo || filtroEquipo || filtroRegion));

    const filtrados = $derived.by(() => {
        let base = todos;
        if (filtroGrupo) base = base.filter((e) => e.muscleGroup === filtroGrupo);
        if (filtroEquipo) base = base.filter((e) => e.equipment === filtroEquipo);
        if (filtroRegion) {
            base = base.filter((e) => regionesDeEjercicio(e.target, e.secondaryMuscles).includes(filtroRegion!));
        }
        return base;
    });

    const searchResults = $derived.by(() => {
        if (!hayFiltros) return null;

        const term = search.trim();
        const matches = term ? buscar(filtrados, term) : filtrados;

        if (term && matches.length === 0) {
            // Nada exacto: sugiere parecidos de todo el catálogo
            return { items: [], total: 0, sugerencias: similares(todos, term) };
        }
        return { items: matches.slice(0, MAX_SEARCH_RESULTS), total: matches.length, sugerencias: [] };
    });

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
        if (resultado === null) {
            favoritos = previo; // revierte si falló
            toast.error('No se pudo actualizar el favorito.');
        }
    }

    function alternarRegion(region: string) {
        filtroRegion = filtroRegion === region ? null : region;
    }

    function limpiarFiltros() {
        filtroGrupo = null;
        filtroEquipo = '';
        filtroRegion = null;
        search = '';
    }

    function toggleGroup(group: string) {
        expandedGroups = expandedGroups.includes(group)
            ? expandedGroups.filter((g) => g !== group)
            : [...expandedGroups, group];
    }

    // --- crear ejercicio propio ---
    let createOpen = $state(false);
    let name = $state('');
    let muscleGroup = $state('Pecho');

    function submit() {
        router.post(
            storeExercise().url,
            { name, muscle_group: muscleGroup },
            {
                onSuccess: () => {
                    createOpen = false;
                    name = '';
                    muscleGroup = 'Pecho';
                    toast.success('Ejercicio creado');
                },
            },
        );
    }

    function remove(exercise: ExerciseItem) {
        if (confirm(`¿Borrar "${exercise.name}"? Los entrenamientos pasados no se afectan.`)) {
            router.delete(destroyExercise({ exercise: exercise.id }).url, { preserveScroll: true });
        }
    }
</script>

<AppHead title="Ejercicios" />

<div class="flex flex-col gap-4 p-4">
    <header class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">Ejercicios</h1>
            <p class="text-sm text-muted-foreground">
                {todos.length.toLocaleString('es')} ejercicios con guía visual.
            </p>
        </div>
        <Button variant="outline" onclick={() => (createOpen = true)}>Crear</Button>
    </header>

    <Input
        type="search"
        placeholder="Buscar ejercicio… (ej. banca, curl, sentadilla)"
        bind:value={search}
        aria-label="Buscar ejercicio"
    />

    <!-- Filtros: grupo muscular y equipamiento -->
    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap gap-1.5">
            {#each MUSCLE_GROUPS as grupo (grupo)}
                <button
                    class={cn(
                        'rounded-full border px-3 py-1 text-xs font-medium transition-all active:scale-95',
                        filtroGrupo === grupo
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-background text-muted-foreground hover:bg-muted',
                    )}
                    onclick={() => (filtroGrupo = filtroGrupo === grupo ? null : grupo)}
                >
                    {grupo}
                </button>
            {/each}
        </div>
        <div class="flex items-center gap-2">
            <Select type="single" bind:value={filtroEquipo}>
                <SelectTrigger class="h-8 w-full text-xs" aria-label="Filtrar por equipamiento">
                    {filtroEquipo || 'Todo el equipamiento'}
                </SelectTrigger>
                <SelectContent>
                    {#each equipos as equipo (equipo)}
                        <SelectItem value={equipo!}>{equipo}</SelectItem>
                    {/each}
                </SelectContent>
            </Select>
            {#if filtroGrupo || filtroEquipo || filtroRegion}
                <Button variant="ghost" size="sm" class="h-8 shrink-0 text-xs" onclick={limpiarFiltros}>
                    <X class="size-3.5" /> Limpiar
                </Button>
            {/if}
        </div>
        {#if filtroRegion}
            <div class="flex items-center gap-1.5 text-xs text-muted-foreground">
                Región: <Badge variant="secondary">{REGION_LABELS[filtroRegion] ?? filtroRegion}</Badge>
                <button class="underline" onclick={() => (filtroRegion = null)}>quitar</button>
            </div>
        {/if}
    </div>

    <!-- Mapa corporal: toca una región para filtrar -->
    <Card>
        <CardContent class="py-4">
            <p class="mb-2 text-sm font-semibold">Buscar por zona del cuerpo</p>
            <BodyMap balance={[]} compact selected={filtroRegion} onRegionClick={alternarRegion} />
        </CardContent>
    </Card>

    {#if searchResults}
        <Card>
            <CardContent class="flex flex-col divide-y p-1">
                {#each searchResults.items as exercise (exercise.id)}
                    <div class="flex items-center gap-3 py-2 pl-2 pr-1">
                        <button
                            class="flex min-w-0 flex-1 items-center gap-3 text-left"
                            onclick={() => (detailExerciseId = exercise.id)}
                        >
                            {#if exercise.imageUrl}
                                <img
                                    src={exercise.imageUrl}
                                    alt=""
                                    loading="lazy"
                                    class="size-10 shrink-0 rounded-md bg-muted object-contain"
                                />
                            {:else}
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-xs text-muted-foreground">
                                    {exercise.name.slice(0, 2)}
                                </div>
                            {/if}
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium">{exercise.name}</span>
                                {#if exercise.equipment}
                                    <span class="block truncate text-xs text-muted-foreground">
                                        {exercise.equipment}{exercise.hasGuide ? ' · guía' : ''}
                                    </span>
                                {/if}
                            </span>
                        </button>
                        <button
                            class="shrink-0 p-1"
                            aria-label={favoritos.has(exercise.id) ? 'Quitar de favoritos' : 'Añadir a favoritos'}
                            onclick={() => toggleFavorito(exercise.id)}
                        >
                            <Heart
                                class="size-4 {favoritos.has(exercise.id)
                                    ? 'fill-primary text-primary'
                                    : 'text-muted-foreground'}"
                            />
                        </button>
                        {#if exercise.isCustom}
                            <Badge variant="secondary" class="shrink-0 text-xs">tuyo</Badge>
                            <Button
                                size="sm"
                                variant="ghost"
                                class="h-7 shrink-0 px-2 text-muted-foreground"
                                aria-label="Borrar ejercicio"
                                onclick={() => remove(exercise)}
                            >
                                ✕
                            </Button>
                        {/if}
                    </div>
                {:else}
                    {#if searchResults.sugerencias.length > 0}
                        <p class="px-2 pt-3 text-xs text-muted-foreground">
                            Sin resultados para “{search}”. Quizá buscabas:
                        </p>
                        {#each searchResults.sugerencias as exercise (exercise.id)}
                            <div class="flex items-center gap-3 py-2 pl-2 pr-1">
                                <button
                                    class="flex min-w-0 flex-1 items-center gap-3 text-left"
                                    onclick={() => (detailExerciseId = exercise.id)}
                                >
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium">{exercise.name}</span>
                                </button>
                            </div>
                        {/each}
                    {:else}
                        <p class="py-6 text-center text-sm text-muted-foreground">Sin resultados para “{search}”.</p>
                    {/if}
                {/each}
                {#if searchResults.total > searchResults.items.length}
                    <p class="py-3 text-center text-xs text-muted-foreground">
                        Mostrando {searchResults.items.length} de {searchResults.total}. Afina la búsqueda.
                    </p>
                {/if}
            </CardContent>
        </Card>
    {:else}
        <!-- Favoritos fijados arriba -->
        {#if favoritosItems.length > 0}
            <Card>
                <button
                    class="flex w-full items-center justify-between px-4 py-3 text-left"
                    onclick={() => toggleGroup('Favoritos')}
                    aria-expanded={expandedGroups.includes('Favoritos')}
                >
                    <span class="flex items-center gap-2 font-semibold">
                        <Heart class="size-4 fill-primary text-primary" />
                        Favoritos
                        <Badge variant="outline">{favoritosItems.length}</Badge>
                    </span>
                    <span class="text-muted-foreground">{expandedGroups.includes('Favoritos') ? '▲' : '▼'}</span>
                </button>
                {#if expandedGroups.includes('Favoritos')}
                    <div class="flex flex-col divide-y border-t">
                        {#each favoritosItems as exercise (exercise.id)}
                            <div class="flex items-center gap-3 py-2 pl-4 pr-2">
                                <button
                                    class="flex min-w-0 flex-1 items-center gap-3 text-left"
                                    onclick={() => (detailExerciseId = exercise.id)}
                                >
                                    <span class="min-w-0 flex-1 truncate text-sm">{exercise.name}</span>
                                </button>
                                <button
                                    class="shrink-0 p-1"
                                    aria-label="Quitar de favoritos"
                                    onclick={() => toggleFavorito(exercise.id)}
                                >
                                    <Heart class="size-4 fill-primary text-primary"></Heart>
                                </button>
                            </div>
                        {/each}
                    </div>
                {/if}
            </Card>
        {/if}

        {#each Object.entries(groups) as [group, items] (group)}
            <Card>
                <button
                    class="flex w-full items-center justify-between px-4 py-3 text-left"
                    onclick={() => toggleGroup(group)}
                    aria-expanded={expandedGroups.includes(group)}
                >
                    <span class="flex items-center gap-2 font-semibold">
                        {group}
                        <Badge variant="outline">{items.length}</Badge>
                    </span>
                    <span class="text-muted-foreground">{expandedGroups.includes(group) ? '▲' : '▼'}</span>
                </button>
                {#if expandedGroups.includes(group)}
                    <div class="flex flex-col divide-y border-t">
                        {#each items as exercise (exercise.id)}
                            <div class="flex items-center gap-3 py-2 pl-4 pr-2">
                                <button
                                    class="flex min-w-0 flex-1 items-center gap-3 text-left"
                                    onclick={() => (detailExerciseId = exercise.id)}
                                >
                                    {#if exercise.imageUrl}
                                        <img
                                            src={exercise.imageUrl}
                                            alt=""
                                            loading="lazy"
                                            class="size-9 shrink-0 rounded-md bg-muted object-contain"
                                        />
                                    {:else}
                                        <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-xs text-muted-foreground">
                                            {exercise.name.slice(0, 2)}
                                        </div>
                                    {/if}
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm">{exercise.name}</span>
                                        {#if exercise.equipment}
                                            <span class="block truncate text-xs text-muted-foreground">
                                                {exercise.equipment}
                                            </span>
                                        {/if}
                                    </span>
                                </button>
                                <button
                                    class="shrink-0 p-1"
                                    aria-label={favoritos.has(exercise.id) ? 'Quitar de favoritos' : 'Añadir a favoritos'}
                                    onclick={() => toggleFavorito(exercise.id)}
                                >
                                    <Heart
                                        class="size-4 {favoritos.has(exercise.id)
                                            ? 'fill-primary text-primary'
                                            : 'text-muted-foreground'}"
                                    />
                                </button>
                                {#if exercise.isCustom}
                                    <Badge variant="secondary" class="shrink-0 text-xs">tuyo</Badge>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        class="h-7 shrink-0 px-2 text-muted-foreground"
                                        aria-label="Borrar ejercicio"
                                        onclick={() => remove(exercise)}
                                    >
                                        ✕
                                    </Button>
                                {/if}
                            </div>
                        {/each}
                    </div>
                {/if}
            </Card>
        {/each}
    {/if}
</div>

<ExerciseDetailDialog bind:exerciseId={detailExerciseId} />

<Dialog bind:open={createOpen}>    <DialogContent>
        <div class="flex flex-col gap-1.5">
            <DialogTitle>Nuevo ejercicio</DialogTitle>
            <DialogDescription>Solo visible para ti.</DialogDescription>
        </div>
        <form class="flex flex-col gap-4" onsubmit={(event) => { event.preventDefault(); submit(); }}>
            <div class="grid gap-2">
                <Label for="exercise-name">Nombre</Label>
                <Input id="exercise-name" bind:value={name} placeholder="Ej. Press landmine" required maxlength={255} />
                <InputError message={page.props.errors.name as string | undefined} />
            </div>
            <div class="grid gap-2">
                <Label>Grupo muscular</Label>
                <Select type="single" bind:value={muscleGroup}>
                    <SelectTrigger class="w-full" aria-label="Grupo muscular">{muscleGroup}</SelectTrigger>
                    <SelectContent>
                        {#each MUSCLE_GROUPS as group (group)}
                            <SelectItem value={group}>{group}</SelectItem>
                        {/each}
                    </SelectContent>
                </Select>
            </div>
            <DialogFooter>
                <Button type="submit">Guardar</Button>
            </DialogFooter>
        </form>
    </DialogContent>
</Dialog>
