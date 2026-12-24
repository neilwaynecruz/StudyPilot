<script setup>
import { ref, computed, watch } from 'vue';
import api, { extractErrorMessage } from '@/lib/api';
import ModalDialog from './ModalDialog.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    subjectId: { type: Number, required: true },
    subjectName: { type: String, default: '' },
    mode: { type: String, default: 'edit' }, // edit | links
    topic: { type: Object, default: null },
    defaultParentId: { type: Number, default: null },
    existingTopics: { type: Array, default: () => [] },
    availableDecks: { type: Array, default: () => [] },
    availableCards: { type: Array, default: () => [] },
    availableReviewers: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'saved']);

const activeTab = ref('details');
const saving = ref(false);
const error = ref('');

const form = ref({
    name: '',
    description: '',
    parent_id: '',
    display_order: 0,
});

const selectedDeckIds = ref([]);
const selectedCardIds = ref([]);
const selectedReviewerIds = ref([]);
const loadingLinks = ref(false);

const parentOptions = computed(() => {
    const excludeId = props.topic?.id ?? null;
    return props.existingTopics.filter((t) => !t.is_archived && t.id !== excludeId);
});

watch(
    () => [props.open, props.topic, props.defaultParentId, props.mode],
    async ([open]) => {
        if (!open) return;
        error.value = '';
        activeTab.value = props.mode === 'links' && props.topic ? 'links' : 'details';

        if (props.topic) {
            form.value = {
                name: props.topic.name || '',
                description: props.topic.description || '',
                parent_id: props.topic.parent_id ? String(props.topic.parent_id) : '',
                display_order: Number(props.topic.display_order ?? 0),
            };
            loadingLinks.value = true;
            try {
                const { data } = await api.get(`/topics/${props.topic.id}`);
                selectedDeckIds.value = (data.data.decks || []).map((d) => d.id);
                selectedCardIds.value = (data.data.flashcards || []).map((c) => c.id);
                selectedReviewerIds.value = (data.data.reviewers || []).map((r) => r.id);
            } catch {
                selectedDeckIds.value = [];
                selectedCardIds.value = [];
                selectedReviewerIds.value = [];
            } finally {
                loadingLinks.value = false;
            }
        } else {
            form.value = {
                name: '',
                description: '',
                parent_id: props.defaultParentId ? String(props.defaultParentId) : '',
                display_order: props.existingTopics.length + 1,
            };
            selectedDeckIds.value = [];
            selectedCardIds.value = [];
            selectedReviewerIds.value = [];
        }
    },
    { immediate: true },
);

function toggleId(listRef, id) {
    if (listRef.value.includes(id)) {
        listRef.value = listRef.value.filter((x) => x !== id);
    } else {
        listRef.value = [...listRef.value, id];
    }
}

