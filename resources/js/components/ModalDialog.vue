<script setup>
import { onMounted, onBeforeUnmount } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    maxWidth: { type: String, default: 'max-w-lg' },
});

const emit = defineEmits(['close']);

function onKeydown(e) {
    if (props.open && e.key === 'Escape') {
        emit('close');
    }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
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
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-overlay backdrop-blur-[2px]"
                @click.self="emit('close')"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    class="w-full rounded-[14px] bg-surface border border-line overflow-hidden flex flex-col max-h-[90vh]"
                    :class="maxWidth"
                    style="box-shadow: var(--shadow-dialog)"
                >
                    <div class="flex items-start justify-between gap-4 px-5 py-4 border-b border-line">
                        <div>
                            <h3 class="font-display text-base font-semibold text-fg">{{ title }}</h3>
                            <p v-if="subtitle" class="text-xs text-fg-muted mt-0.5">{{ subtitle }}</p>
                        </div>
                        <button
                            type="button"
                            class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition"
                            @click="emit('close')"
                            aria-label="Close dialog"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="p-5 overflow-y-auto">
                        <slot />
                    </div>
                    <div v-if="$slots.footer" class="px-5 py-3 bg-canvas/60 border-t border-line flex items-center justify-end gap-2">
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
