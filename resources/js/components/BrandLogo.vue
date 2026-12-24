<script setup>
defineProps({
    compact: { type: Boolean, default: false },
});
</script>

<template>
    <div class="inline-flex items-center gap-2.5 select-none">
        <div class="w-8 h-8 rounded-[9px] bg-accent text-accent-fg flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3L5.5 9.5l3.2.8L12 7l3.3 3.3 3.2-.8L12 3z" />
                <path d="M8.5 14.2L12 11l3.5 3.2" />
                <path d="M12 11v10" />
            </svg>
        </div>
        <span v-if="!compact" class="font-display font-bold text-[17px] tracking-tight text-fg">
            StudyPilot
        </span>
    </div>
</template>