async function save() {
    saving.value = true;
    error.value = '';
    try {
        if (props.topic) {
            if (activeTab.value === 'details') {
                await api.put(`/topics/${props.topic.id}`, {
                    name: form.value.name.trim(),
                    description: form.value.description.trim() || null,
                    parent_id: form.value.parent_id ? Number(form.value.parent_id) : null,
                    display_order: Math.max(0, Number(form.value.display_order) || 0),
                });
            }
            await api.put(`/topics/${props.topic.id}/links`, {
                deck_ids: selectedDeckIds.value,
                flashcard_ids: selectedCardIds.value,
                reviewer_ids: selectedReviewerIds.value,
            });
            emit('saved', 'Topic updated.');
        } else {
            await api.post(`/subjects/${props.subjectId}/topics`, {
                name: form.value.name.trim(),
                description: form.value.description.trim() || null,
                parent_id: form.value.parent_id ? Number(form.value.parent_id) : null,
                display_order: Math.max(0, Number(form.value.display_order) || 0),
                deck_ids: selectedDeckIds.value,
                flashcard_ids: selectedCardIds.value,
                reviewer_ids: selectedReviewerIds.value,
            });
            emit('saved', 'Topic created.');
        }
    } catch (e) {
        error.value = extractErrorMessage(e, 'Could not save topic.');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <ModalDialog
        :open="open"
        :title="topic ? (activeTab === 'links' ? `Link materials — ${topic.name}` : `Edit topic`) : (defaultParentId ? 'New subtopic' : 'New topic')"
        :subtitle="subjectName ? `Subject: ${subjectName}` : 'Organize concepts cleanly under this subject.'"
        max-width="max-w-xl"
        @close="emit('close')"
    >
        <div class="space-y-4">
            <div v-if="error" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs">
                {{ error }}
            </div>

            <div class="flex items-center gap-1 border-b border-line">
                <button
                    type="button"
                    class="px-3 py-2 text-xs font-medium border-b-2 transition-colors"
                    :class="activeTab === 'details' ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'"
                    @click="activeTab = 'details'"
                >
                    Topic details
                </button>
                <button
                    type="button"
                    class="px-3 py-2 text-xs font-medium border-b-2 transition-colors"
                    :class="activeTab === 'links' ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'"
                    @click="activeTab = 'links'"
                >
                    Linked materials ({{ selectedDeckIds.length + selectedCardIds.length + selectedReviewerIds.length }})
                </button>
            </div>

            <form v-if="activeTab === 'details'" id="topic-details-form" class="space-y-3.5" @submit.prevent="save">
                <div>
                    <label for="topic-name-input" class="block text-xs font-medium text-fg-secondary mb-1">Topic name</label>
                    <input
                        id="topic-name-input"
                        v-model="form.name"
                        type="text"
                        required
                        maxlength="140"
                        placeholder="e.g. OSI Model, Subnetting, Normalization"
                        class="input-field"
                    />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label for="topic-parent-select" class="block text-xs font-medium text-fg-secondary mb-1">Parent topic (optional)</label>
                        <select id="topic-parent-select" v-model="form.parent_id" class="input-field">
                            <option value="">Top-level topic</option>
                            <option v-for="p in parentOptions" :key="p.id" :value="String(p.id)">
                                {{ p.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="topic-order-input" class="block text-xs font-medium text-fg-secondary mb-1">Order</label>
                        <input
                            id="topic-order-input"
                            v-model.number="form.display_order"
                            type="number"
                            min="0"
                            max="65000"
                            class="input-field font-mono"
                        />
                    </div>
                </div>

                <div>
                    <label for="topic-desc-input" class="block text-xs font-medium text-fg-secondary mb-1">Notes or scope (optional)</label>
                    <textarea
                        id="topic-desc-input"
                        v-model="form.description"
                        rows="3"
                        maxlength="1500"
                        placeholder="Key concepts, chapters, or exam coverage notes..."
                        class="input-field"
                    />
                </div>
            </form>

            <div v-else class="space-y-4">
                <p v-if="loadingLinks" class="text-xs text-fg-muted py-4 text-center">Loading linked materials…</p>
                <template v-else>
                    <div>
                        <div class="text-xs font-semibold text-fg mb-1.5">Flashcard decks ({{ selectedDeckIds.length }})</div>
                        <p v-if="availableDecks.length === 0" class="text-xs text-fg-muted">No active flashcard decks in this subject yet.</p>
                        <div v-else class="flex flex-wrap gap-1.5 max-h-28 overflow-y-auto">
                            <button
                                v-for="d in availableDecks"
                                :key="d.id"
                                type="button"
                                class="rounded-lg px-2.5 py-1.5 text-xs border transition"
                                :class="selectedDeckIds.includes(d.id) ? 'bg-accent-soft border-accent-border text-accent font-medium' : 'bg-surface border-line text-fg-secondary hover:bg-subtle'"
                                :aria-pressed="selectedDeckIds.includes(d.id)"
                                @click="toggleId(selectedDeckIds, d.id)"
                            >
                                {{ d.name }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <div class="text-xs font-semibold text-fg mb-1.5">Individual flashcards ({{ selectedCardIds.length }})</div>
                        <p v-if="availableCards.length === 0" class="text-xs text-fg-muted">No active flashcards in this subject yet.</p>
                        <div v-else class="space-y-1 max-h-40 overflow-y-auto border border-line rounded-xl p-2 bg-canvas/35">
                            <label
                                v-for="c in availableCards"
                                :key="c.id"
                                class="flex items-start gap-2 px-2 py-1.5 rounded-lg hover:bg-subtle/60 cursor-pointer text-xs"
                            >
                                <input
                                    type="checkbox"
                                    :checked="selectedCardIds.includes(c.id)"
                                    class="mt-0.5 rounded border-line-strong text-accent"
                                    @change="toggleId(selectedCardIds, c.id)"
                                />
                                <span class="text-fg line-clamp-1">{{ c.front }}</span>
                            </label>
                        </div>
                    </div>

                    <div>
                        <div class="text-xs font-semibold text-fg mb-1.5">Reviewers ({{ selectedReviewerIds.length }})</div>
                        <p v-if="availableReviewers.length === 0" class="text-xs text-fg-muted">No reviewers in this subject yet.</p>
                        <div v-else class="space-y-1 max-h-36 overflow-y-auto border border-line rounded-xl p-2 bg-canvas/35">
                            <label
                                v-for="r in availableReviewers"
                                :key="r.id"
                                class="flex items-start gap-2 px-2 py-1.5 rounded-lg hover:bg-subtle/60 cursor-pointer text-xs"
                            >
                                <input
                                    type="checkbox"
                                    :checked="selectedReviewerIds.includes(r.id)"
                                    class="mt-0.5 rounded border-line-strong text-accent"
                                    @change="toggleId(selectedReviewerIds, r.id)"
                                />
                                <span class="text-fg line-clamp-1">{{ r.title }} <span class="text-fg-muted">· {{ r.topic }}</span></span>
                            </label>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <template #footer>
            <button type="button" class="btn-secondary" :disabled="saving" @click="emit('close')">Cancel</button>
            <button type="button" class="btn-primary" :disabled="saving || !form.name.trim()" @click="save">
                {{ saving ? 'Saving…' : (topic ? 'Save changes' : 'Create topic') }}
            </button>
        </template>
    </ModalDialog>
</template>
