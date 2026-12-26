<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { GraduationCap, Plus, Trash2, CheckCircle2, Circle, Play, AlertCircle } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatDate, formatMinutes } from '@/lib/format';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import MasteryBadge from '@/components/MasteryBadge.vue';

const route = useRoute();
const router = useRouter();
const app = useAppStore();

const exams = ref([]);
const reviewers = ref([]);
const decks = ref([]);
const allTopics = ref([]);
const loading = ref(true);
const selectedTaskId = ref(route.query.task_id ? Number(route.query.task_id) : null);

const topicForm = ref({ title: '', description: '', reviewer_id: '', deck_id: '', subject_topic_id: '' });
const addingTopic = ref(false);
const savingNotes = ref(false);

const activeExam = computed(() => {
    if (selectedTaskId.value) {
        return exams.value.find((e) => Number(e.task.id) === Number(selectedTaskId.value)) || exams.value[0] || null;
    }
    return exams.value[0] || null;
});

const compatibleReviewers = computed(() => {
    const sid = activeExam.value?.task?.subject?.id;
    return sid ? reviewers.value.filter((r) => Number(r.subject_id) === Number(sid)) : reviewers.value;
});

const compatibleDecks = computed(() => {
    const sid = activeExam.value?.task?.subject?.id;
    return sid ? decks.value.filter((d) => Number(d.subject_id) === Number(sid)) : decks.value;
});

const compatibleSubjectTopics = computed(() => {
    const sid = activeExam.value?.task?.subject?.id;
    return sid ? allTopics.value.filter((t) => Number(t.subject_id) === Number(sid) && !t.is_archived) : [];
});

async function fetchAll(silent = false) {
    const cached = app.getCached('exam_prep');
    if (cached) {
        exams.value = cached.exams;
        reviewers.value = cached.reviewers;
        decks.value = cached.decks;
        allTopics.value = cached.allTopics;
        if (!selectedTaskId.value && exams.value.length > 0) {
            selectedTaskId.value = exams.value[0].task.id;
        }
        loading.value = false;
    } else if (!silent || exams.value.length === 0) {
        loading.value = true;
    }
    try {
        const [exRes, revRes, deckRes, topRes] = await Promise.all([
            api.get('/exam-preparations'),
            api.get('/reviewers'),
            api.get('/flashcard-decks'),
            api.get('/topics'),
        ]);
        exams.value = exRes.data.data;
        reviewers.value = revRes.data.data;
        decks.value = deckRes.data.data;
        allTopics.value = topRes.data.data || [];
        app.setCached('exam_prep', {
            exams: exams.value,
            reviewers: reviewers.value,
            decks: decks.value,
            allTopics: allTopics.value,
        });
        if (!selectedTaskId.value && exams.value.length > 0) {
            selectedTaskId.value = exams.value[0].task.id;
        }
    } catch {
        if (!cached) app.toast('Failed to load exam preparations.', 'error');
    } finally {
        loading.value = false;
    }
}

async function ensurePrep(exam) {
    if (exam.id) return exam.id;
    const { data } = await api.post(`/exam-preparations/for-task/${exam.task.id}`);
    replaceExam(data.data);
    return data.data.id;
}

function replaceExam(updated) {
    const idx = exams.value.findIndex((e) => e.task.id === updated.task.id);
    if (idx !== -1) exams.value[idx] = updated;
}

async function addTopic() {
    if (!activeExam.value || !topicForm.value.title.trim()) return;
    addingTopic.value = true;
    try {
        const prepId = await ensurePrep(activeExam.value);
        const { data } = await api.post(`/exam-preparations/${prepId}/topics`, {
            title: topicForm.value.title.trim(),
            description: topicForm.value.description || null,
            reviewer_id: topicForm.value.reviewer_id || null,
            deck_id: topicForm.value.deck_id || null,
            subject_topic_id: topicForm.value.subject_topic_id || null,
        });
        replaceExam(data.data);
        topicForm.value = { title: '', description: '', reviewer_id: '', deck_id: '', subject_topic_id: '' };
        app.toast('Topic added.');
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not add topic.'), 'error');
    } finally {
        addingTopic.value = false;
    }
}

async function toggleTopicReviewed(topic) {
    if (!activeExam.value?.id) return;
    try {
        const { data } = await api.put(`/exam-preparations/${activeExam.value.id}/topics/${topic.id}`, {
            is_reviewed: !topic.is_reviewed,
        });
        replaceExam(data.data);
    } catch {
        app.toast('Could not update topic.', 'error');
    }
}

async function deleteTopic(topic) {
    if (!activeExam.value?.id) return;
    try {
        const { data } = await api.delete(`/exam-preparations/${activeExam.value.id}/topics/${topic.id}`);
        replaceExam(data.data);
        app.toast('Topic removed.');
    } catch {
        app.toast('Could not delete topic.', 'error');
    }
}

