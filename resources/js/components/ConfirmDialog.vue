<script setup>
import { AlertTriangle } from 'lucide-vue-next';
import ModalDialog from './ModalDialog.vue';

defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: 'Confirm deletion' },
    message: { type: String, required: true },
    confirmLabel: { type: String, default: 'Delete' },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm', 'cancel']);
</script>

<template>
    <ModalDialog :open="open" :title="title" max-width="max-w-md" @close="emit('cancel')">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-lg tone-danger flex items-center justify-center shrink-0">
                <AlertTriangle class="w-4 h-4" aria-hidden="true" />
            </div>
            <p class="text-sm text-fg-secondary leading-relaxed pt-0.5">{{ message }}</p>
        </div>
        <template #footer>
            <button type="button" class="btn-secondary" @click="emit('cancel')" :disabled="loading">Cancel</button>
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-[9px] bg-red-600 hover:bg-red-700 text-white text-sm font-semibold px-4 py-2 min-h-11 sm:min-h-0 transition disabled:opacity-55"
                :disabled="loading"
                @click="emit('confirm')"
            >
                {{ loading ? 'Deleting...' : confirmLabel }}
            </button>
        </template>
    </ModalDialog>
</template>
