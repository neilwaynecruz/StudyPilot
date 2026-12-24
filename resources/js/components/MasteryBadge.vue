<script setup>
import { computed } from 'vue';
import { CircleDashed, AlertCircle, Sprout, CheckCircle2, Award } from 'lucide-vue-next';

const props = defineProps({
    mastery: { type: Object, default: null },
    status: { type: String, default: '' },
    score: { type: Number, default: null },
    showScore: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
});

const resolvedStatus = computed(() => props.mastery?.status || props.status || 'insufficient_data');
const resolvedScore = computed(() => (props.mastery ? props.mastery.score : props.score));

const config = computed(() => {
    switch (resolvedStatus.value) {
        case 'strong_retention':
            return { icon: Award, tone: 'tone-safe', label: 'Strong Retention', short: 'Strong' };
        case 'proficient':
            return { icon: CheckCircle2, tone: 'tone-info', label: 'Proficient', short: 'Proficient' };
        case 'developing':
            return { icon: Sprout, tone: 'tone-warn', label: 'Developing', short: 'Developing' };
        case 'needs_attention':
            return { icon: AlertCircle, tone: 'tone-danger', label: 'Needs Attention', short: 'Needs practice' };
        default:
            return { icon: CircleDashed, tone: 'tone-neutral', label: 'Not enough practice yet', short: 'Not enough data' };
    }
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-md font-medium whitespace-nowrap leading-tight"
        :class="[config.tone, compact ? 'px-1.5 py-0.5 text-[10.5px]' : 'px-2 py-0.5 text-[11px]']"
        :title="mastery?.explanation || config.label"
    >
        <component :is="config.icon" class="w-3 h-3 shrink-0" aria-hidden="true" />
        <span>{{ compact ? config.short : config.label }}</span>
        <span
            v-if="showScore && resolvedScore !== null && resolvedScore !== undefined"
            class="font-mono font-semibold opacity-90"
        >
            {{ resolvedScore }}%
        </span>
    </span>
</template>
