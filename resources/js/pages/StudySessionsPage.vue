<script setup>
import { ref, onMounted, computed } from 'vue';
import { useRoute } from 'vue-router';
import { Clock, Plus, Trash2, AlertCircle, Timer, Star } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatDate, formatMinutes, todayIso } from '@/lib/format';
import ModalDialog from '@/components/ModalDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const route = useRoute();
const app = useAppStore();

const sessions = ref([]);
const balance = ref(null);
const subjects = ref([]);
const tasks = ref([]);
const reviewers = ref([]);
const loading = ref(true);

const modalOpen = ref(false);
const saving = ref(false);
const formError = ref('');
const deleteTarget = ref(null);
const deleting = ref(false);

const form = ref({
    subject_id: route.query.subject_id ? Number(route.query.subject_id) : '',
    task_id: '',
    reviewer_id: '',
    duration_minutes: 45,
    session_date: todayIso(),
    focus_rating: 4,
    notes: '',
});

const subjectTasks = computed(() =>
    tasks.value.filter((t) => Number(t.subject_id) === Number(form.value.subject_id) && t.status !== 'Completed')
);
const subjectReviewers = computed(() =>
    reviewers.value.filter((r) => Number(r.subject_id) === Number(form.value.subject_id))
);
const maxWeekMins = computed(() => {
    if (!balance.value?.per_subject?.length) return 60;
    return Math.max(60, ...balance.value.per_subject.map((s) => s.minutes_this_week));
});

let sessionAuxLoaded = false;

async function ensureSessionOptions() {
    if (sessionAuxLoaded) return;
    const [taskRes, revRes] = await Promise.all([api.get('/tasks'), api.get('/reviewers')]);
    tasks.value = taskRes.data.data;
    reviewers.value = revRes.data.data;
    sessionAuxLoaded = true;
}

function openCreate() {
    formError.value = '';
    form.value = {
        subject_id: route.query.subject_id ? Number(route.query.subject_id) : (subjects.value[0]?.id || ''),
        task_id: '',
        reviewer_id: '',
        duration_minutes: 45,
        session_date: todayIso(),
        focus_rating: 4,
        notes: '',
    };
    modalOpen.value = true;
    void ensureSessionOptions().catch(() => {});
}

const sessionLimit = ref(30);
const sessionMeta = ref({ total: 0, loaded: 0, has_more: false });
const loadingMore = ref(false);

