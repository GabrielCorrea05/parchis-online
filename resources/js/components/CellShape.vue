<script setup lang="ts">
import { computed } from 'vue';
import { boardPlayerColor } from '@/lib/playerStyle';
import type { SpecialTileType } from '@/types';

const props = withDefaults(
    defineProps<{
        x: number;
        y: number;
        size: number;
        kind?: string;
        color?: string;
        safe?: boolean;
        patternId?: string;
        label?: number | string;
        special?: SpecialTileType | null;
    }>(),
    {
        kind: 'normal',
        color: '',
        safe: false,
        patternId: 'hatch-safe',
        label: undefined,
        special: null,
    },
);

const fill = computed(() => {
    if (props.kind === 'salida' && props.color) {
        return boardPlayerColor(props.color);
    }

    return 'var(--board-cell)';
});

const stroke = computed(() => {
    if (props.color) {
        // La salida y el resto de casillas del brazo llevan el color del
        // dueño: así se distingue de un vistazo la base y el recorrido de
        // cada jugador, incluso en los brazos ocupados por fichas de otros.
        return boardPlayerColor(props.color);
    }
    if (props.kind === 'meta' || props.kind === 'goal') {
        return 'var(--board-center)';
    }

    return 'var(--board-line)';
});

const borderWidth = computed(() => {
    if (props.color) {
        return props.kind === 'salida' ? 2.5 : 1.8;
    }

    return 1.1;
});

const pattern = computed(() =>
    props.safe ? `url(#${props.patternId})` : undefined,
);

// Las seguras llevan una estrella, no solo un color o una trama.
const starPoints = computed(() => {
    const radius = props.size * 0.17;
    const inner = radius * 0.45;
    const points: string[] = [];

    for (let i = 0; i < 10; i++) {
        const r = i % 2 === 0 ? radius : inner;
        const angle = -Math.PI / 2 + (i * Math.PI) / 5;
        points.push(
            `${(props.x + r * Math.cos(angle)).toFixed(2)},${(props.y + r * Math.sin(angle)).toFixed(2)}`,
        );
    }

    return points.join(' ');
});

const symbolFill = computed(() =>
    props.kind === 'salida' && props.color
        ? 'var(--board-on-player)'
        : 'var(--board-on-cell)',
);
// Número en la franja inferior: así convive con la estrella de las seguras
// y nunca sale girado, incluso en los brazos laterales.
const labelSize = computed(() => Math.max(9, Math.round(props.size * 0.3)));
const labelY = computed(() => props.y + props.size * 0.33);

/* -------------------------------------------------------------------------
 * Casillas especiales: cada tipo tiene color, insignia e icono propios para
 * reconocerse de un vistazo sin romper la paleta del tablero clásico.
 * ---------------------------------------------------------------------- */

const specialStyles: Record<SpecialTileType, { color: string; soft: string }> =
    {
        star: { color: '#d99400', soft: 'rgba(217, 148, 0, 0.18)' },
        surprise: { color: '#7c4dff', soft: 'rgba(124, 77, 255, 0.16)' },
        turbo: { color: '#0284c7', soft: 'rgba(2, 132, 199, 0.16)' },
        trap: { color: '#c2262b', soft: 'rgba(194, 38, 43, 0.16)' },
        shield: { color: '#1d4ed8', soft: 'rgba(29, 78, 216, 0.16)' },
        attack: { color: '#c2410c', soft: 'rgba(194, 65, 12, 0.16)' },
    };

const specialStyle = computed(() =>
    props.special ? specialStyles[props.special] : null,
);

const badge = computed(() => ({
    cx: props.x,
    cy: props.y - props.size * 0.15,
    r: props.size * 0.19,
}));

const badgeStar = computed(() => {
    const { cx, cy, r } = badge.value;
    const radius = r * 0.72;
    const inner = radius * 0.44;
    const points: string[] = [];

    for (let i = 0; i < 10; i++) {
        const rr = i % 2 === 0 ? radius : inner;
        const angle = -Math.PI / 2 + (i * Math.PI) / 5;
        points.push(
            `${(cx + rr * Math.cos(angle)).toFixed(2)},${(cy + rr * Math.sin(angle)).toFixed(2)}`,
        );
    }

    return points.join(' ');
});

const boltPoints = computed(() => {
    const { cx, cy, r } = badge.value;
    const p = (dx: number, dy: number) =>
        `${(cx + dx * r).toFixed(2)},${(cy + dy * r).toFixed(2)}`;

    return [
        p(0.18, -0.82),
        p(-0.58, 0.12),
        p(-0.06, 0.12),
        p(-0.16, 0.84),
        p(0.6, -0.08),
        p(0.08, -0.08),
    ].join(' ');
});

