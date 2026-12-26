<script setup>
import { useTemplateRef, watch } from 'vue';
import { X } from 'lucide-vue-next';

defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    maxWidth: { type: String, default: 'max-w-lg' },
});

const emit = defineEmits(['close']);
const dialog = useTemplateRef('dialog');

watch(dialog, (element) => {
    if (element && !element.open) element.showModal();
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <dialog
                v-if="open"
                ref="dialog"
                class="dialog-viewport"
                :aria-label="title"
                @cancel.prevent="emit('close')"
                @click.self="emit('close')"
            >
                <div
                    class="dialog-panel w-full min-w-0 rounded-[14px] bg-surface border border-line overflow-hidden flex flex-col"
                    :class="maxWidth"
                    style="box-shadow: var(--shadow-dialog)"
                >
                    <div class="dialog-heading flex items-start justify-between gap-2 border-b border-line">
                        <div class="min-w-0">
                            <h3 class="font-display text-base font-semibold text-fg">{{ title }}</h3>
                            <p v-if="subtitle" class="text-xs text-fg-muted mt-0.5">{{ subtitle }}</p>
                        </div>
                        <button
                            type="button"
                            class="size-11 shrink-0 grid place-items-center rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition"
                            @click="emit('close')"
                            aria-label="Close dialog"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="dialog-body min-h-0 overflow-y-auto overscroll-contain">
                        <slot />
                    </div>
                    <div v-if="$slots.footer" class="dialog-actions bg-canvas/60 border-t border-line flex flex-wrap items-center justify-end gap-2">
                        <slot name="footer" />
                    </div>
                </div>
            </dialog>
        </Transition>
    </Teleport>
</template>

<style scoped>
.dialog-viewport {
    position: fixed;
    inset: 0;
    inline-size: 100%;
    block-size: 100dvh;
    max-inline-size: none;
    max-block-size: none;
    margin: 0;
    padding: var(--page-gutter);
    background: transparent;
    color: var(--text-primary);
}

.dialog-viewport[open] {
    display: grid;
    grid-template: minmax(0, 1fr) / minmax(0, 1fr);
    place-items: center;
}

.dialog-viewport::backdrop {
    background: var(--bg-overlay);
    backdrop-filter: blur(2px);
}

.dialog-panel {
    container: form-dialog / inline-size;
    max-block-size: 100%;
    overflow-wrap: anywhere;
}

.dialog-heading, .dialog-body, .dialog-actions {
    padding-inline: clamp(0.75rem, 4cqi, 1.25rem);
}

.dialog-heading, .dialog-actions {
    padding-block: 0.75rem;
    flex-shrink: 0;
}

.dialog-body {
    padding-block: clamp(0.75rem, 4cqi, 1.25rem);
}

/* Wrap long form actions inside the dialog instead of widening the page. */
@container form-dialog (max-width: 23rem) {
    .dialog-actions > :deep(*) {
        flex: 1 1 auto;
        max-inline-size: 100%;
    }
}
</style>
