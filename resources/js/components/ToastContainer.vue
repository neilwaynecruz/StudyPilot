<script setup>
import { CheckCircle2, AlertCircle, X } from 'lucide-vue-next';
import { useAppStore } from '@/stores/app';

const app = useAppStore();
</script>

<template>
    <div
        class="fixed bottom-4 inset-x-3 sm:inset-x-auto sm:bottom-5 sm:right-5 z-100 flex flex-col gap-2 sm:max-w-sm sm:w-full pointer-events-none"
        role="region"
        aria-label="Notifications"
        aria-live="polite"
    >
        <TransitionGroup
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-120 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-for="toast in app.toasts"
                :key="toast.id"
                class="pointer-events-auto flex items-start gap-2.5 rounded-[10px] border px-3.5 py-2.5 text-sm shadow-lg"
                :class="toast.type === 'error'
                    ? 'tone-danger'
                    : 'bg-fg text-canvas border-fg'"
            >
                <AlertCircle v-if="toast.type === 'error'" class="w-4 h-4 mt-0.5 shrink-0" aria-hidden="true" />
                <CheckCircle2 v-else class="w-4 h-4 mt-0.5 shrink-0 text-accent" aria-hidden="true" />
                <span class="flex-1 leading-snug">{{ toast.message }}</span>
                <button
                    type="button"
                    class="opacity-70 hover:opacity-100 transition p-0.5 rounded"
                    @click="app.dismissToast(toast.id)"
                    aria-label="Dismiss message"
                >
                    <X class="w-3.5 h-3.5" aria-hidden="true" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
