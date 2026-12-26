<script setup>
import { computed } from 'vue';

const props = defineProps({
    percent: { type: Number, default: null },
    measuredCount: { type: Number, default: 0 },
    proficientCount: { type: Number, default: 0 },
    totalTopics: { type: Number, default: 0 },
    subtitle: { type: String, default: 'Proficient or strong retention' },
});

// Semi-circular arc (radius 76, center 96,92 -> arc length = pi * 76 ≈ 238.76)
const radius = 76;
const arcLength = Math.PI * radius;

const clampedPercent = computed(() => {
    if (props.percent === null || props.percent === undefined) return 0;
    return Math.max(0, Math.min(100, props.percent));
});

const dashOffset = computed(() => arcLength * (1 - clampedPercent.value / 100));

const strokeColor = computed(() => {
    if (props.percent === null || props.measuredCount === 0) return 'var(--border-line-strong)';
    if (props.percent >= 70) return 'var(--brand-accent)';
    if (props.percent >= 45) return 'var(--accent-gold)';
    return 'var(--accent-coral)';
});
</script>

<template>
    <div class="flex flex-col items-center justify-center">
        <div class="relative w-full max-w-[14.375rem]">
            <svg
                viewBox="0 0 192 112"
                class="w-full h-auto aspect-[12/7] overflow-visible"
                role="img"
                :aria-label="percent === null ? 'Not enough practice yet to calculate topic coverage' : `${percent}% of measured topics are proficient or strong retention (${proficientCount} of ${measuredCount})`"
            >
                <defs>
                    <pattern id="sp-arc-hatch" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(35)">
                        <line x1="0" y1="0" x2="0" y2="6" stroke="var(--border-line-strong)" stroke-width="2" stroke-opacity="0.45" />
                    </pattern>
                </defs>

                <!-- Background hatched track -->
                <path
                    d="M 20 92 A 76 76 0 0 1 172 92"
                    fill="none"
                    stroke="var(--bg-muted)"
                    stroke-width="18"
                    stroke-linecap="round"
                />
                <path
                    d="M 20 92 A 76 76 0 0 1 172 92"
                    fill="none"
                    stroke="url(#sp-arc-hatch)"
                    stroke-width="18"
                    stroke-linecap="round"
                />

                <!-- Active value arc -->
                <path
                    v-if="percent !== null && measuredCount > 0"
                    d="M 20 92 A 76 76 0 0 1 172 92"
                    fill="none"
                    :stroke="strokeColor"
                    stroke-width="18"
                    stroke-linecap="round"
                    :stroke-dasharray="arcLength"
                    :stroke-dashoffset="dashOffset"
                    class="transition-[stroke-dashoffset] duration-500 ease-out"
                />
            </svg>

            <div class="absolute inset-x-0 bottom-1.5 text-center">
                <div class="font-display text-3xl font-bold text-fg leading-none">
                    {{ percent === null ? '—' : `${percent}%` }}
                </div>
                <div class="text-[11px] text-fg-muted mt-1">
                    {{ measuredCount > 0 ? `${proficientCount} of ${measuredCount} measured` : 'Not enough practice yet' }}
                </div>
            </div>
        </div>

        <p class="text-[11px] text-fg-secondary text-center mt-2">
            {{ subtitle }}
        </p>
    </div>
</template>
