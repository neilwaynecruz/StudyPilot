<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    ArrowLeft,
    Clock,
    CheckSquare,
    FileText,
    User,
    Timer,
    Calendar,
    FolderTree,
    Plus,
    Search,
    Archive,
    Play,
} from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatDate, formatMinutes, formatRelativeDue, healthBarColor } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import TopicTree from '@/components/TopicTree.vue';
import TopicFormModal from '@/components/TopicFormModal.vue';
import TopicDetailDrawer from '@/components/TopicDetailDrawer.vue';
import MasteryBadge from '@/components/MasteryBadge.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';

const route = useRoute();
const router = useRouter();
const app = useAppStore();

const subject = ref(null);
const loading = ref(true);

const topicsTree = ref([]);
const topicsFlat = ref([]);
const topicStats = ref({ active_count: 0, archived_count: 0, total_count: 0 });
const showArchivedTopics = ref(false);
const topicSearch = ref('');

const subjectDecks = ref([]);
const subjectCards = ref([]);

const topicModalOpen = ref(false);
const topicModalMode = ref('edit');
const editingTopic = ref(null);
const defaultParentId = ref(null);

const selectedTopic = ref(null);
const archiveTarget = ref(null);
const archivingTopic = ref(false);
const deleteTopicTarget = ref(null);
const deletingTopic = ref(false);

let searchTimer;

const hasTopics = computed(() => topicsTree.value.length > 0);

async function loadTopics() {
    if (!subject.value) return;
    try {
        const { data } = await api.get(`/subjects/${subject.value.id}/topics`, {
            params: {
                include_archived: showArchivedTopics.value ? 1 : 0,
                search: topicSearch.value.trim() || undefined,
            },
        });
        topicsTree.value = data.tree || [];
        topicsFlat.value = data.flat || [];
        topicStats.value = data.stats || { active_count: 0, archived_count: 0, total_count: 0 };
    } catch {
        app.toast('Could not load subject topics.', 'error');
    }
}

async function loadLinkableResources() {
    if (!subject.value) return;
    try {
        const [deckRes, cardRes] = await Promise.all([
            api.get('/flashcard-decks', { params: { subject_id: subject.value.id } }),
            api.get('/flashcards', { params: { subject_id: subject.value.id, per_page: 100 } }),
        ]);
        subjectDecks.value = deckRes.data.data || [];
        subjectCards.value = cardRes.data.data || [];
    } catch {
        subjectDecks.value = [];
        subjectCards.value = [];
    }
}

async function load(silent = false) {
    if (!silent || !subject.value) {
        loading.value = true;
        selectedTopic.value = null;
    }
    try {
        const { data } = await api.get(`/subjects/${route.params.id}`);
        subject.value = data.data;
        if (subject.value?.topics_overview) {
            topicsTree.value = subject.value.topics_overview.tree || [];
            topicsFlat.value = subject.value.topics_overview.flat || [];
            topicStats.value = subject.value.topics_overview.stats || { active_count: 0, archived_count: 0, total_count: 0 };
        }
        await loadLinkableResources();
    } catch {
        if (!silent) {
            app.toast('Subject not found.', 'error');
            router.push('/subjects');
        }
    } finally {
        loading.value = false;
    }
}

function openCreateTopic(parent = null) {
    editingTopic.value = null;
    defaultParentId.value = parent ? parent.id : null;
    topicModalMode.value = 'edit';
    topicModalOpen.value = true;
}

function openEditTopic(topic, mode = 'edit') {
    editingTopic.value = topic;
    defaultParentId.value = null;
    topicModalMode.value = mode;
    topicModalOpen.value = true;
}

async function handleTopicSaved(msg) {
    topicModalOpen.value = false;
    app.toast(msg || 'Topic saved.');
    await loadTopics();
    if (selectedTopic.value) {
        await selectTopic(selectedTopic.value);
    }
}

async function selectTopic(node) {
    try {
        const { data } = await api.get(`/topics/${node.id}`);
        selectedTopic.value = data.data;
    } catch {
        app.toast('Could not load topic details.', 'error');
    }
}

