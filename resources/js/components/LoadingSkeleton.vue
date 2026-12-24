<script setup>
defineProps({
    rows: { type: Number, default: 3 },
});
</script>

<template>
    <div class="animate-pulse space-y-4" aria-label="Loading content" role="status">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div v-for="i in 4" :key="i" class="h-24 rounded-[12px] bg-muted/70" />
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 h-60 rounded-[12px] bg-muted/70" />
            <div class="h-60 rounded-[12px] bg-muted/70" />
        </div>
        <div v-if="rows > 2" class="h-40 rounded-[12px] bg-muted/70" />
    </div>
</template>
