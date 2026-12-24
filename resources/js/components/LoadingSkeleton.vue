<script setup>
defineProps({
    rows: { type: Number, default: 3 },
    layout: { type: String, default: 'summary' },
    label: { type: String, default: 'Getting this page ready…' },
});
</script>

<template>
    <div class="space-y-4" role="status">
        <span class="sr-only">{{ label }}</span>
        <div aria-hidden="true" class="motion-safe:animate-pulse space-y-4">
            <template v-if="layout === 'list'">
                <div class="h-10 max-w-md rounded-lg bg-muted/70" />
                <div class="panel divide-y divide-line">
                    <div v-for="row in rows + 2" :key="row" class="h-14 flex items-center gap-3 px-4">
                        <div class="size-6 rounded-md bg-muted/70" />
                        <div class="w-1/2 max-w-sm h-3 rounded bg-muted/70" />
                    </div>
                </div>
            </template>
            <div v-else-if="layout === 'calendar'" class="grid grid-cols-7 gap-px rounded-lg overflow-hidden border border-line bg-line">
                <div v-for="cell in 35" :key="cell" class="h-12 sm:h-20 bg-subtle" />
            </div>
            <template v-else>
                <div v-if="layout === 'dashboard'" class="h-16 max-w-lg rounded-lg bg-muted/70" />
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                    <div v-for="cell in 3" :key="cell" class="h-24 rounded-lg bg-muted/70" />
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <div class="lg:col-span-2 h-52 rounded-lg bg-muted/70" />
                    <div class="h-52 rounded-lg bg-muted/70" />
                </div>
            </template>
        </div>
    </div>
</template>
