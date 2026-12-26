<script setup>
import { ref, computed, onMounted } from 'vue';
import {
    Play,
    AlertCircle,
    RefreshCw,
    Lock,
    Unlock,
    CheckCircle2,
    XCircle,
    Plus,
    CalendarClock,
    Sparkles,
    Trash2,
} from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatClockRange, forecastLabel, formatDate, formatMinutes, formatRelativeDue, todayIso } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const app = useAppStore();

const days = ref(7);
const forecast = ref(null);
const blocks = ref([]);
const loadData = ref(null);
const subjects = ref([]);
const tasks = ref([]);
const topicPriorities = ref([]);
const loading = ref(true);

const preview = ref(null);
const previewOpen = ref(false);
const previewLoading = ref(false);
const accepting = ref(false);
const isReschedule = ref(false);

const addModalOpen = ref(false);
const savingBlock = ref(false);
const blockError = ref('');
const blockForm = ref({
    subject_id: '',
    task_id: '',
    date: todayIso(),
    time: '19:00',
    planned_minutes: 45,
    reason: '',
});

const subjectTasks = computed(() =>
    tasks.value.filter((t) => Number(t.subject_id) === Number(blockForm.value.subject_id) && t.status !== 'Completed')
);

const groupedBlocks = computed(() => {
    const map = {};
    for (const b of blocks.value) {
        if (b.status === 'cancelled') continue;
        if (!map[b.date]) map[b.date] = [];
        map[b.date].push(b);
    }
    return Object.entries(map).sort(([a], [b]) => a.localeCompare(b));
});

const forecastTone = computed(() => {
    const c = forecast.value?.classification;
    if (c === 'Overloaded') return 'tone-danger';
    if (c === 'Limited Flexibility') return 'tone-warn';
    if (c === 'No Available Capacity' || c === 'Insufficient Estimates') return 'tone-neutral';
    return 'tone-safe';
});


