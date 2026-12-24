<script lang="ts">
    interface HeatmapDay {
        date: string;
        minutes: number;
    }

    let { days = [] }: { days?: HeatmapDay[] } = $props();

    const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    interface Celda {
        key: string;
        minutes: number;
        future: boolean;
    }

    // Grid de 53 semanas (columnas) × 7 días (filas, lunes primero),
    // alineado para que hoy quede en la última columna.
    const grid = $derived.by(() => {
        const minutosPorDia = new Map(days.map((d) => [d.date, d.minutes]));

        const hoy = new Date();
        hoy.setHours(12, 0, 0, 0);
        const aClave = (d: Date) =>
            `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

        const diaSemana = (hoy.getDay() + 6) % 7; // 0 = lunes
        const inicio = new Date(hoy);
        inicio.setDate(inicio.getDate() - diaSemana - 52 * 7);

        const columnas: Celda[][] = [];
        for (let semana = 0; semana < 53; semana++) {
            const col: Celda[] = [];
            for (let dia = 0; dia < 7; dia++) {
                const fecha = new Date(inicio);
                fecha.setDate(inicio.getDate() + semana * 7 + dia);
                const key = aClave(fecha);
                col.push({ key, minutes: minutosPorDia.get(key) ?? 0, future: fecha.getTime() > hoy.getTime() });
            }
            columnas.push(col);
        }
        return columnas;
    });

    // Etiqueta de mes cuando cambia respecto a la columna anterior
    const etiquetasMes = $derived.by(() => {
        const etiquetas: { col: number; label: string }[] = [];
        let ultimo = -1;
        grid.forEach((col, semana) => {
            const mes = Number(col[0]!.key.slice(5, 7)) - 1;
            if (mes !== ultimo) {
                etiquetas.push({ col: semana, label: MESES[mes]! });
                ultimo = mes;
            }
        });
        return etiquetas;
    });

    const totalMinutos = $derived(days.reduce((acc, d) => acc + d.minutes, 0));

    function nivel(minutos: number): number {
        if (minutos <= 0) return 0;
        if (minutos <= 30) return 1;
        if (minutos <= 60) return 2;
        if (minutos <= 90) return 3;
        return 4;
    }

    function fondo(lvl: number): string {
        return lvl === 0 ? 'var(--muted)' : `color-mix(in oklch, var(--primary) ${lvl * 25}%, var(--muted))`;
    }

    function tooltip(celda: Celda): string {
        const [y, m, d] = celda.key.split('-');
        const fecha = `${d} ${MESES[Number(m) - 1]} ${y}`;
        return celda.minutes > 0 ? `${fecha} · ${celda.minutes} min` : `${fecha} · sin entrenamiento`;
    }
</script>

<div class="flex flex-col gap-2">
    <div class="flex items-baseline justify-between">
        <p class="text-xs text-muted-foreground">Últimos 12 meses · minutos por día</p>
        <p class="text-xs tabular-nums text-muted-foreground">
            {Math.round(totalMinutos / 60).toLocaleString('es')} h en total
        </p>
    </div>

    <div
        class="grid gap-x-[2px] text-[8px] leading-none text-muted-foreground"
        style="grid-template-columns: repeat(53, minmax(0, 1fr));"
    >
        {#each etiquetasMes as etiqueta (etiqueta.col)}
            <span style="grid-column: {etiqueta.col + 1} / span 4;">{etiqueta.label}</span>
        {/each}
    </div>

    <div
        class="grid gap-x-[2px] gap-y-[2px]"
        style="grid-template-columns: repeat(53, minmax(0, 1fr)); grid-template-rows: repeat(7, auto); grid-auto-flow: column;"
    >
        {#each grid as columna}
            {#each columna as celda (celda.key)}
                <div
                    class="aspect-square rounded-[2px]"
                    style="background: {celda.future ? 'transparent' : fondo(nivel(celda.minutes))}"
                    title={tooltip(celda)}
                ></div>
            {/each}
        {/each}
    </div>

    <div class="flex items-center justify-end gap-1 text-[10px] text-muted-foreground">
        <span>Menos</span>
        {#each [0, 1, 2, 3, 4] as lvl (lvl)}
            <span class="size-2.5 rounded-[2px]" style="background: {fondo(lvl)}"></span>
        {/each}
        <span>Más</span>
    </div>
</div>
