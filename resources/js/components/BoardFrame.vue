<script setup lang="ts">
import { computed } from 'vue';
import { boardFrame } from '@/lib/boardGeometry';

const props = defineProps<{
    viewBox: string | null | undefined;
    cellSize: number;
}>();

const frame = computed(() => boardFrame(props.viewBox, props.cellSize));
</script>

<template>
    <g aria-hidden="true" pointer-events="none">
        <rect
            v-for="layer in frame.layers"
            :key="layer.key"
            :x="layer.x"
            :y="layer.y"
            :width="layer.width"
            :height="layer.height"
            :rx="layer.rx"
            :fill="layer.fill"
            :stroke="layer.stroke"
            :stroke-width="layer.strokeWidth"
        />
        <rect
            :x="frame.accent.x"
            :y="frame.accent.y"
            :width="frame.accent.width"
            :height="frame.accent.height"
            :rx="frame.accent.rx"
            fill="none"
            stroke="var(--board-center)"
            stroke-width="1.5"
            opacity="0.7"
        />
        <circle
            v-for="(corner, index) in frame.corners"
            :key="`corner-${index}`"
            :cx="corner.x"
            :cy="corner.y"
            :r="frame.cornerRadius"
            fill="var(--board-center)"
            opacity="0.8"
        />
    </g>
</template>
