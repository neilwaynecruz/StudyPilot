<script setup>
import { ref } from 'vue';
import {
    ChevronRight,
    ChevronDown,
    Plus,
    Pencil,
    Archive,
    RotateCcw,
    Trash2,
    Link2,
    Layers,
    FileText,
    BookOpen,
    FolderTree,
} from 'lucide-vue-next';

const props = defineProps({
    nodes: { type: Array, default: () => [] },
    depth: { type: Number, default: 0 },
    readonly: { type: Boolean, default: false },
    selectedId: { type: Number, default: null },
});

const emit = defineEmits(['select', 'add-child', 'edit', 'link', 'archive', 'restore', 'delete']);

const collapsed = ref(new Set());

function isCollapsed(id) {
    return collapsed.value.has(id);
}

function toggle(id) {
    const next = new Set(collapsed.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    collapsed.value = next;
}
</script>

<template>
    <ul :class="depth > 0 ? 'ml-4 sm:ml-6 pl-3.5 border-l border-line space-y-1 mt-1' : 'space-y-1.5'" role="list">
        <li v-for="node in nodes" :key="node.id">
            <div
                class="group rounded-xl px-3 py-2.5 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 border"
                :class="[
                    selectedId === node.id
                        ? 'bg-accent-soft/60 border-accent-border'
                        : 'bg-transparent hover:bg-subtle/60 border-transparent hover:border-line',
                    node.is_archived ? 'opacity-65' : '',
                ]"
            >
                <div class="flex items-start gap-2 min-w-0 flex-1">
                    <button
                        v-if="node.children?.length"
                        type="button"
                        class="mt-0.5 p-1 rounded-md text-fg-muted hover:text-fg hover:bg-subtle shrink-0"
                        :aria-expanded="!isCollapsed(node.id)"
                        :aria-label="isCollapsed(node.id) ? `Expand ${node.name}` : `Collapse ${node.name}`"
                        @click="toggle(node.id)"
                    >
                        <ChevronRight v-if="isCollapsed(node.id)" class="w-3.5 h-3.5" aria-hidden="true" />
                        <ChevronDown v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    </button>
                    <span
                        v-else
                        class="mt-1.5 ml-1.5 mr-1 w-2 h-2 rounded-full shrink-0"
                        :class="node.is_archived ? 'bg-fg-muted/40' : 'bg-accent/55'"
                        aria-hidden="true"
                    />

                    <button
                        type="button"
                        class="text-left min-w-0 flex-1 rounded-md focus-visible:outline-2"
                        @click="emit('select', node)"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="text-sm leading-snug text-fg"
                                :class="[depth === 0 ? 'font-display font-semibold' : 'font-medium', node.is_archived ? 'line-through text-fg-muted' : '']"
                            >
                                {{ node.name }}
                            </span>
                            <span v-if="node.is_archived" class="rounded-md px-1.5 py-0.5 text-[10px] font-medium tone-neutral">
                                Archived
                            </span>
                            <slot name="badge" :node="node" />
                        </div>

                        <p v-if="node.description" class="text-xs text-fg-muted mt-0.5 line-clamp-1">
                            {{ node.description }}
                        </p>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 mt-1 text-[11px] text-fg-muted">
                            <span v-if="node.counts?.flashcards" class="inline-flex items-center gap-1">
                                <Layers class="w-3 h-3" aria-hidden="true" />
                                {{ node.counts.flashcards }} {{ node.counts.flashcards === 1 ? 'card' : 'cards' }}
                            </span>
                            <span v-if="node.counts?.decks" class="inline-flex items-center gap-1">
                                <BookOpen class="w-3 h-3" aria-hidden="true" />
                                {{ node.counts.decks }} {{ node.counts.decks === 1 ? 'deck' : 'decks' }}
                            </span>
                            <span v-if="node.counts?.reviewers" class="inline-flex items-center gap-1">
                                <FileText class="w-3 h-3" aria-hidden="true" />
                                {{ node.counts.reviewers }} {{ node.counts.reviewers === 1 ? 'reviewer' : 'reviewers' }}
                            </span>
                            <span v-if="node.children?.length" class="inline-flex items-center gap-1">
                                <FolderTree class="w-3 h-3" aria-hidden="true" />
                                {{ node.children.length }} {{ node.children.length === 1 ? 'subtopic' : 'subtopics' }}
                            </span>
                            <span
                                v-if="!node.counts?.flashcards && !node.counts?.decks && !node.counts?.reviewers && !node.children?.length"
                                class="italic text-fg-muted/80"
                            >
                                No materials linked yet
                            </span>
                        </div>
                    </button>
                </div>

                <div class="flex items-center gap-2 shrink-0 pl-7 sm:pl-0">
                    <slot name="trailing" :node="node" />

                    <div v-if="!readonly" class="flex items-center gap-0.5">
                        <button
                            v-if="!node.is_archived"
                            type="button"
                            class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition"
                            :title="`Add subtopic under ${node.name}`"
                            :aria-label="`Add subtopic under ${node.name}`"
                            @click="emit('add-child', node)"
                        >
                            <Plus class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button
                            v-if="!node.is_archived"
                            type="button"
                            class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition"
                            :title="`Link materials to ${node.name}`"
                            :aria-label="`Link materials to ${node.name}`"
                            @click="emit('link', node)"
                        >
                            <Link2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button
                            v-if="!node.is_archived"
                            type="button"
                            class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition"
                            :title="`Edit ${node.name}`"
                            :aria-label="`Edit ${node.name}`"
                            @click="emit('edit', node)"
                        >
                            <Pencil class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button
                            v-if="!node.is_archived"
                            type="button"
                            class="p-1.5 rounded-lg text-fg-muted hover:text-[var(--tone-warn-fg)] hover:bg-subtle transition"
                            :title="`Archive ${node.name}`"
                            :aria-label="`Archive ${node.name}`"
                            @click="emit('archive', node)"
                        >
                            <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button
                            v-else
                            type="button"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-medium text-accent hover:bg-accent-soft transition"
                            :aria-label="`Restore ${node.name}`"
                            @click="emit('restore', node)"
                        >
                            <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                            Restore
                        </button>
                        <button
                            type="button"
                            class="p-1.5 rounded-lg text-fg-muted hover:text-[var(--tone-danger-fg)] hover:bg-subtle transition"
                            :title="`Delete ${node.name}`"
                            :aria-label="`Delete ${node.name}`"
                            @click="emit('delete', node)"
                        >
                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>

            <TopicTree
                v-if="node.children?.length && !isCollapsed(node.id)"
                :nodes="node.children"
                :depth="depth + 1"
                :readonly="readonly"
                :selected-id="selectedId"
                @select="emit('select', $event)"
                @add-child="emit('add-child', $event)"
                @edit="emit('edit', $event)"
                @link="emit('link', $event)"
                @archive="emit('archive', $event)"
                @restore="emit('restore', $event)"
                @delete="emit('delete', $event)"
            >
                <template #badge="slotProps">
                    <slot name="badge" v-bind="slotProps" />
                </template>
                <template #trailing="slotProps">
                    <slot name="trailing" v-bind="slotProps" />
                </template>
            </TopicTree>
        </li>
    </ul>
</template>
