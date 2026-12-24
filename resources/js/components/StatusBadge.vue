<script setup>
import { computed } from 'vue';
import { riskBadgeClass, priorityBadgeClass, confidenceBadgeClass } from '@/lib/format';

const props = defineProps({
    kind: { type: String, default: 'risk' }, // risk | priority | confidence | neutral
    label: { type: String, required: true },
    value: { type: String, default: '' },
});

const classes = computed(() => {
    if (props.kind === 'priority') return priorityBadgeClass(props.label);
    if (props.kind === 'confidence') return confidenceBadgeClass(props.value || props.label);
    if (props.kind === 'neutral') return 'tone-neutral';
    return riskBadgeClass(props.label);
});
</script>

<template>
    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-medium whitespace-nowrap leading-tight" :class="classes">
        {{ label === 'Insufficient Data' ? 'Not enough activity yet' : label }}
    </span>
</template>