async function saveNotes() {
    if (!activeExam.value) return;
    savingNotes.value = true;
    try {
        const prepId = await ensurePrep(activeExam.value);
        const { data } = await api.put(`/exam-preparations/${prepId}`, {
            notes: activeExam.value.notes || '',
        });
        replaceExam(data.data);
        app.toast('Preparation notes saved.');
    } catch {
        app.toast('Could not save notes.', 'error');
    } finally {
        savingNotes.value = false;
    }
}

async function launchExamReview() {
    if (!activeExam.value) return;
    const prepId = await ensurePrep(activeExam.value);
    router.push({ path: '/flashcards/practice', query: { exam_preparation_id: String(prepId), mode: 'exam' } });
}

onMounted(() => fetchAll(false));
useSyncRefresh(['learning', 'tasks', 'subjects', 'reviewers'], () => fetchAll(true), {
    skipWhen: () => typeof document !== 'undefined' && document.activeElement?.tagName === 'TEXTAREA',
});
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div>
                <h1 class="page-title text-fg">Exam preparation</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Coverage checklists, linked reviewers and flashcards, and time available before your authoritative Exam task deadlines.</p>
            </div>
            <router-link to="/tasks" class="btn-secondary py-2! text-xs! self-start sm:self-auto">Manage exam tasks</router-link>
        </div>

        <LoadingSkeleton v-if="loading" layout="list" label="Loading exam checklists…" :rows="3" />

        <EmptyState
            v-else-if="exams.length === 0"
            :icon="GraduationCap"
            title="No exam tasks yet"
            description="Create a task with type &quot;Exam&quot; in Tasks to unlock its preparation workspace here."
        >
            <template #action>
                <router-link to="/tasks" class="btn-primary">Go to Tasks</router-link>
            </template>
        </EmptyState>

        <div v-else class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
            <!-- Exam list -->
            <aside class="@min-[50rem]/workspace:col-span-4 space-y-2">
                <button
                    v-for="ex in exams"
                    :key="ex.task.id"
                    type="button"
                    class="w-full text-left panel p-4 transition-colors"
                    :class="activeExam?.task.id === ex.task.id ? 'border-accent bg-subtle/40' : 'hover:bg-subtle/30'"
                    @click="selectedTaskId = ex.task.id"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-mono text-[11px] text-fg-muted">
                                {{ ex.task.subject?.code }} · {{ ex.task.due_date ? formatDate(ex.task.due_date) : 'No date' }}
                            </div>
                            <div class="font-display font-semibold text-sm text-fg truncate mt-0.5">{{ ex.task.title }}</div>
                        </div>
                        <span class="font-mono text-[11px] text-fg-muted shrink-0">
                            {{ ex.indicators.coverage_reviewed_percent === null ? '—' : `${ex.indicators.coverage_reviewed_percent}%` }}
                        </span>
                    </div>
                    <div class="text-[11px] text-fg-secondary mt-1.5">
                        {{ ex.indicators.reviewed_topics }}/{{ ex.indicators.total_topics }} topics reviewed · {{ ex.indicators.due_backlog }} cards due
                    </div>
                </button>
            </aside>

            <!-- Active exam workspace -->
            <section v-if="activeExam" class="@min-[50rem]/workspace:col-span-8 space-y-4">
                <div class="panel p-5 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                        <div>
                            <div class="font-mono text-xs text-fg-muted">
                                {{ activeExam.task.subject?.code }} · Due {{ formatDate(activeExam.task.due_date) }}
                                <span v-if="activeExam.task.days_until_due !== null">
                                    ({{ activeExam.task.days_until_due >= 0 ? `${activeExam.task.days_until_due}d left` : 'Past deadline' }})
                                </span>
                            </div>
                            <h2 class="font-display text-xl font-bold text-fg mt-0.5">{{ activeExam.task.title }}</h2>
                        </div>
                        <button type="button" class="btn-primary py-2! text-xs! shrink-0" :disabled="activeExam.indicators.linked_active_cards === 0" @click="launchExamReview">
                            <Play class="w-3.5 h-3.5" aria-hidden="true" /> Review exam cards
                        </button>
                    </div>

                    <!-- Separate transparent indicators (no grade prediction) -->
                    <div class="fluid-grid [--grid-min:7rem] pt-3 border-t border-line">
                        <div>
                            <div class="text-xs text-fg-muted">Topics reviewed</div>
                            <div class="font-display text-lg font-bold text-fg mt-0.5">
                                {{ activeExam.indicators.coverage_reviewed_percent === null ? '—' : `${activeExam.indicators.coverage_reviewed_percent}%` }}
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-fg-muted">Card coverage</div>
                            <div class="font-display text-lg font-bold text-fg mt-0.5">
                                {{ activeExam.indicators.flashcard_coverage_percent === null ? '—' : `${activeExam.indicators.flashcard_coverage_percent}%` }}
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-fg-muted">Recall (30d)</div>
                            <div class="font-display text-lg font-bold text-fg mt-0.5">
                                {{ activeExam.indicators.recent_recall_success_percent === null ? '—' : `${activeExam.indicators.recent_recall_success_percent}%` }}
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-fg-muted">Due now / practice again</div>
                            <div class="font-display text-lg font-bold text-fg mt-0.5">
                                {{ activeExam.indicators.due_backlog }} / {{ activeExam.indicators.relearning_count }}
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-fg-muted">Available prep</div>
                            <div class="font-display text-lg font-bold text-fg mt-0.5">
                                {{ formatMinutes(activeExam.indicators.available_prep_minutes) }}
                            </div>
                        </div>
                    </div>

                    <div v-if="activeExam.warnings?.length" class="rounded-lg tone-warn px-4 py-3 text-xs space-y-1">
                        <div class="font-semibold flex items-center gap-1.5">
                            <AlertCircle class="w-3.5 h-3.5" aria-hidden="true" /> Preparation notes
                        </div>
                        <ul class="list-disc pl-5 space-y-0.5">
                            <li v-for="w in activeExam.warnings" :key="w">{{ w }}</li>
                        </ul>
                    </div>
                </div>

                <!-- Topics -->
                <div class="panel p-5 space-y-4">
                    <h3 class="font-display text-base font-semibold text-fg">Coverage topics</h3>
                    <div v-if="activeExam.topics.length === 0" class="text-xs text-fg-muted">No topics added yet. Break down what this exam covers below.</div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="t in activeExam.topics" :key="t.id" class="py-2.5 flex items-start justify-between gap-3">
                            <button type="button" class="flex items-start gap-2.5 text-left min-w-0 flex-1" @click="toggleTopicReviewed(t)">
                                <CheckCircle2 v-if="t.is_reviewed" class="w-4 h-4 text-accent shrink-0 mt-0.5" aria-hidden="true" />
                                <Circle v-else class="w-4 h-4 text-fg-muted shrink-0 mt-0.5" aria-hidden="true" />
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-medium" :class="t.is_reviewed ? 'line-through text-fg-muted' : 'text-fg'">{{ t.title }}</span>
                                        <MasteryBadge v-if="t.subject_topic?.mastery" :mastery="t.subject_topic.mastery" compact />
                                    </div>
                                    <div class="text-[11px] text-fg-muted flex flex-wrap gap-x-2 mt-0.5">
                                        <span v-if="t.subject_topic" class="text-accent font-medium">Topic: {{ t.subject_topic.name }}</span>
                                        <span v-if="t.reviewer">Reviewer: {{ t.reviewer.title }}</span>
                                        <span v-if="t.deck">Deck: {{ t.deck.name }}</span>
                                    </div>
                                </div>
                            </button>
                            <button type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-[var(--tone-danger-fg)] hover:bg-subtle shrink-0" :aria-label="`Remove ${t.title}`" @click="deleteTopic(t)">
                                <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>

                    <form class="pt-3 border-t border-line space-y-2.5" @submit.prevent="addTopic">
                        <div class="flex flex-col sm:flex-row sm:items-end gap-2">
                            <label class="block min-w-0 flex-1 text-xs text-fg-secondary">
                                <span class="mb-1 block">Topic name</span>
                                <input v-model="topicForm.title" required maxlength="160" placeholder="For example, subnet masks" class="input-field py-2! text-xs" />
                            </label>
                            <button type="submit" class="btn-primary py-2! px-3.5! text-xs! shrink-0 justify-center" :disabled="addingTopic">
                                <Plus class="w-3.5 h-3.5" aria-hidden="true" /> Add topic
                            </button>
                        </div>
                        <div class="fluid-grid [--grid-min:9rem]">
                            <select v-model="topicForm.subject_topic_id" aria-label="Link structured subject topic" class="input-field py-2! text-xs">
                                <option value="">Topic (optional)</option>
                                <option v-for="st in compatibleSubjectTopics" :key="st.id" :value="st.id">{{ st.name }}</option>
                            </select>
                            <select v-model="topicForm.reviewer_id" aria-label="Link study note" class="input-field py-2! text-xs">
                                <option value="">Study note (optional)</option>
                                <option v-for="r in compatibleReviewers" :key="r.id" :value="r.id">{{ r.topic }}</option>
                            </select>
                            <select v-model="topicForm.deck_id" aria-label="Link flashcard deck" class="input-field py-2! text-xs">
                                <option value="">Deck (optional)</option>
                                <option v-for="d in compatibleDecks" :key="d.id" :value="d.id">{{ d.name }}</option>
                            </select>
                        </div>
                    </form>
                </div>

                <!-- Notes -->
                <div class="panel p-5 space-y-2.5">
                    <label for="exam-notes" class="font-display text-sm font-semibold text-fg">Preparation notes</label>
                    <textarea id="exam-notes" v-model="activeExam.notes" rows="3" maxlength="2000" class="input-field text-xs" placeholder="Exam format, allowed materials, weak areas to prioritize..." />
                    <div class="flex justify-end">
                        <button type="button" class="btn-secondary py-1.5! text-xs!" :disabled="savingNotes" @click="saveNotes">
                            {{ savingNotes ? 'Saving...' : 'Save notes' }}
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
