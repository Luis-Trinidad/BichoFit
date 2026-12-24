<script lang="ts">
    import { onMount } from 'svelte';
    import type { BodyView } from '@/lib/bodyPaths';
    import { REGION_LABELS } from '@/lib/muscleMap';

    export interface BalanceRegion {
        region: string;
        score: number;
        level: number;
    }

    let {
        balance = [],
        compact = false,
        onRegionClick,
        selected = null,
        plain = false,
    }: {
        /** Sin conteo de series en el tooltip (cuando el nivel no viene de series hechas). */
        plain?: boolean;
        /** Región resaltada (p. ej. el filtro activo). */
        selected?: string | null;
        balance?: BalanceRegion[];
        /** Compacto: figuras más bajas y sin lista de zonas (para usarlo como filtro). */
        compact?: boolean;
        /** Si se pasa, al tocar una región se filtra por ella. */
        onRegionClick?: (region: string) => void;
    } = $props();

    const porRegion = $derived(new Map(balance.map((b) => [b.region, b])));

    function nivel(region: string): number {
        return porRegion.get(region)?.level ?? 0;
    }

    function fondo(region: string): string {
        if (region === selected) return 'var(--primary)';
        const lvl = nivel(region);
        return lvl === 0 ? 'color-mix(in oklch, var(--foreground) 24%, var(--muted))' : `color-mix(in oklch, var(--primary) ${40 + lvl * 15}%, var(--muted))`;
    }

    function tooltip(region: string): string {
        const label = REGION_LABELS[region] ?? region;
        if (plain) return label;
        const score = porRegion.get(region)?.score ?? 0;
        return score > 0 ? `${label} · ${Math.round(score)} series` : `${label} · sin series`;
    }

    const top = $derived(
        [...balance]
            .filter((b) => b.score > 0)
            .sort((a, b) => b.score - a.score)
            .slice(0, 6),
    );

    const clicable = $derived(onRegionClick !== undefined);

    // La geometría pesa ~45 KB y solo algunas pantallas la muestran: se carga
    // al montar.
    let paths = $state<{ front: BodyView; back: BodyView } | null>(null);

    onMount(async () => {
        paths = (await import('@/lib/bodyPaths')).default;
    });

    // Parte del dibujo → región del balance. Lo que no aparece aquí
    // (cabeza, manos, rodillas, pies) es silueta y nunca se colorea.
    const PARTE_A_REGION: Record<string, string> = {
        neck: 'cuello',
        trapezius: 'trapecios',
        deltoids: 'hombros',
        chest: 'pecho',
        serratus: 'pecho',
        biceps: 'biceps',
        triceps: 'triceps',
        forearm: 'antebrazos',
        abs: 'core',
        obliques: 'core',
        'hip-flexors': 'core',
        'upper-back': 'espalda_alta',
        lats: 'dorsales',
        'lower-back': 'lumbar',
        gluteal: 'gluteos',
        quadriceps: 'cuadriceps',
        hamstring: 'isquios',
        adductors: 'aductores',
        calves: 'pantorrillas',
        tibialis: 'pantorrillas',
        ankles: 'tobillos',
    };

    const VISTAS = [
        { clave: 'front', etiqueta: 'Frente' },
        { clave: 'back', etiqueta: 'Espalda' },
    ] as const;
</script>

{#snippet region(trazo: string, region: string)}
    <path
        d={trazo}
        class="region"
        class:clicable
        style:fill={fondo(region)}
        role="button"
        tabindex={clicable ? 0 : -1}
        aria-label={tooltip(region)}
        onclick={clicable ? () => onRegionClick?.(region) : undefined}
        onkeydown={(event) => {
            if (!clicable) return;
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                onRegionClick?.(region);
            }
        }}
    >
        <title>{tooltip(region)}</title>
    </path>
{/snippet}

<div class="flex flex-col gap-3">
    <div
        class="flex justify-center gap-4"
        role="group"
        aria-label="Mapa corporal de series por región muscular"
    >
        {#if paths}
            {#each VISTAS as vista (vista.clave)}
                <figure class={['flex min-w-0 flex-1 flex-col items-center gap-1', compact ? 'max-w-32' : 'max-w-48']}>
                    <svg viewBox={paths[vista.clave].vb} class="aspect-[727/1280] w-full">
                        {#each Object.entries(paths[vista.clave].p) as [parte, trazos] (parte)}
                            {#each trazos as trazo (trazo)}
                                {#if PARTE_A_REGION[parte]}
                                    {@render region(trazo, PARTE_A_REGION[parte])}
                                {:else}
                                    <path d={trazo} class="silueta"></path>
                                {/if}
                            {/each}
                        {/each}
                    </svg>
                    <figcaption class="text-xs text-muted-foreground">{vista.etiqueta}</figcaption>
                </figure>
            {/each}
        {/if}
    </div>

    {#if !compact && top.length > 0}
        <div class="flex flex-wrap gap-1.5">
            {#each top as zona (zona.region)}
                <span
                    class="rounded-full border px-2.5 py-1 text-xs tabular-nums"
                    style="border-color: {fondo(zona.region)}; background: color-mix(in oklch, {fondo(zona.region)} 30%, transparent);"
                >
                    {REGION_LABELS[zona.region] ?? zona.region} · {Math.round(zona.score)}
                </span>
            {/each}
        </div>
    {/if}
</div>

<style>
    .silueta {
        fill: color-mix(in oklch, var(--foreground) 12%, var(--muted));
    }
    .region {
        stroke: transparent;
        stroke-width: 3;
        transition:
            fill 0.2s ease,
            stroke 0.2s ease;
    }
    .region:hover {
        stroke: var(--ring);
    }
    .clicable {
        cursor: pointer;
    }
</style>