const shieldPath = computed(() => {
    const { cx, cy, r } = badge.value;
    const p = (dx: number, dy: number) =>
        `${(cx + dx * r).toFixed(2)} ${(cy + dy * r).toFixed(2)}`;

    return [
        `M${p(0, -0.82)}`,
        `L${p(0.66, -0.46)}`,
        `L${p(0.52, 0.3)}`,
        `Q${p(0, 0.86)} ${p(-0.52, 0.3)}`,
        `L${p(-0.66, -0.46)}`,
        'Z',
    ].join(' ');
});

const attackLines = computed(() => {
    const { cx, cy, r } = badge.value;
    const p = (dx: number, dy: number) =>
        `${(cx + dx * r).toFixed(2)} ${(cy + dy * r).toFixed(2)}`;

    return {
        main: `M${p(-0.58, -0.58)} L${p(0.58, 0.58)} M${p(0.58, -0.58)} L${p(-0.58, 0.58)}`,
        guards: `M${p(-0.62, 0.2)} L${p(-0.2, 0.62)} M${p(0.62, 0.2)} L${p(0.2, 0.62)}`,
    };
});

const glyph = computed(() => {
    if (props.special === 'surprise') {
        return '?';
    }
    if (props.special === 'trap') {
        return '!';
    }

    return '';
});

const glyphSize = computed(() => Math.round(props.size * 0.32));
</script>

<template>
    <g>
        <rect
            :x="x - size / 2"
            :y="y - size / 2"
            :width="size"
            :height="size"
            rx="3"
            :fill="fill"
            :stroke="stroke"
            :stroke-width="borderWidth"
        />
        <rect
            :x="x - size / 2 + 2"
            :y="y - size / 2 + 2"
            :width="size - 4"
            :height="size - 4"
            rx="2"
            fill="none"
            stroke="var(--board-cell-edge)"
            stroke-width="0.8"
            pointer-events="none"
        />
        <rect
            v-if="safe"
            :x="x - size / 2 + 1"
            :y="y - size / 2 + 1"
            :width="size - 2"
            :height="size - 2"
            rx="2"
            :fill="pattern"
            pointer-events="none"
        />

        <!-- Capa especial: tinte suave + insignia central con icono propio. -->
        <g v-if="specialStyle && special" pointer-events="none">
            <rect
                :x="x - size / 2 + 1"
                :y="y - size / 2 + 1"
                :width="size - 2"
                :height="size - 2"
                rx="2"
                :fill="specialStyle.soft"
                :stroke="specialStyle.color"
                stroke-width="1.6"
                stroke-dasharray="3 2"
            />
            <circle
                :cx="badge.cx"
                :cy="badge.cy"
                :r="badge.r"
                :fill="specialStyle.color"
            />
            <polygon
                v-if="special === 'star'"
                :points="badgeStar"
                fill="#ffffff"
            />
            <text
                v-else-if="glyph"
                :x="badge.cx"
                :y="badge.cy"
                text-anchor="middle"
                dominant-baseline="central"
                :font-size="glyphSize"
                font-weight="800"
                fill="#ffffff"
            >
                {{ glyph }}
            </text>
            <polygon
                v-else-if="special === 'turbo'"
                :points="boltPoints"
                fill="#ffffff"
            />
            <path
                v-else-if="special === 'shield'"
                :d="shieldPath"
                fill="#ffffff"
            />
            <g
                v-else-if="special === 'attack'"
                stroke="#ffffff"
                stroke-linecap="round"
                fill="none"
            >
                <path :d="attackLines.main" :stroke-width="size * 0.075" />
                <path :d="attackLines.guards" :stroke-width="size * 0.05" />
            </g>
        </g>

        <polygon
            v-if="safe"
            :points="starPoints"
            :fill="symbolFill"
            pointer-events="none"
        />
        <text
            v-if="label !== undefined"
            :x="x"
            :y="labelY"
            text-anchor="middle"
            :font-size="labelSize"
            font-weight="700"
            :fill="symbolFill"
            pointer-events="none"
        >
            {{ label }}
        </text>
        <path
            v-if="kind === 'meta' || kind === 'goal'"
            :d="`M${x - size * 0.2} ${y + size * 0.2} L${x} ${y - size * 0.2} L${x + size * 0.2} ${y + size * 0.2}`"
            fill="none"
            stroke="var(--board-center)"
            stroke-width="1.6"
            stroke-linecap="round"
            pointer-events="none"
        />
    </g>
</template>
