<script setup>
defineProps({
    icon: { type: [Object, Function], required: true },
    title: { type: String, required: true },
    description: { type: String, default: '' },
});
</script>

<template>
    <div class="panel px-6 py-12 text-center flex flex-col items-center justify-center">
        <div class="w-11 h-11 rounded-[10px] bg-subtle text-fg-secondary flex items-center justify-center mb-3">
            <component :is="icon" class="w-5 h-5" aria-hidden="true" />
        </div>
        <h3 class="font-display text-base font-semibold text-fg">{{ title }}</h3>
        <p v-if="description" class="text-sm text-fg-muted max-w-sm mt-1 leading-relaxed">{{ description }}</p>
        <div v-if="$slots.action" class="mt-5">
            <slot name="action" />
        </div>
    </div>
</template>