async function confirmArchiveTopic() {
    if (!archiveTarget.value) return;
    archivingTopic.value = true;
    try {
        const { data } = await api.post(`/topics/${archiveTarget.value.id}/archive`);
        app.toast(data.message);
        if (selectedTopic.value?.id === archiveTarget.value.id) {
            selectedTopic.value = null;
        }
        archiveTarget.value = null;
        await loadTopics();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not archive topic.'), 'error');
    } finally {
        archivingTopic.value = false;
    }
}

async function restoreTopic(node) {
    try {
        const { data } = await api.post(`/topics/${node.id}/restore`);
        app.toast(data.message);
        await loadTopics();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not restore topic.'), 'error');
    }
}

async function confirmDeleteTopic() {
    if (!deleteTopicTarget.value) return;
    deletingTopic.value = true;
    try {
        const { data } = await api.delete(`/topics/${deleteTopicTarget.value.id}`);
        app.toast(data.message || 'Topic deleted.');
        if (selectedTopic.value?.id === deleteTopicTarget.value.id) {
            selectedTopic.value = null;
        }
        deleteTopicTarget.value = null;
        await loadTopics();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not delete topic.'), 'error');
        deleteTopicTarget.value = null;
    } finally {
        deletingTopic.value = false;
    }
}

function onTopicSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadTopics, 180);
}

watch(() => route.params.id, () => load(false));
onMounted(() => load(false));
useSyncRefresh(['subjects', 'tasks', 'reviewers', 'sessions', 'learning'], () => load(true));
</script>

