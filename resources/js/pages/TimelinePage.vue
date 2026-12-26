<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import { CalendarDays, List, ChevronLeft, ChevronRight } from 'lucide-vue-next';
import api from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatClockTime, formatDate, formatRelativeDue, todayIso } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const app = useAppStore();

const items = ref([]);
const studyBlocks = ref([]);
const subjects = ref([]);
const loading = ref(true);
const loadError = ref(false);
let pendingRequest;
const viewMode = ref('timeline');
const subjectFilter = ref('');
const hideCompleted = ref(true);
const showBlocks = ref(true);
const currentMonth = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1));

async function fetchTimeline(silent = false) {
    pendingRequest?.abort();
    const request = new AbortController();
    pendingRequest = request;
    const params = {};
    if (subjectFilter.value) params.subject_id = subjectFilter.value;
    if (hideCompleted.value) params.hide_completed = 1;
    const cacheKey = `timeline_${JSON.stringify(params)}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        items.value = cached.items;
        studyBlocks.value = cached.studyBlocks;
        loading.value = false;
    } else if (!silent || items.value.length === 0) {
        loading.value = true;
    }
    loadError.value = false;
    try {
        const { data } = await api.get('/timeline', { params, signal: request.signal });
        if (pendingRequest !== request) return;
        items.value = data.items;
        studyBlocks.value = data.study_blocks || [];
        app.setCached(cacheKey, { items: items.value, studyBlocks: studyBlocks.value });
    } catch {
        if (pendingRequest === request && !request.signal.aborted && !cached) loadError.value = true;
    } finally {
        if (pendingRequest === request) loading.value = false;
    }
}

const groupedTimeline = computed(() => {
    const groups = { Overdue: [], 'Today & tomorrow': [], 'Next 7 days': [], Later: [] };
    for (const item of items.value) {
        if (item.risk_label === 'Overdue') groups.Overdue.push(item);
        else if (item.days_until_due !== null && item.days_until_due <= 1) groups['Today & tomorrow'].push(item);
        else if (item.days_until_due !== null && item.days_until_due <= 7) groups['Next 7 days'].push(item);
        else groups.Later.push(item);
    }
    return Object.entries(groups).filter(([, list]) => list.length > 0);
});

const monthLabel = computed(() =>
    currentMonth.value.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
);

const calendarDays = computed(() => {
    const year = currentMonth.value.getFullYear();
    const month = currentMonth.value.getMonth();
    const firstWeekday = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const today = todayIso();
    const cells = [];
    for (let i = 0; i < firstWeekday; i++) cells.push(null);
    for (let d = 1; d <= daysInMonth; d++) {
        const iso = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        cells.push({
            day: d,
            iso,
            isToday: iso === today,
            tasks: items.value.filter((item) => item.due_date === iso),
            blocks: showBlocks.value ? studyBlocks.value.filter((b) => b.date === iso) : [],
        });
    }
    return cells;
});

function shiftMonth(delta) {
    currentMonth.value = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + delta, 1);
}

watch([subjectFilter, hideCompleted], () => fetchTimeline(false), { immediate: true });
onBeforeUnmount(() => pendingRequest?.abort());

onMounted(async () => {
    try {
        subjects.value = await app.fetchSubjects();
    } catch {
        // silent
    }
});

useSyncRefresh(['tasks', 'planner', 'sessions', 'subjects'], async () => {
    try {
        subjects.value = await app.fetchSubjects();
    } catch {
        // silent
    }
    await fetchTimeline(true);
});
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div>
                <h1 class="page-title text-fg">Calendar</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Deadlines, quizzes, and exams grouped by urgency or month.</p>
            </div>
            <div class="inline-flex rounded-lg border border-line bg-surface p-0.5 self-start sm:self-auto" role="tablist" aria-label="View mode">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="viewMode === 'timeline'"
                    @click="viewMode = 'timeline'"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-medium transition"
                    :class="viewMode === 'timeline' ? 'bg-subtle text-fg font-semibold' : 'text-fg-secondary hover:text-fg'"
                >
                    <List class="w-3.5 h-3.5" aria-hidden="true" /> Timeline
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="viewMode === 'calendar'"
                    @click="viewMode = 'calendar'"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-medium transition"
                    :class="viewMode === 'calendar' ? 'bg-subtle text-fg font-semibold' : 'text-fg-secondary hover:text-fg'"
                >
                    <CalendarDays class="w-3.5 h-3.5" aria-hidden="true" /> Month
                </button>
            </div>
        </div>

        <div class="panel p-3.5 flex flex-wrap items-center justify-between gap-3">
            <select v-model="subjectFilter" aria-label="Filter by subject" class="input-field max-w-xs">
                <option value="">All subjects</option>
                <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
            </select>
            <div class="flex flex-wrap items-center gap-4">
                <label class="inline-flex items-center gap-2 text-sm text-fg-secondary cursor-pointer">
                    <input v-model="showBlocks" type="checkbox" class="rounded accent-[var(--brand-accent)] w-4 h-4" />
                    Show study blocks
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-fg-secondary cursor-pointer">
                    <input v-model="hideCompleted" type="checkbox" class="rounded accent-[var(--brand-accent)] w-4 h-4" />
                    Hide completed
                </label>
            </div>
        </div>

        <LoadingSkeleton v-if="loading" :layout="viewMode === 'calendar' ? 'calendar' : 'list'" label="Loading your calendar…" />
        <div v-else-if="loadError" class="panel p-5">
            <p role="alert" class="text-sm text-fg-secondary">Your calendar couldn’t load.</p>
            <button type="button" class="btn-secondary mt-3" @click="fetchTimeline">Try again</button>
        </div>

        <template v-else-if="viewMode === 'timeline'">
            <EmptyState v-if="groupedTimeline.length === 0" :icon="CalendarDays" title="No upcoming deadlines" description="Add tasks to map them on your timeline." />
            <div v-else class="space-y-6">
                <section v-for="[group, list] in groupedTimeline" :key="group">
                    <div class="flex items-center gap-2 mb-2.5">
                        <span
                            class="w-2 h-2 rounded-full"
                            :style="{ backgroundColor: group === 'Overdue' ? 'var(--tone-danger-fg)' : group === 'Today & tomorrow' ? 'var(--tone-orange-fg)' : group === 'Next 7 days' ? 'var(--tone-warn-fg)' : 'var(--brand-accent)' }"
                            aria-hidden="true"
                        />
                        <h2 class="font-display font-semibold text-sm text-fg">{{ group }}</h2>
                        <span class="font-mono text-xs text-fg-muted">{{ list.length }}</span>
                    </div>
                    <div class="panel overflow-hidden">
                        <ul class="divide-y divide-line">
                            <li v-for="item in list" :key="item.id">
                                <router-link :to="`/tasks/${item.id}`" class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-subtle/40 transition">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span v-if="item.subject" class="font-mono text-[11px] text-fg-secondary">{{ item.subject.code }}</span>
                                            <span class="text-sm font-semibold text-fg truncate">{{ item.title }}</span>
                                            <StatusBadge kind="neutral" :label="item.task_type" />
                                            <StatusBadge :label="item.status === 'Completed' ? 'Completed' : item.risk_label" />
                                        </div>
                                        <p class="text-xs text-fg-muted mt-0.5">{{ item.risk_reason }}</p>
                                    </div>
                                    <div class="text-left sm:text-right shrink-0">
                                        <div class="font-mono text-xs font-medium text-fg">{{ formatDate(item.due_date) }}</div>
                                        <div class="text-[11px] text-fg-muted">{{ formatRelativeDue(item.days_until_due) }} · {{ item.progress }}%</div>
                                    </div>
                                </router-link>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </template>

        <section v-else class="month-view panel overflow-hidden">
            <div class="px-4 py-3.5 border-b border-line flex items-center justify-between">
                <button type="button" @click="shiftMonth(-1)" class="p-1.5 rounded-lg text-fg-secondary hover:bg-subtle hover:text-fg" aria-label="Previous month">
                    <ChevronLeft class="w-4 h-4" aria-hidden="true" />
                </button>
                <h2 class="font-display font-semibold text-base text-fg">{{ monthLabel }}</h2>
                <button type="button" @click="shiftMonth(1)" class="p-1.5 rounded-lg text-fg-secondary hover:bg-subtle hover:text-fg" aria-label="Next month">
                    <ChevronRight class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>
            <div>
                <p v-if="!calendarDays.some((cell) => cell && (cell.tasks.length || cell.blocks.length))"
                    class="month-empty-message p-4 text-sm text-fg-secondary">
                    No deadlines or study blocks this month.
                </p>
                <div class="month-weekdays bg-canvas border-b border-line text-center text-[11px] font-medium text-fg-muted py-2" aria-hidden="true">
                    <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
                </div>
                <ul class="month-days">
                    <li
                        v-for="(cell, idx) in calendarDays"
                        :key="cell?.iso ?? idx"
                        class="month-day"
                        :class="[
                            cell ? (cell.isToday ? 'bg-accent-soft/40' : 'bg-surface') : 'bg-canvas/50',
                            { 'month-day-empty': !cell || (!cell.tasks.length && !cell.blocks.length) },
                        ]"
                        :aria-hidden="!cell || undefined"
                    >
                        <template v-if="cell">
                            <time :datetime="cell.iso" class="block font-mono font-semibold mb-1"
                                :class="cell.isToday ? 'text-accent' : 'text-fg-muted'">
                                <span class="month-date-full">{{ formatDate(cell.iso) }}</span>
                                <span class="month-date-number" aria-hidden="true">{{ cell.day }}</span>
                            </time>
                            <div class="space-y-1">
                                <router-link
                                    v-for="t in cell.tasks"
                                    :key="`t-${t.id}`"
                                    :to="`/tasks/${t.id}`"
                                    class="month-entry block rounded font-medium text-white hover:opacity-90"
                                    :style="{ backgroundColor: t.risk_label === 'Overdue' || t.risk_label === 'Critical' ? '#B9382C' : (t.subject?.color || '#176A58') }"
                                    :title="`Deadline: ${t.title}`"
                                >
                                    {{ t.title }}
                                </router-link>
                                <router-link
                                    v-for="b in cell.blocks"
                                    :key="`b-${b.id}`"
                                    :to="(b.recovery_plan_id || b.block_type === 'recovery') ? '/recovery' : '/study-plan'"
                                    class="month-entry block rounded font-mono border hover:opacity-90"
                                    :class="(b.recovery_plan_id || b.block_type === 'recovery')
                                        ? 'border-solid border-accent/60 tone-safe'
                                        : 'border-dashed border-accent text-accent bg-accent-soft/60'"
                                    :title="`${(b.recovery_plan_id || b.block_type === 'recovery') ? 'Recovery block' : 'Study block'}: ${b.task?.title || b.subject?.name} (${b.planned_minutes}m)`"
                                >
                                    {{ formatClockTime(b.scheduled_start) }} {{ b.subject?.code }}
                                </router-link>
                            </div>
                        </template>
                    </li>
                </ul>
            </div>
        </section>
    </div>
</template>

<style scoped>
.month-view {
    container: calendar / inline-size;
}

.month-weekdays, .month-day-empty, .month-date-number {
    display: none;
}

.month-day {
    padding: clamp(0.75rem, 3cqi, 1rem);
    border-block-start: 1px solid var(--border-line);
    min-inline-size: 0;
}

.month-entry {
    padding: 0.425rem 0.625rem;
    font-size: 0.8125rem;
    overflow-wrap: anywhere;
}

/* A narrow month is a readable agenda. Switch once each weekday has room for entries. */
@container calendar (min-width: 40rem) {
    .month-days, .month-weekdays {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }

    .month-day, .month-day-empty, .month-date-number {
        display: block;
    }

    .month-day {
        min-block-size: clamp(4.5rem, 11cqi, 6rem);
        padding: 0.375rem;
        border-inline-end: 1px solid var(--border-line);
    }

    .month-day:nth-child(7n) {
        border-inline-end: 0;
    }

    .month-date-full {
        position: absolute;
        inline-size: 1px;
        block-size: 1px;
        clip-path: inset(50%);
        overflow: hidden;
        white-space: nowrap;
    }

    .month-date-number {
        font-size: 0.6875rem;
    }

    .month-empty-message {
        display: none;
    }

    .month-entry {
        padding: 0.125rem 0.375rem;
        font-size: 0.6875rem;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }
}
</style>