async function fetchAll(silent = false) {
    const cacheKey = `study_sessions_${sessionLimit.value}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        sessions.value = cached.sessions;
        sessionMeta.value = cached.meta || { total: cached.sessions.length, loaded: cached.sessions.length, has_more: false };
        balance.value = cached.balance;
        subjects.value = cached.subjects;
        loading.value = false;
    } else if (!silent || sessions.value.length === 0) {
        loading.value = true;
    }
    try {
        const [sesRes, subData] = await Promise.all([
            api.get('/study-sessions', { params: { limit: sessionLimit.value } }),
            app.fetchSubjects(),
        ]);
        sessions.value = sesRes.data.data;
        sessionMeta.value = sesRes.data.meta || { total: sessions.value.length, loaded: sessions.value.length, has_more: false };
        balance.value = sesRes.data.balance;
        subjects.value = subData;
        app.setCached(cacheKey, {
            sessions: sessions.value,
            meta: sessionMeta.value,
            balance: balance.value,
            subjects: subjects.value,
        });
    } catch {
        if (!cached && !silent) app.toast('Failed to load study sessions.', 'error');
    } finally {
        loading.value = false;
        loadingMore.value = false;
    }
}

async function loadMoreSessions() {
    if (loadingMore.value || !sessionMeta.value.has_more) return;
    loadingMore.value = true;
    sessionLimit.value += 30;
    await fetchAll(true);
}

async function save() {
    saving.value = true;
    formError.value = '';
    try {
        await api.post('/study-sessions', {
            ...form.value,
            task_id: form.value.task_id || null,
            reviewer_id: form.value.reviewer_id || null,
        });
        app.toast('Study session logged.');
        modalOpen.value = false;
        await fetchAll();
    } catch (e) {
        formError.value = extractErrorMessage(e, 'Could not save session.');
    } finally {
        saving.value = false;
    }
}

async function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    try {
        await api.delete(`/study-sessions/${deleteTarget.value.id}`);
        app.toast('Session deleted.');
        deleteTarget.value = null;
        await fetchAll();
    } catch {
        app.toast('Could not delete session.', 'error');
    } finally {
        deleting.value = false;
    }
}

onMounted(() => fetchAll(false));
useSyncRefresh(['sessions', 'subjects', 'tasks'], () => fetchAll(true));
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div>
                <h1 class="page-title text-fg">Study sessions</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Review logged focus time and spot subjects missing weekly study.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <router-link to="/focus" class="btn-secondary">
                    <Timer class="w-4 h-4 text-accent" aria-hidden="true" />
                    Focus timer
                </router-link>
                <button v-if="!loading && subjects.length > 0" type="button" class="btn-primary" @click="openCreate">
                    <Plus class="w-4 h-4" aria-hidden="true" />
                    Log session
                </button>
            </div>
        </div>

        <LoadingSkeleton v-if="loading" layout="list" label="Loading study sessions…" :rows="2" />

        <template v-else-if="balance">
            <div v-if="balance.insights?.length" class="space-y-2">
                <div v-for="(msg, i) in balance.insights" :key="i" class="rounded-[10px] tone-warn px-4 py-3 flex items-start gap-2.5 text-xs sm:text-sm">
                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                    <span>{{ msg }}</span>
                </div>
            </div>

            <div class="panel px-5 py-4 grid grid-cols-2 lg:grid-cols-4 gap-4 divide-y lg:divide-y-0 lg:divide-x divide-line">
                <div class="lg:pr-5">
                    <div class="text-xs text-fg-muted">This week</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ balance.weekly_hours }}h</div>
                    <div class="text-[11px] text-fg-muted">Goal {{ balance.weekly_goal_hours }}h</div>
                </div>
                <div class="pt-3 lg:pt-0 lg:px-5">
                    <div class="text-xs text-fg-muted">Daily average</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ formatMinutes(balance.avg_daily_minutes) }}</div>
                    <div class="text-[11px] text-fg-muted">Elapsed days</div>
                </div>
                <div class="pt-3 lg:pt-0 lg:px-5">
                    <div class="text-xs text-fg-muted">Most studied</div>
                    <div class="font-display text-xl font-bold text-accent mt-1 truncate">{{ balance.most_studied ? balance.most_studied.code : '—' }}</div>
                    <div class="text-[11px] text-fg-muted">{{ balance.most_studied ? `${balance.most_studied.hours_this_week}h this week` : 'No sessions yet' }}</div>
                </div>
                <div class="pt-3 lg:pt-0 lg:pl-5">
                    <div class="text-xs text-fg-muted">All-time logged</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ balance.total_hours }}h</div>
                    <div class="text-[11px] text-fg-muted">{{ sessions.length }} sessions</div>
                </div>
            </div>

            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-5 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg mb-4">Weekly balance by subject</h2>
                    <div v-if="!balance.per_subject.length" class="text-xs text-fg-muted py-6 text-center">Add subjects to see balance.</div>
                    <div v-else class="space-y-4">
                        <div v-for="s in balance.per_subject" :key="s.id">
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <span class="font-medium text-fg flex items-center gap-2 truncate">
                                    <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: s.color }" aria-hidden="true" />
                                    <span class="truncate">{{ s.code }} — {{ s.name }}</span>
                                </span>
                                <span class="font-mono font-semibold shrink-0 ml-2" :class="s.minutes_this_week === 0 ? 'text-[var(--tone-danger-fg)]' : 'text-fg'">
                                    {{ s.minutes_this_week === 0 ? '0m' : formatMinutes(s.minutes_this_week) }}
                                </span>
                            </div>
                            <div class="h-1.5 rounded-full bg-muted overflow-hidden">
                                <div class="h-full rounded-full" :style="{ width: `${(s.minutes_this_week / maxWeekMins) * 100}%`, backgroundColor: s.color }" />
                            </div>
                        </div>
                    </div>
                </section>

                <section class="@min-[50rem]/workspace:col-span-7 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line">
                        <h2 class="font-display text-base font-semibold text-fg">History</h2>
                    </div>
                    <EmptyState v-if="sessions.length === 0" :icon="Clock" title="No study sessions yet" description="Start Focus Mode or log completed time manually." class="border-0! shadow-none!" />
                    <ul v-else class="divide-y divide-line">
                        <li v-for="s in sessions" :key="s.id" class="px-5 py-3 flex items-start justify-between gap-4 hover:bg-subtle/40 transition">
                            <div class="min-w-0 flex items-start gap-3">
                                <span class="w-1.5 h-9 rounded-full shrink-0 mt-0.5" :style="{ backgroundColor: s.subject?.color || 'var(--brand-accent)' }" aria-hidden="true" />
                                <div class="min-w-0">
                                    <div class="text-sm font-medium text-fg truncate">{{ s.task?.title || s.reviewer?.topic || s.subject?.name }}</div>
                                    <div class="text-[11px] text-fg-muted flex flex-wrap items-center gap-x-2.5 gap-y-0.5 mt-0.5">
                                        <span class="font-mono text-fg-secondary">{{ s.subject?.code }}</span>
                                        <span>{{ formatDate(s.session_date) }}</span>
                                        <span v-if="s.focus_rating" class="inline-flex items-center gap-0.5 text-[var(--tone-warn-fg)] font-medium">
                                            <Star class="w-3 h-3 fill-current" aria-hidden="true" /> {{ s.focus_rating }}/5
                                        </span>
                                    </div>
                                    <p v-if="s.notes" class="text-xs text-fg-secondary mt-1">{{ s.notes }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="font-mono text-sm font-semibold text-fg">{{ formatMinutes(s.duration_minutes) }}</span>
                                <button type="button" @click="deleteTarget = s" class="p-1.5 rounded-lg text-fg-muted hover:text-red-500 hover:bg-subtle" aria-label="Delete study session">
                                    <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </li>
                    </ul>
                    <div v-if="sessionMeta.has_more" class="px-5 py-3 border-t border-line bg-canvas/40 flex items-center justify-between gap-3">
                        <span class="text-xs text-fg-muted">Showing {{ sessions.length }} of {{ sessionMeta.total }} sessions</span>
                        <button type="button" class="btn-secondary py-1.5! text-xs!" :disabled="loadingMore" @click="loadMoreSessions">
                            {{ loadingMore ? 'Loading...' : `Load more (${sessionMeta.total - sessions.length} remaining)` }}
                        </button>
                    </div>
                </section>
            </div>
        </template>

        <ModalDialog :open="modalOpen" title="Log study session" @close="modalOpen = false">
            <div v-if="formError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ formError }}</div>
            <form id="session-form" @submit.prevent="save" class="space-y-4">
                <div>
                    <label for="ses-subject" class="block text-xs font-medium text-fg-secondary mb-1.5">Subject</label>
                    <select id="ses-subject" v-model="form.subject_id" required class="input-field" @change="form.task_id = ''; form.reviewer_id = ''">
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="ses-task" class="block text-xs font-medium text-fg-secondary mb-1.5">Task (optional)</label>
                        <select id="ses-task" v-model="form.task_id" class="input-field">
                            <option value="">None</option>
                            <option v-for="t in subjectTasks" :key="t.id" :value="t.id">{{ t.title }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="ses-rev" class="block text-xs font-medium text-fg-secondary mb-1.5">Reviewer (optional)</label>
                        <select id="ses-rev" v-model="form.reviewer_id" class="input-field">
                            <option value="">None</option>
                            <option v-for="r in subjectReviewers" :key="r.id" :value="r.id">{{ r.topic }}</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="ses-dur" class="block text-xs font-medium text-fg-secondary mb-1.5">Minutes</label>
                        <input id="ses-dur" v-model.number="form.duration_minutes" type="number" min="1" max="720" required class="input-field" />
                    </div>
                    <div>
                        <label for="ses-date" class="block text-xs font-medium text-fg-secondary mb-1.5">Date</label>
                        <input id="ses-date" v-model="form.session_date" type="date" :max="todayIso()" required class="input-field" />
                    </div>
                    <div>
                        <label for="ses-rating" class="block text-xs font-medium text-fg-secondary mb-1.5">Focus</label>
                        <select id="ses-rating" v-model.number="form.focus_rating" class="input-field">
                            <option :value="5">5 — Deep focus</option>
                            <option :value="4">4 — Good</option>
                            <option :value="3">3 — Moderate</option>
                            <option :value="2">2 — Distracted</option>
                            <option :value="1">1 — Rough</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label for="ses-notes" class="block text-xs font-medium text-fg-secondary mb-1.5">Notes (optional)</label>
                    <textarea id="ses-notes" v-model="form.notes" rows="2" class="input-field" />
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn-secondary" @click="modalOpen = false">Cancel</button>
                <button type="submit" form="session-form" :disabled="saving" class="btn-primary">{{ saving ? 'Saving...' : 'Save session' }}</button>
            </template>
        </ModalDialog>

        <ConfirmDialog
            :open="Boolean(deleteTarget)"
            title="Delete study session"
            message="Remove this study session from your history and analytics?"
            :loading="deleting"
            @cancel="deleteTarget = null"
            @confirm="confirmDelete"
        />
    </div>
</template>