<template>
    <div class="space-y-5">
        <router-link to="/subjects" class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-secondary hover:text-fg">
            <ArrowLeft class="w-4 h-4" aria-hidden="true" />
            Subjects
        </router-link>

        <LoadingSkeleton v-if="loading" :rows="2" />

        <template v-else-if="subject">
            <section class="panel p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <div class="flex items-start gap-4">
                    <span class="w-2.5 h-16 rounded-full shrink-0 mt-1" :style="{ backgroundColor: subject.color }" aria-hidden="true" />
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs text-fg-muted">{{ subject.code }} · {{ subject.semester }}</span>
                            <StatusBadge kind="neutral" :label="subject.difficulty_level" />
                            <StatusBadge :label="subject.health.label" />
                        </div>
                        <h1 class="page-title text-fg mt-1">{{ subject.name }}</h1>
                        <p v-if="subject.description" class="text-sm text-fg-secondary mt-1.5 max-w-2xl leading-relaxed">{{ subject.description }}</p>
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-fg-muted mt-3">
                            <span v-if="subject.instructor" class="inline-flex items-center gap-1.5"><User class="w-3.5 h-3.5" aria-hidden="true" /> {{ subject.instructor }}</span>
                            <span v-if="subject.schedule" class="inline-flex items-center gap-1.5"><Calendar class="w-3.5 h-3.5" aria-hidden="true" /> {{ subject.schedule }}</span>
                        </div>
                    </div>
                </div>

                <div class="w-full lg:w-64 shrink-0 lg:border-l lg:border-line lg:pl-6">
                    <div class="flex items-baseline justify-between">
                        <span class="text-xs text-fg-muted">Subject progress</span>
                        <span class="font-display text-3xl font-bold text-fg">{{ subject.health.score === null ? '—' : `${subject.health.score}%` }}</span>
                    </div>
                    <div class="h-1.5 rounded-full bg-muted overflow-hidden mt-2">
                        <div class="h-full rounded-full" :style="{ width: `${subject.health.score ?? 0}%`, backgroundColor: healthBarColor(subject.health.label) }" />
                    </div>
                    <p class="text-xs text-fg-muted mt-2 leading-relaxed">{{ subject.health.explanation }}</p>
                </div>
            </section>

            <div class="panel px-5 py-4 grid grid-cols-2 sm:grid-cols-5 gap-4 divide-y sm:divide-y-0 sm:divide-x divide-line">
                <div class="sm:pr-4">
                    <div class="text-xs text-fg-muted">Completion</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ subject.health.metrics.completion_rate }}%</div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">Avg progress</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ subject.health.metrics.avg_progress }}%</div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">Overdue</div>
                    <div class="font-display text-xl font-bold mt-0.5" :class="subject.health.metrics.overdue_tasks > 0 ? 'text-[var(--tone-danger-fg)]' : 'text-fg'">
                        {{ subject.health.metrics.overdue_tasks }}
                    </div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">This week</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ formatMinutes(subject.health.metrics.study_minutes_week) }}</div>
                </div>
                <div class="pt-3 sm:pt-0 sm:pl-4">
                    <div class="text-xs text-fg-muted">Topics</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ topicStats.active_count }}</div>
                </div>
            </div>

            <!-- Subject Topics & Subtopics Hierarchy (Phase 11B) -->
            <section class="panel overflow-hidden">
                <div class="px-5 py-4 border-b border-line flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                            <FolderTree class="w-4 h-4 text-accent" aria-hidden="true" />
                            Topics &amp; subtopics
                            <span class="font-mono text-xs font-normal text-fg-muted">({{ topicStats.active_count }})</span>
                        </h2>
                        <p class="text-xs text-fg-muted mt-0.5">Break this subject into topics and connect existing flashcards, decks, and reviewers.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-fg-muted absolute left-2.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                            <input
                                v-model="topicSearch"
                                type="search"
                                placeholder="Filter topics..."
                                aria-label="Filter topics"
                                class="input-field pl-8! py-1.5! w-44! text-xs"
                                @input="onTopicSearch"
                            />
                        </div>
                        <button
                            v-if="topicStats.archived_count > 0 || showArchivedTopics"
                            type="button"
                            class="btn-secondary py-1.5! text-xs!"
                            @click="showArchivedTopics = !showArchivedTopics; loadTopics()"
                        >
                            <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                            {{ showArchivedTopics ? 'Hide archived' : `Archived (${topicStats.archived_count})` }}
                        </button>
                        <button type="button" class="btn-primary py-1.5! text-xs!" @click="openCreateTopic()">
                            <Plus class="w-3.5 h-3.5" aria-hidden="true" /> Add topic
                        </button>
                    </div>
                </div>

                <div class="p-5 grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                    <div :class="selectedTopic ? '@min-[50rem]/workspace:col-span-7' : '@min-[50rem]/workspace:col-span-12'">
                        <div v-if="!hasTopics" class="rounded-xl border border-dashed border-line-strong bg-canvas/35 px-5 py-8 text-center">
                            <p class="text-sm font-medium text-fg">{{ topicSearch ? 'No matching topics found' : 'No topics organized yet' }}</p>
                            <p class="text-xs text-fg-muted mt-1 max-w-md mx-auto">
                                {{ topicSearch ? 'Try a different keyword or clear the search filter.' : 'Add top-level modules and subtopics so your flashcards, reviewers, and future mastery tracking stay structured.' }}
                            </p>
                            <button v-if="!topicSearch" type="button" class="btn-secondary py-1.5! text-xs! mt-3" @click="openCreateTopic()">
                                <Plus class="w-3.5 h-3.5" aria-hidden="true" /> Create first topic
                            </button>
                        </div>

                        <TopicTree
                            v-else
                            :nodes="topicsTree"
                            :selected-id="selectedTopic?.id ?? null"
                            @select="selectTopic"
                            @add-child="openCreateTopic"
                            @edit="openEditTopic($event, 'edit')"
                            @link="openEditTopic($event, 'links')"
                            @archive="archiveTarget = $event"
                            @restore="restoreTopic"
                            @delete="deleteTopicTarget = $event"
                        >
                            <template #badge="{ node }">
                                <MasteryBadge v-if="node.mastery && !node.is_archived" :mastery="node.mastery" compact />
                            </template>
                        </TopicTree>
                    </div>

                    <div v-if="selectedTopic" class="@min-[50rem]/workspace:col-span-5">
                        <TopicDetailDrawer
                            :topic="selectedTopic"
                            can-manage-links
                            @close="selectedTopic = null"
                            @manage-links="openEditTopic($event, 'links')"
                        />
                    </div>
                </div>
            </section>

            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-7 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                        <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                            <CheckSquare class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Tasks ({{ subject.tasks.length }})
                        </h2>
                        <router-link to="/tasks" class="text-xs font-medium text-accent hover:underline">Manage</router-link>
                    </div>
                    <div v-if="subject.tasks.length === 0" class="px-5 py-10 text-center text-xs text-fg-muted">No tasks under this subject yet.</div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="task in subject.tasks" :key="task.id">
                            <router-link :to="`/tasks/${task.id}`" class="px-5 py-3 flex items-center justify-between gap-3 hover:bg-subtle/40 transition">
                                <div class="min-w-0">
                                    <div class="text-sm font-medium text-fg truncate" :class="{ 'line-through text-fg-muted': task.status === 'Completed' }">
                                        {{ task.title }}
                                    </div>
                                    <div class="text-[11px] text-fg-muted mt-0.5">
                                        {{ task.task_type }} · {{ formatRelativeDue(task.days_until_due) }} · {{ task.progress }}%
                                    </div>
                                </div>
                                <StatusBadge :label="task.status === 'Completed' ? 'Completed' : task.risk_label" />
                            </router-link>
                        </li>
                    </ul>
                </section>

                <div class="@min-[50rem]/workspace:col-span-5 space-y-5">
                    <section class="panel overflow-hidden">
                        <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                            <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                                <FileText class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Reviewers ({{ subject.reviewers.length }})
                            </h2>
                            <router-link to="/reviewers" class="text-xs font-medium text-accent hover:underline">Open</router-link>
                        </div>
                        <div v-if="subject.reviewers.length === 0" class="px-5 py-8 text-center text-xs text-fg-muted">No reviewers yet.</div>
                        <ul v-else class="divide-y divide-line">
                            <li v-for="rev in subject.reviewers" :key="rev.id" class="px-5 py-3 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-fg truncate">{{ rev.topic }}</div>
                                    <div class="text-[11px] text-fg-muted truncate">{{ rev.title }}</div>
                                </div>
                                <StatusBadge kind="confidence" :value="rev.confidence_level" :label="rev.is_weak ? 'Weak' : 'Confident'" />
                            </li>
                        </ul>
                    </section>

                    <section class="panel overflow-hidden">
                        <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                            <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                                <Clock class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Recent sessions
                            </h2>
                            <router-link :to="`/focus?subject_id=${subject.id}`" class="text-xs font-medium text-accent hover:underline inline-flex items-center gap-1">
                                <Timer class="w-3.5 h-3.5" aria-hidden="true" /> Focus
                            </router-link>
                        </div>
                        <div v-if="subject.study_sessions.length === 0" class="px-5 py-8 text-center text-xs text-fg-muted">No sessions logged yet.</div>
                        <ul v-else class="divide-y divide-line">
                            <li v-for="s in subject.study_sessions.slice(0, 6)" :key="s.id" class="px-5 py-2.5 flex items-center justify-between gap-3 text-xs">
                                <div class="min-w-0">
                                    <div class="font-medium text-fg truncate">{{ s.task?.title || s.reviewer?.title || 'General study' }}</div>
                                    <div class="text-[10px] text-fg-muted">{{ formatDate(s.session_date) }}</div>
                                </div>
                                <span class="font-mono font-semibold text-accent shrink-0">{{ formatMinutes(s.duration_minutes) }}</span>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>

            <TopicFormModal
                :open="topicModalOpen"
                :subject-id="subject.id"
                :subject-name="subject.name"
                :mode="topicModalMode"
                :topic="editingTopic"
                :default-parent-id="defaultParentId"
                :existing-topics="topicsFlat"
                :available-decks="subjectDecks"
                :available-cards="subjectCards"
                :available-reviewers="subject.reviewers || []"
                @close="topicModalOpen = false"
                @saved="handleTopicSaved"
            />

            <ConfirmDialog
                :open="Boolean(archiveTarget)"
                title="Archive topic?"
                :message="archiveTarget ? `Archive '${archiveTarget.name}' (and its active subtopics)? Linked flashcards, reviewers, and historical learning evidence will be preserved.` : ''"
                confirm-label="Archive topic"
                :loading="archivingTopic"
                @cancel="archiveTarget = null"
                @confirm="confirmArchiveTopic"
            />

            <ConfirmDialog
                :open="Boolean(deleteTopicTarget)"
                title="Delete topic?"
                :message="deleteTopicTarget ? `Delete '${deleteTopicTarget.name}'? Topics with recorded learning history cannot be deleted and must be archived instead.` : ''"
                confirm-label="Delete topic"
                :loading="deletingTopic"
                @cancel="deleteTopicTarget = null"
                @confirm="confirmDeleteTopic"
            />
        </template>
    </div>
</template>
