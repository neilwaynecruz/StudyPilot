<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import {
    FileText,
    Plus,
    Search,
    AlertTriangle,
    CheckCircle2,
    Pencil,
    Trash2,
    Paperclip,
    Timer,
    Download,
} from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { CONFIDENCE_OPTIONS, formatTimeAgo } from '@/lib/format';
import ModalDialog from '@/components/ModalDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import TopicSelector from '@/components/TopicSelector.vue';

const route = useRoute();
const app = useAppStore();

const reviewers = ref([]);
const weakTopics = ref([]);
const subjects = ref([]);
const allTopics = ref([]);
const loading = ref(true);

const filters = ref({
    search: '',
    subject_id: '',
    topic_id: route.query.topic_id ? String(route.query.topic_id) : '',
    confidence_level: '',
    weak: route.query.weak === '1',
});

const modalOpen = ref(false);
const saving = ref(false);
const editingId = ref(null);
const formError = ref('');
const deleteTarget = ref(null);
const deleting = ref(false);

const form = ref(emptyForm());
const selectedFile = ref(null);

function emptyForm() {
    return {
        subject_id: subjects.value[0]?.id || '',
        title: '',
        topic: '',
        content: '',
        tags_text: '',
        confidence_level: 'little',
        topic_ids: [],
    };
}

const formTopics = computed(() =>
    allTopics.value.filter((t) => Number(t.subject_id) === Number(form.value.subject_id)),
);

const filterTopics = computed(() => {
    if (!filters.value.subject_id) return allTopics.value;
    return allTopics.value.filter((t) => Number(t.subject_id) === Number(filters.value.subject_id));
});

function openCreate() {
    editingId.value = null;
    selectedFile.value = null;
    formError.value = '';
    form.value = emptyForm();
    modalOpen.value = true;
}

function openEdit(r) {
    editingId.value = r.id;
    selectedFile.value = null;
    formError.value = '';
    form.value = {
        subject_id: r.subject_id,
        title: r.title,
        topic: r.topic,
        content: r.content || '',
        tags_text: (r.tags || []).join(', '),
        confidence_level: r.confidence_level,
        topic_ids: (r.topics || []).map((t) => t.id),
    };
    modalOpen.value = true;
}

function onFileChange(e) {
    selectedFile.value = e.target.files?.[0] || null;
}