let plannerRequest = 0;
async function fetchAll(silent = false) {
    const request = ++plannerRequest;
    const selectedDays = days.value;
    const cacheKey = `study_plan_${selectedDays}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        forecast.value = cached.forecast;
        blocks.value = cached.blocks;
        loadData.value = cached.loadData;
        subjects.value = cached.subjects;
        tasks.value = cached.tasks;
        topicPriorities.value = cached.topicPriorities;
        loading.value = false;
    } else if (!silent || !forecast.value) {
        loading.value = true;
    }
    try {
        const end = new Date(todayIso() + 'T12:00:00');
        end.setDate(end.getDate() + selectedDays - 1);
        const endIso = `${end.getFullYear()}-${String(end.getMonth() + 1).padStart(2, '0')}-${String(end.getDate()).padStart(2, '0')}`;

        const [fcRes, blRes, ldRes, subData, tRes, gRes] = await Promise.all([
            api.get('/planner/forecast', { params: { days: selectedDays } }),
            api.get('/study-blocks', { params: { start: todayIso(), end: endIso } }),
            api.get('/study-load'),
            app.fetchSubjects(),
            api.get('/tasks'),
            api.get('/learning-intelligence/gaps').catch(() => ({ data: { data: { gaps: [] } } })),
        ]);
        if (request !== plannerRequest) return;
        forecast.value = fcRes.data;
        blocks.value = blRes.data.data;
        loadData.value = ldRes.data;
        subjects.value = subData;
        tasks.value = tRes.data.data;
        topicPriorities.value = (gRes.data?.data?.gaps || []).slice(0, 3);
        app.setCached(cacheKey, {
            forecast: forecast.value,
            blocks: blocks.value,
            loadData: loadData.value,
            subjects: subjects.value,
            tasks: tasks.value,
            topicPriorities: topicPriorities.value,
        });
    } catch {
        if (request === plannerRequest && !cached) app.toast('Your plan couldn’t load. Try again.', 'error');
    } finally {
        if (request === plannerRequest) loading.value = false;
    }
}

async function generatePreview(reschedule = false) {
    if (previewLoading.value) return;
    previewLoading.value = true;
    isReschedule.value = reschedule;
    try {
        const { data } = reschedule
            ? await api.post('/planner/reschedule/preview', { days: days.value })
            : await api.post('/planner/preview', { days: days.value, replace_unlocked: true });
        preview.value = data;
        previewOpen.value = true;
    } catch (e) {
        app.toast(extractErrorMessage(e, 'We couldn’t create a plan preview. Try again.'), 'error');
    } finally {
        previewLoading.value = false;
    }
}

async function acceptPlan() {
    if (!preview.value || accepting.value) return;
    accepting.value = true;
    try {
        const url = isReschedule.value ? '/planner/reschedule/accept' : '/planner/accept';
        const { data } = await api.post(url, {
            days: days.value,
            replace_unlocked: true,
            fingerprint: preview.value.fingerprint,
        });
        app.toast(data.message);
        previewOpen.value = false;
        preview.value = null;
        void app.fetchMilestones().catch(() => {});
        await fetchAll();
    } catch (e) {
        if (e.response?.status === 409) {
            previewOpen.value = false;
            preview.value = null;
            app.toast('Your plan needs updating. Create a fresh preview to include your latest changes.', 'error');
        } else {
            app.toast(extractErrorMessage(e, 'We couldn’t confirm the save. Check your study plan before retrying.'), 'error');
        }
    } finally {
        accepting.value = false;
    }
}

async function toggleLock(b) {
    try {
        const { data } = await api.post(`/study-blocks/${b.id}/lock`);
        b.is_locked = data.data.is_locked;
        app.toast(data.message);
    } catch {
        app.toast('Could not update lock.', 'error');
    }
}

async function setBlockStatus(b, status) {
    try {
        const { data } = await api.post(`/study-blocks/${b.id}/status`, { status });
        app.toast(data.message);
        await fetchAll();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not update block status.'), 'error');
    }
}

async function deleteBlock(b) {
    try {
        await api.delete(`/study-blocks/${b.id}`);
        app.toast('Block removed.');
        await fetchAll();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not delete block.'), 'error');
    }
}

function openAddBlock() {
    blockError.value = '';
    blockForm.value = {
        subject_id: subjects.value[0]?.id || '',
        task_id: '',
        date: todayIso(),
        time: '19:00',
        planned_minutes: 45,
        reason: '',
    };
    addModalOpen.value = true;
}

async function saveManualBlock() {
    savingBlock.value = true;
    blockError.value = '';
    try {
        await api.post('/study-blocks', {
            subject_id: blockForm.value.subject_id,
            task_id: blockForm.value.task_id || null,
            scheduled_start: `${blockForm.value.date} ${blockForm.value.time}:00`,
            planned_minutes: blockForm.value.planned_minutes,
            reason: blockForm.value.reason || null,
            is_locked: true,
        });
        app.toast('Study block scheduled.');
        addModalOpen.value = false;
        await fetchAll();
    } catch (e) {
        blockError.value = extractErrorMessage(e, 'Could not save study block.');
    } finally {
        savingBlock.value = false;
    }
}

function focusLink(b) {
    const params = new URLSearchParams({
        study_block_id: String(b.id),
        minutes: String(b.planned_minutes),
    });
    if (b.task_id) params.set('task_id', String(b.task_id));
    if (b.reviewer_id) params.set('reviewer_id', String(b.reviewer_id));
    if (b.recovery_plan_id || b.block_type === 'recovery') params.set('recovery', '1');
    return `/focus?${params.toString()}`;
}

onMounted(() => fetchAll(false));
useSyncRefresh(['planner', 'tasks', 'subjects', 'learning', 'sessions'], () => fetchAll(true));
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div class="min-w-0 flex-1 basis-64">
                <h1 class="page-title text-fg">Study plan</h1>
                <p class="text-sm text-fg-secondary mt-0.5">See how much study time you need and plan around the time you have.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                <select v-model.number="days" @change="fetchAll" aria-label="Days to plan" class="input-field w-auto! py-2! text-xs font-medium shrink-0">
                    <option :value="7">Next 7 days</option>
                    <option :value="14">Next 14 days</option>
                </select>
                <router-link to="/recovery" class="btn-secondary py-2! text-xs! whitespace-nowrap shrink-0">
                    Recovery
                </router-link>
                <router-link to="/scenarios" class="btn-secondary py-2! text-xs! whitespace-nowrap shrink-0">
                    What if?
                </router-link>
                <button type="button" class="btn-secondary py-2! text-xs! whitespace-nowrap shrink-0" :disabled="subjects.length === 0" @click="openAddBlock">
                    <Plus class="w-3.5 h-3.5" aria-hidden="true" /> Add block
                </button>
                <button type="button" class="btn-secondary py-2! text-xs! whitespace-nowrap shrink-0" :disabled="previewLoading" @click="generatePreview(true)">
                    <RefreshCw class="w-3.5 h-3.5" aria-hidden="true" /> Adjust schedule
                </button>
                <button type="button" class="btn-primary py-2! text-xs! whitespace-nowrap shrink-0" :disabled="previewLoading" @click="generatePreview(false)">
                    <Sparkles class="w-3.5 h-3.5" aria-hidden="true" /> {{ previewLoading ? 'Planning…' : 'Create my study plan' }}
                </button>
            </div>
        </div>

        <p v-if="previewLoading" role="status" class="rounded-lg border tone-info px-4 py-3 text-sm">
            {{ isReschedule ? 'Checking what can move in your schedule…' : 'Finding study times that fit your week…' }}
        </p>
        <LoadingSkeleton v-if="loading && !forecast" label="Loading your study plan…" />
        <button v-else-if="!forecast" type="button" class="btn-secondary" @click="fetchAll">Reload study plan</button>

        <template v-else-if="forecast && loadData">
            <!-- Onboarding prompt when availability is empty -->
            <div v-if="!forecast.has_availability_configured" class="panel p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start gap-3">
                    <CalendarClock class="w-5 h-5 text-accent shrink-0 mt-0.5" aria-hidden="true" />
                    <div>
                        <h2 class="font-display text-sm font-semibold text-fg">Set your usual study hours</h2>
                        <p class="text-xs text-fg-secondary mt-0.5">StudyPilot never guesses free time. Add when you can study so forecasts and schedules stay realistic.</p>
                    </div>
                </div>
                <router-link to="/settings#availability" class="btn-primary shrink-0 text-xs!">Set availability</router-link>
            </div>

            <!-- Topic Review Priorities (Phase 11E) -->
            <section v-if="topicPriorities.length" class="panel px-5 py-4 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-display text-sm font-semibold text-fg">Topic review priorities</h2>
                    <router-link to="/learning-intelligence" class="text-xs font-medium text-accent hover:underline">View all topics</router-link>
                </div>
                <div class="fluid-grid [--grid-min:14rem]">
                    <div
                        v-for="tp in topicPriorities"
                        :key="tp.topic_id"
                        class="rounded-xl border border-line bg-canvas/55 px-3.5 py-2.5 flex items-center justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-fg truncate">{{ tp.topic_name }}</div>
                            <div class="text-[11px] text-fg-muted truncate">{{ tp.subject?.code }} · {{ tp.classification_label }}</div>
                        </div>
                        <router-link :to="tp.action_url" class="text-xs font-medium text-accent hover:underline shrink-0">
                            Practice
                        </router-link>
                    </div>
                </div>
            </section>

            <!-- Workload Forecast Summary -->
            <section class="panel p-5 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="font-display text-base font-semibold text-fg">Upcoming workload</h2>
                        <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold" :class="forecastTone">
                            {{ forecastLabel(forecast.classification) }}
                        </span>
                    </div>
                    <router-link to="/settings#availability" class="text-xs font-medium text-accent hover:underline">Edit availability & preferences</router-link>
                </div>

                <div class="fluid-grid [--grid-min:8rem] pt-1 border-t border-line">
                    <div>
                        <div class="text-xs text-fg-muted">Time you set aside</div>
                        <div class="font-display text-xl font-bold text-fg mt-0.5">{{ formatMinutes(forecast.gross_available_minutes) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Time left after breaks</div>
                        <div class="font-display text-xl font-bold text-fg mt-0.5">{{ formatMinutes(forecast.usable_capacity_minutes) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Estimated work</div>
                        <div class="font-display text-xl font-bold text-fg mt-0.5">{{ formatMinutes(forecast.estimated_workload_minutes) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Planned / still to plan</div>
                        <div class="font-mono text-sm font-semibold text-fg mt-1">
                            {{ formatMinutes(forecast.already_scheduled_minutes) }} / {{ formatMinutes(forecast.unallocated_workload_minutes) }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Share of available time needed</div>
                        <div class="font-display text-xl font-bold mt-0.5" :class="forecast.utilization_percent > 100 ? 'text-[var(--tone-danger-fg)]' : 'text-fg'">
                            {{ forecast.utilization_percent === null ? '—' : `${forecast.utilization_percent}%` }}
                        </div>
                    </div>
                </div>

                <p class="text-xs text-fg-secondary">{{ forecast.explanation }}</p>

                <!-- Deadline shortfalls & missing estimates -->
                <div v-if="forecast.deadline_shortfalls?.length" class="rounded-lg tone-danger px-4 py-3 text-xs space-y-1">
                    <div class="font-semibold flex items-center gap-1.5">
                        <AlertCircle class="w-3.5 h-3.5" aria-hidden="true" />
                        Tasks without enough time before they’re due ({{ forecast.deadline_shortfalls.length }})
                    </div>
                    <ul class="space-y-0.5 pl-5 list-disc">
                        <li v-for="sf in forecast.deadline_shortfalls.slice(0, 4)" :key="sf.task_id">{{ sf.reason }}</li>
                    </ul>
                </div>

                <div v-if="forecast.missing_estimate_tasks?.length" class="rounded-lg tone-warn px-4 py-3 text-xs">
                    <strong>Missing effort estimates:</strong>
                    {{ forecast.missing_estimate_tasks.map((t) => t.title).join(', ') }}. Add estimated hours to include them in forecasts.
                </div>
            </section>

            <!-- Saved Study Blocks (Weekly Agenda) -->
            <section class="panel overflow-hidden">
                <div class="px-5 py-4 border-b border-line flex items-center justify-between gap-2">
                    <div>
                        <h2 class="font-display text-base font-semibold text-fg">Scheduled study blocks</h2>
                        <p class="text-xs text-fg-muted mt-0.5">Lock a study time to keep it in place when you update your plan.</p>
                    </div>
                </div>

                <div v-if="groupedBlocks.length === 0" class="px-5 py-12 text-center text-sm text-fg-muted">
                    No saved study blocks in this window yet. Click <strong>Create my study plan</strong> to preview a schedule.
                </div>

                <div v-else class="divide-y divide-line">
                    <div v-for="[dateStr, dayBlocks] in groupedBlocks" :key="dateStr" class="px-5 py-4 space-y-2.5">
                        <div class="flex items-center gap-2 text-xs font-semibold text-fg">
                            <span>{{ formatDate(dateStr) }}</span>
                            <span v-if="dateStr === todayIso()" class="tone-safe rounded px-1.5 py-0.5 text-[10px]">Today</span>
                        </div>

                        <ul class="space-y-2">
                            <li
                                v-for="b in dayBlocks"
                                :key="b.id"
                                class="rounded-[10px] border border-line bg-canvas px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                                :class="{ 'opacity-65': b.status === 'completed' }"
                            >
                                <div class="flex items-start gap-3 min-w-0">
                                    <span class="w-1.5 h-10 rounded-full shrink-0 mt-0.5" :style="{ backgroundColor: b.subject?.color || 'var(--brand-accent)' }" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-mono text-xs font-semibold text-fg">{{ formatClockRange(b.scheduled_start, b.scheduled_end) }}</span>
                                            <span class="text-sm font-semibold text-fg truncate">{{ b.block_type === 'review' ? `${b.subject?.code} Flashcard Review` : (b.task?.title || b.reviewer?.topic || b.subject?.name) }}</span>
                                            <span v-if="b.recovery_plan_id || b.block_type === 'recovery'" class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold tone-safe">Recovery</span>
                                            <span v-else-if="b.block_type === 'review'" class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold tone-review">Recall</span>
                                            <StatusBadge v-if="b.status === 'completed'" label="Completed" />
                                            <StatusBadge v-else-if="b.status === 'missed'" label="Critical" />
                                            <span v-if="b.is_locked" class="inline-flex items-center gap-1 text-[10.5px] font-medium text-fg-muted">
                                                <Lock class="w-3 h-3" aria-hidden="true" /> Locked
                                            </span>
                                        </div>
                                        <p class="text-[11.5px] text-fg-muted mt-0.5">
                                            <span class="font-mono text-fg-secondary">{{ b.subject?.code }}</span> · {{ b.planned_minutes }}m · {{ b.reason }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1 shrink-0 pl-4 sm:pl-0">
                                    <router-link
                                        v-if="b.status === 'scheduled' && b.block_type === 'review'"
                                        :to="`/flashcards/practice?study_block_id=${b.id}&mode=scheduled`"
                                        class="btn-secondary py-1! px-2.5! text-xs!"
                                        :aria-label="`Start flashcard review for ${b.subject?.code}`"
                                    >
                                        <Play class="w-3 h-3 text-accent" aria-hidden="true" /> Review
                                    </router-link>
                                    <router-link
                                        v-else-if="b.status === 'scheduled'"
                                        :to="focusLink(b)"
                                        class="btn-secondary py-1! px-2.5! text-xs!"
                                        :aria-label="`Start focus session for ${b.task?.title || b.subject?.name}`"
                                    >
                                        <Play class="w-3 h-3 text-accent" aria-hidden="true" /> Focus
                                    </router-link>
                                    <button
                                        v-if="b.status === 'scheduled'"
                                        type="button"
                                        @click="toggleLock(b)"
                                        class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle"
                                        :aria-label="b.is_locked ? 'Unlock block' : 'Lock block'"
                                    >
                                        <Lock v-if="b.is_locked" class="w-3.5 h-3.5" aria-hidden="true" />
                                        <Unlock v-else class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                    <button
                                        v-if="b.status === 'scheduled'"
                                        type="button"
                                        @click="setBlockStatus(b, 'completed')"
                                        class="p-1.5 rounded-lg text-fg-muted hover:text-accent hover:bg-subtle"
                                        aria-label="Mark block completed"
                                    >
                                        <CheckCircle2 class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                    <button
                                        v-if="b.status === 'scheduled'"
                                        type="button"
                                        @click="setBlockStatus(b, 'missed')"
                                        class="p-1.5 rounded-lg text-fg-muted hover:text-[var(--tone-danger-fg)] hover:bg-subtle"
                                        aria-label="Mark block missed"
                                    >
                                        <XCircle class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                    <button
                                        v-if="b.status !== 'completed'"
                                        type="button"
                                        @click="deleteBlock(b)"
                                        class="p-1.5 rounded-lg text-fg-muted hover:text-red-500 hover:bg-subtle"
                                        aria-label="Delete study block"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- Priority Queue + Rules -->
            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-8 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line">
                        <h2 class="font-display text-base font-semibold text-fg">Active priority queue</h2>
                        <p class="text-xs text-fg-muted mt-0.5">Raw Study Load points (max 130) used to order scheduling candidates.</p>
                    </div>
                    <div v-if="loadData.ranked_tasks.length === 0" class="px-5 py-10 text-center text-sm text-fg-muted">
                        No active tasks in the queue.
                    </div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="(item, idx) in loadData.ranked_tasks" :key="item.task_id" class="px-5 py-3 flex items-center justify-between gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <span class="font-mono text-xs font-semibold text-fg-muted pt-0.5 w-6 shrink-0">#{{ idx + 1 }}</span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <router-link :to="`/tasks/${item.task_id}`" class="text-sm font-medium text-fg hover:text-accent truncate">{{ item.title }}</router-link>
                                        <StatusBadge :label="item.risk_label" />
                                    </div>
                                    <div class="text-[11px] text-fg-muted mt-0.5">
                                        <span class="font-mono">{{ item.subject?.code }}</span> · {{ formatRelativeDue(item.days_until_due) }} · {{ item.progress }}% done
                                    </div>
                                </div>
                            </div>
                            <span class="font-mono text-xs font-semibold text-fg shrink-0">{{ item.priority_score }} pts</span>
                        </li>
                    </ul>
                </section>

                <section class="@min-[50rem]/workspace:col-span-4 panel p-5 h-fit">
                    <h2 class="font-display text-base font-semibold text-fg mb-1">How tasks are ranked</h2>
                    <p class="text-xs text-fg-muted mb-3">Deterministic weights powering priority & scheduling order.</p>
                    <ul class="divide-y divide-line text-xs">
                        <li v-for="rule in loadData.scoring_rules" :key="rule.label" class="py-2 flex items-center justify-between gap-2">
                            <span class="text-fg-secondary">{{ rule.label }}</span>
                            <span class="font-mono font-semibold text-fg shrink-0">{{ rule.points }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </template>

        <!-- Plan / Reschedule Preview Dialog -->
        <ModalDialog
            :open="previewOpen"
            :title="isReschedule ? 'Review schedule changes' : 'Review your proposed study plan'"
            subtitle="Nothing is saved until you approve. Locked and completed blocks are always preserved."
            max-width="max-w-2xl"
            @close="previewOpen = false"
        >
            <div v-if="preview" class="space-y-4 text-sm">
                <div class="grid grid-cols-3 gap-3 text-center">
                    <div class="rounded-lg bg-canvas border border-line p-3">
                        <div class="text-[11px] text-fg-muted">Allocated</div>
                        <div class="font-display text-lg font-bold text-fg">{{ formatMinutes(preview.allocated_minutes) }}</div>
                    </div>
                    <div class="rounded-lg bg-canvas border border-line p-3">
                        <div class="text-[11px] text-fg-muted">Unallocated</div>
                        <div class="font-display text-lg font-bold" :class="preview.unallocated_workload_minutes > 0 ? 'text-[var(--tone-danger-fg)]' : 'text-fg'">
                            {{ formatMinutes(preview.unallocated_workload_minutes) }}
                        </div>
                    </div>
                    <div class="rounded-lg bg-canvas border border-line p-3">
                        <div class="text-[11px] text-fg-muted">Preserved locked</div>
                        <div class="font-display text-lg font-bold text-fg">{{ preview.preserved_blocks.length }}</div>
                    </div>
                </div>

                <p v-if="preview.summary" class="text-xs text-fg-secondary">{{ preview.summary }}</p>

                <div v-if="preview.replaced_block_ids?.length" class="rounded-lg tone-warn px-3.5 py-2 text-xs">
                    Saving this plan replaces <strong>{{ preview.replaced_block_ids.length }}</strong> upcoming study times that aren’t locked.
                </div>

                <div v-if="preview.unallocated_tasks?.length" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs space-y-1">
                    <div class="font-semibold">Work that still needs a time</div>
                    <ul class="list-disc pl-4 space-y-0.5">
                        <li v-for="u in preview.unallocated_tasks" :key="u.task_id">{{ u.title }} — {{ u.reason }}</li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-xs font-semibold text-fg mb-2">Proposed blocks ({{ preview.proposed_blocks.length }})</h3>
                    <div v-if="preview.proposed_blocks.length === 0" class="text-xs text-fg-muted py-4 text-center border border-line rounded-lg">
                        No new blocks fit inside your current availability for this period.
                    </div>
                    <ul v-else class="divide-y divide-line border border-line rounded-lg max-h-64 overflow-y-auto">
                        <li v-for="(pb, idx) in preview.proposed_blocks" :key="idx" class="px-3.5 py-2.5 flex items-start justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <div class="font-semibold text-fg">
                                    <span class="font-mono text-fg-muted mr-1.5">{{ pb.date }} {{ formatClockRange(pb.scheduled_start, pb.scheduled_end) }}</span>
                                    {{ pb.task_title }}
                                </div>
                                <p class="text-[11px] text-fg-muted mt-0.5">{{ pb.reason }}</p>
                            </div>
                            <span class="font-mono font-semibold text-accent shrink-0">{{ pb.planned_minutes }}m</span>
                        </li>
                    </ul>
                </div>
            </div>
            <template #footer>
                <button type="button" class="btn-secondary" @click="previewOpen = false">Cancel</button>
                <button type="button" class="btn-primary" :disabled="accepting" @click="acceptPlan">
                    {{ accepting ? 'Saving...' : 'Accept & save schedule' }}
                </button>
            </template>
        </ModalDialog>

        <!-- Manual Block Dialog -->
        <ModalDialog :open="addModalOpen" title="Add manual study block" subtitle="Study times you add yourself stay in place when you adjust your plan." @close="addModalOpen = false">
            <div v-if="blockError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ blockError }}</div>
            <form id="manual-block-form" @submit.prevent="saveManualBlock" class="space-y-4">
                <div class="fluid-grid [--grid-min:11rem]">
                    <div>
                        <label for="mb-sub" class="block text-xs font-medium text-fg-secondary mb-1.5">Subject</label>
                        <select id="mb-sub" v-model="blockForm.subject_id" required class="input-field" @change="blockForm.task_id = ''">
                            <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="mb-task" class="block text-xs font-medium text-fg-secondary mb-1.5">Task (optional)</label>
                        <select id="mb-task" v-model="blockForm.task_id" class="input-field">
                            <option value="">General study</option>
                            <option v-for="t in subjectTasks" :key="t.id" :value="t.id">{{ t.title }}</option>
                        </select>
                    </div>
                </div>
                <div class="fluid-grid [--grid-min:9rem]">
                    <div>
                        <label for="mb-date" class="block text-xs font-medium text-fg-secondary mb-1.5">Date</label>
                        <input id="mb-date" v-model="blockForm.date" type="date" required class="input-field" />
                    </div>
                    <div>
                        <label for="mb-time" class="block text-xs font-medium text-fg-secondary mb-1.5">Start time</label>
                        <input id="mb-time" v-model="blockForm.time" type="time" lang="en-US" required class="input-field" />
                    </div>
                    <div>
                        <label for="mb-min" class="block text-xs font-medium text-fg-secondary mb-1.5">Minutes</label>
                        <input id="mb-min" v-model.number="blockForm.planned_minutes" type="number" min="10" max="240" required class="input-field" />
                    </div>
                </div>
                <div>
                    <label for="mb-reason" class="block text-xs font-medium text-fg-secondary mb-1.5">Note (optional)</label>
                    <input id="mb-reason" v-model="blockForm.reason" type="text" placeholder="Group review prep" class="input-field" />
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn-secondary" @click="addModalOpen = false">Cancel</button>
                <button type="submit" form="manual-block-form" :disabled="savingBlock" class="btn-primary">{{ savingBlock ? 'Saving...' : 'Save block' }}</button>
            </template>
        </ModalDialog>
    </div>
</template>
