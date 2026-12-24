<script setup>
import { computed } from 'vue';
import { FolderTree, Check } from 'lucide-vue-next';

const props = defineProps({
    topics: { type: Array, default: () => [] },
    modelValue: { type: Array, default: () => [] },
    label: { type: String, default: 'Linked topics (optional)' },
    emptyText: { type: String, default: 'No topics created for this subject yet.' },
});

const emit = defineEmits(['update:modelValue']);

const activeTopics = computed(() => props.topics.filter((t) => !t.is_archived));

function toggle(id) {
    const current = props.modelValue.map(Number);
    if (current.includes(id)) {
        emit('update:modelValue', current.filter((x) => x !== id));
    } else {
        emit('update:modelValue', [...current, id]);
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between gap-2 mb-1.5">
            <span class="text-xs font-medium text-fg-secondary inline-flex items-center gap-1.5">
                <FolderTree class="w-3.5 h-3.5 text-fg-muted" aria-hidden="true" />
                {{ label }}
            </span>
            <span v-if="modelValue.length" class="text-[11px] font-mono text-accent">
                {{ modelValue.length }} selected
            </span>
        </div>

        <p v-if="activeTopics.length === 0" class="text-[11px] text-fg-muted">
            {{ emptyText }}
        </p>

        <div v-else class="flex flex-wrap gap-1.5 max-h-28 overflow-y-auto p-2 rounded-xl border border-line bg-canvas/35">
            <button
                v-for="t in activeTopics"
                :key="t.id"
                type="button"
                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs border transition"
                :class="modelValue.map(Number).includes(t.id)
                    ? 'bg-accent-soft border-accent-border text-accent font-medium'
                    : 'bg-surface border-line text-fg-secondary hover:bg-subtle'"
                :aria-pressed="modelValue.map(Number).includes(t.id)"
                @click="toggle(t.id)"
            >
                <Check v-if="modelValue.map(Number).includes(t.id)" class="w-3 h-3" aria-hidden="true" />
                {{ t.name }}
            </button>
        </div>
    </div>
</template>