async function fetchReviewers(silent = false) {
    const params = {};
    if (filters.value.search) params.search = filters.value.search;
    if (filters.value.subject_id) params.subject_id = filters.value.subject_id;
    if (filters.value.topic_id) params.topic_id = filters.value.topic_id;
    if (filters.value.confidence_level) params.confidence_level = filters.value.confidence_level;
    if (filters.value.weak) params.weak = 1;
    const cacheKey = `reviewers_${JSON.stringify(params)}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        reviewers.value = cached.reviewers;
        weakTopics.value = cached.weakTopics;
        loading.value = false;
    } else if (!silent || reviewers.value.length === 0) {
        loading.value = true;
    }
    try {
        const { data } = await api.get('/reviewers', { params });
        reviewers.value = data.data;
        weakTopics.value = data.weak_topics;
        app.setCached(cacheKey, { reviewers: reviewers.value, weakTopics: weakTopics.value });
    } catch {
        if (!silent) app.toast('Failed to load reviewers.', 'error');
    } finally {
        loading.value = false;
    }
}

async function save() {
    saving.value = true;
    formError.value = '';
    try {
        const fd = new FormData();
        fd.append('subject_id', String(form.value.subject_id));
        fd.append('title', form.value.title);
        fd.append('topic', form.value.topic);
        fd.append('content', form.value.content || '');
        fd.append('confidence_level', form.value.confidence_level);
        const tags = form.value.tags_text.split(',').map((t) => t.trim()).filter(Boolean);
        fd.append('tags', JSON.stringify(tags));
        fd.append('topic_ids', JSON.stringify(form.value.topic_ids || []));
        if (selectedFile.value) fd.append('attachment', selectedFile.value);

        if (editingId.value) {
            fd.append('_method', 'PUT');
            await api.post(`/reviewers/${editingId.value}`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
            app.toast('Reviewer updated.');
        } else {
            await api.post('/reviewers', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
            app.toast('Reviewer added.');
        }
        modalOpen.value = false;
        await fetchReviewers();
    } catch (e) {
        formError.value = extractErrorMessage(e, 'Could not save reviewer.');
    } finally {
        saving.value = false;
    }
}

async function markReviewed(r) {
    try {
        await api.post(`/reviewers/${r.id}/mark-reviewed`);
        app.toast(`Marked "${r.topic}" as reviewed.`);
        await fetchReviewers();
    } catch {
        app.toast('Could not update reviewer.', 'error');
    }
}

async function downloadAttachment(r) {
    try {
        const res = await api.get(`/reviewers/${r.id}/attachment`, { responseType: 'blob' });
        const url = window.URL.createObjectURL(res.data);
        const a = document.createElement('a');
        a.href = url;
        a.download = r.attachment_name || 'attachment';
        a.click();
        window.URL.revokeObjectURL(url);
    } catch {
        app.toast('Could not download attachment.', 'error');
    }
}

async function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    try {
        await api.delete(`/reviewers/${deleteTarget.value.id}`);
        app.toast('Reviewer deleted.');
        deleteTarget.value = null;
        await fetchReviewers();
    } catch {
        app.toast('Could not delete reviewer.', 'error');
    } finally {
        deleting.value = false;
    }
}

let timer;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(fetchReviewers, 180);
}, { deep: true });

onMounted(async () => {
    try {
        const [subs, topRes] = await Promise.all([
            app.fetchSubjects(),
            api.get('/topics'),
        ]);
        subjects.value = subs;
        allTopics.value = topRes.data.data || [];
    } catch {
        // silent
    }
    await fetchReviewers(true);
});

useSyncRefresh(['reviewers', 'subjects', 'learning'], async () => {
    try {
        const [subs, topRes] = await Promise.all([
            app.fetchSubjects(),
            api.get('/topics'),
        ]);
        subjects.value = subs;
        allTopics.value = topRes.data.data || [];
    } catch {
        // silent
    }
    await fetchReviewers(true);
});
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div>
                <h1 class="page-title text-fg">Reviewers</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Organize notes by topic and mark how well you understand each one.</p>
            </div>
            <button type="button" class="btn-primary self-start sm:self-auto" :disabled="subjects.length === 0" @click="openCreate">
                <Plus class="w-4 h-4" aria-hidden="true" />
                Add reviewer
            </button>
        </div>

        <!-- Weak topics strip -->
        <section v-if="weakTopics.length > 0" class="rounded-[12px] tone-review p-4 sm:p-5">
            <div class="flex items-start gap-2.5 mb-3">
                <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                <div>
                    <h2 class="font-display font-semibold text-sm">Topics to practice ({{ weakTopics.length }})</h2>
                    <p class="text-xs opacity-85 mt-0.5">Based on your self-reported rating — click any topic to start a focused review.</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <router-link
                    v-for="wt in weakTopics"
                    :key="wt.id"
                    :to="`/focus?reviewer_id=${wt.id}`"
                    class="inline-flex items-center gap-2 rounded-lg bg-surface border border-line hover:border-line-strong px-3 py-1.5 text-xs font-medium text-fg transition"
                >
                    <span class="w-2 h-2 rounded-full" :style="{ backgroundColor: wt.subject?.color || '#6D4AA6' }" aria-hidden="true" />
                    <span>{{ wt.topic }}</span>
                    <span class="font-mono text-[10px] text-fg-muted">{{ wt.subject?.code }}</span>
                </router-link>
            </div>
        </section>

        <div class="panel p-3.5 fluid-grid [--grid-min:11.5rem] items-center">
            <div class="relative min-w-0">
                <Search class="w-4 h-4 text-fg-muted absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" />
                <input v-model="filters.search" type="search" aria-label="Search reviewers" placeholder="Search notes..." class="input-field pl-9!" />
            </div>
            <select v-model="filters.subject_id" aria-label="Filter by subject" class="input-field min-w-0 truncate">
                <option value="">All subjects</option>
                <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
            </select>
            <select v-model="filters.topic_id" aria-label="Filter by topic" class="input-field min-w-0 truncate">
                <option value="">All topics</option>
                <option v-for="t in filterTopics" :key="t.id" :value="String(t.id)">{{ t.subject?.code ? `${t.subject.code} · ` : '' }}{{ t.name }}</option>
            </select>
            <select v-model="filters.confidence_level" aria-label="Filter by confidence" class="input-field min-w-0 truncate">
                <option value="">All confidence levels</option>
                <option v-for="opt in CONFIDENCE_OPTIONS" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
            </select>
            <label class="inline-flex items-center gap-2 text-sm text-fg-secondary cursor-pointer px-1">
                <input v-model="filters.weak" type="checkbox" class="rounded accent-[var(--brand-accent)] w-4 h-4" />
                Weak topics only
            </label>
        </div>

        <LoadingSkeleton v-if="loading" layout="list" label="Loading study notes…" :rows="2" />

        <EmptyState
            v-else-if="reviewers.length === 0"
            :icon="FileText"
            title="No study notes yet"
            description="Save topic summaries and set your confidence level to track exam readiness."
        >
            <template #action v-if="subjects.length > 0">
                <button type="button" class="btn-primary" @click="openCreate"><Plus class="w-4 h-4" aria-hidden="true" /> Add reviewer</button>
            </template>
        </EmptyState>

        <div v-else class="fluid-grid [--grid-min:22rem]">
            <article v-for="r in reviewers" :key="r.id" class="panel-interactive p-5 flex flex-col">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                            <span v-if="r.subject" class="inline-flex items-center gap-1.5 font-mono text-[11px] text-fg-secondary">
                                <span class="w-2 h-2 rounded-full" :style="{ backgroundColor: r.subject.color }" aria-hidden="true" />
                                {{ r.subject.code }}
                            </span>
                            <StatusBadge kind="confidence" :value="r.confidence_level" :label="r.confidence_label" />
                        </div>
                        <h3 class="font-display font-semibold text-base text-fg">{{ r.topic }}</h3>
                        <div class="text-xs text-fg-muted">{{ r.title }}</div>
                    </div>
                    <div class="flex items-center gap-0.5 shrink-0">
                        <button type="button" @click="openEdit(r)" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle" :aria-label="`Edit ${r.topic}`">
                            <Pencil class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button type="button" @click="deleteTarget = r" class="p-1.5 rounded-lg text-fg-muted hover:text-red-500 hover:bg-subtle" :aria-label="`Delete ${r.topic}`">
                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <p v-if="r.content" class="mt-3 text-xs text-fg-secondary bg-canvas border border-line rounded-lg px-3 py-2.5 whitespace-pre-line max-h-26 overflow-y-auto leading-relaxed font-mono">
                    {{ r.content }}
                </p>

                <div v-if="r.topics?.length || r.tags?.length" class="flex flex-wrap gap-1.5 mt-3">
                    <span v-for="t in r.topics || []" :key="`topic-${t.id}`" class="text-[10.5px] tone-info px-2 py-0.5 rounded-md font-medium">
                        {{ t.name }}
                    </span>
                    <span v-for="tag in r.tags || []" :key="tag" class="font-mono text-[10.5px] bg-subtle text-fg-secondary px-2 py-0.5 rounded-md">
                        #{{ tag }}
                    </span>
                </div>

                <div class="mt-auto pt-3.5 border-t border-line flex flex-wrap items-center justify-between gap-2 text-xs mt-4">
                    <div class="flex items-center gap-3 text-fg-muted min-w-0">
                        <span class="truncate">Reviewed: <strong class="text-fg font-medium">{{ formatTimeAgo(r.last_reviewed_at) }}</strong></span>
                        <button v-if="r.has_attachment" type="button" @click="downloadAttachment(r)" class="inline-flex items-center gap-1 text-accent font-medium hover:underline truncate">
                            <Download class="w-3.5 h-3.5 shrink-0" aria-hidden="true" /> {{ r.attachment_name }}
                        </button>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="markReviewed(r)" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-accent-soft text-accent font-medium hover:opacity-90 transition">
                            <CheckCircle2 class="w-3.5 h-3.5" aria-hidden="true" /> Mark reviewed
                        </button>
                        <router-link :to="`/flashcards?create_from_reviewer=${r.id}`" class="inline-flex items-center gap-1 px-2 py-1 rounded-md border border-line text-fg-secondary hover:text-fg hover:bg-subtle transition" :aria-label="`Create flashcard from ${r.topic}`">
                            + Card
                        </router-link>
                        <router-link :to="`/focus?reviewer_id=${r.id}`" class="p-1.5 rounded-md border border-line text-fg-secondary hover:text-accent hover:bg-subtle" :aria-label="`Study ${r.topic} in Focus Mode`">
                            <Timer class="w-3.5 h-3.5" aria-hidden="true" />
                        </router-link>
                    </div>
                </div>
            </article>
        </div>

        <ModalDialog :open="modalOpen" :title="editingId ? 'Edit reviewer' : 'New reviewer'" max-width="max-w-xl" @close="modalOpen = false">
            <div v-if="formError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ formError }}</div>
            <form id="reviewer-form" @submit.prevent="save" class="space-y-4">
                <div class="fluid-grid [--grid-min:11rem]">
                    <div>
                        <label for="rev-subject" class="block text-xs font-medium text-fg-secondary mb-1.5">Subject</label>
                        <select id="rev-subject" v-model="form.subject_id" required class="input-field">
                            <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="rev-conf" class="block text-xs font-medium text-fg-secondary mb-1.5">How well do you understand this topic?</label>
                        <select id="rev-conf" v-model="form.confidence_level" required class="input-field">
                            <option v-for="opt in CONFIDENCE_OPTIONS" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                    </div>
                </div>
                <div class="fluid-grid [--grid-min:11rem]">
                    <div>
                        <label for="rev-title" class="block text-xs font-medium text-fg-secondary mb-1.5">Title</label>
                        <input id="rev-title" v-model="form.title" type="text" required placeholder="Midterm summary" class="input-field" />
                    </div>
                    <div>
                        <label for="rev-topic" class="block text-xs font-medium text-fg-secondary mb-1.5">Topic</label>
                        <input id="rev-topic" v-model="form.topic" type="text" required placeholder="VLSM & Subnetting" class="input-field" />
                    </div>
                </div>
                <div>
                    <label for="rev-content" class="block text-xs font-medium text-fg-secondary mb-1.5">Notes</label>
                    <textarea id="rev-content" v-model="form.content" rows="5" class="input-field font-mono text-xs" />
                </div>
                <div class="fluid-grid [--grid-min:11rem]">
                    <div>
                        <label for="rev-tags" class="block text-xs font-medium text-fg-secondary mb-1.5">Tags (comma-separated)</label>
                        <input id="rev-tags" v-model="form.tags_text" type="text" placeholder="subnetting, quiz" class="input-field" />
                    </div>
                    <div>
                        <span class="block text-xs font-medium text-fg-secondary mb-1.5">Attachment (optional)</span>
                        <label class="flex items-center gap-2 input-field cursor-pointer text-xs text-fg-muted truncate">
                            <Paperclip class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span class="truncate">{{ selectedFile ? selectedFile.name : 'PDF, DOC, PPT, PNG, TXT' }}</span>
                            <input type="file" class="hidden" accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.md,.png,.jpg,.jpeg" @change="onFileChange" />
                        </label>
                    </div>
                </div>
                <TopicSelector
                    v-model="form.topic_ids"
                    :topics="formTopics"
                    label="Structured subject topics (optional)"
                    empty-text="Add topics inside Subject details to link this reviewer."
                />
            </form>
            <template #footer>
                <button type="button" class="btn-secondary" @click="modalOpen = false">Cancel</button>
                <button type="submit" form="reviewer-form" :disabled="saving" class="btn-primary">{{ saving ? 'Saving...' : editingId ? 'Save changes' : 'Add reviewer' }}</button>
            </template>
        </ModalDialog>

        <ConfirmDialog
            :open="Boolean(deleteTarget)"
            title="Delete reviewer"
            :message="deleteTarget ? `Delete '${deleteTarget.topic}'? This cannot be undone.` : ''"
            :loading="deleting"
            @cancel="deleteTarget = null"
            @confirm="confirmDelete"
        />
    </div>
</template>
