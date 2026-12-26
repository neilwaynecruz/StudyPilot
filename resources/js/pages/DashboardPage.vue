<script setup>
import { ref, computed, onMounted } from 'vue';
import { Bar, Doughnut } from 'vue-chartjs';
import {
    Chart as ChartJS,
    Title,
    Tooltip,
    Legend,
    BarElement,
    CategoryScale,
    LinearScale,
    ArcElement,
} from 'chart.js';
import {
    ArrowRight,
    Play,
    BookOpen,
    Trophy,
    Check,
    CalendarClock,
    Bell,
} from 'lucide-vue-next';
import api from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { useTheme } from '@/composables/useTheme';
import {
    formatMinutes,
    formatRelativeDue,
    formatTimeAgo,
    healthBarColor,
    chartThemeColors,
} from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import BotanicalHorizon from '@/components/BotanicalHorizon.vue';

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement);

const auth = useAuthStore();
const app = useAppStore();
const { isDark } = useTheme();

const data = ref(app.dashboardData);
const loading = ref(!app.dashboardData);
const loadError = ref(false);

const greeting = computed(() => {
    const h = new Date().getHours();
    if (h < 12) return 'Good morning';
    if (h < 18) return 'Good afternoon';
    return 'Good evening';
});

const firstName = computed(() => auth.user?.name?.trim().split(/\s+/u)[0] || 'student');

const dateLabel = new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
const goalMinutes = computed(() => Math.max(1, data.value?.overview.weekly_study_goal_hours ?? 15) * 60);
const remainingMinutes = computed(() => Math.max(0, goalMinutes.value - (data.value?.overview.study_minutes_this_week ?? 0)));
const earnedCount = computed(() => app.milestones?.achievements.filter(item => item.unlocked).length ?? 0);
const supportingMessage = computed(() => {
    const upcoming = data.value?.overview?.tasks_due_tomorrow ?? 0;
    if (upcoming) return upcoming === 1 ? 'A task is due tomorrow. See your next steps below.' : upcoming + ' tasks are due tomorrow. See where to start below.';
    if (!remainingMinutes.value) return 'You’ve reached your study goal for this week.';
    if (data.value?.learning?.due_today) return 'You have flashcards ready. Start with a short review whenever you’re ready.';
    const todayBlocks = Array.isArray(data.value?.today_blocks) ? data.value.today_blocks : [];
    if (todayBlocks.some(block => block.status === 'scheduled')) return 'You have study time planned today. See what’s on your schedule.';
    return data.value?.overview?.pending_tasks ? 'Pick one task below to give today a clear starting point.' : 'Add a task or plan some study time whenever you’re ready.';
});

const setupSteps = [
    { key: 'profile', title: 'Finish your profile', detail: 'Add your program and semester.', to: '/settings' },
    { key: 'subject', title: 'Add a subject', detail: 'Keep each class’s work in one place.', to: '/subjects' },
    { key: 'task', title: 'Add a task', detail: 'Keep an upcoming deadline in view.', to: '/tasks' },
    { key: 'availability', title: 'Set your study hours', detail: 'Help StudyPilot suggest time that fits your week.', to: '/settings#availability' },
    { key: 'focus', title: 'Try Focus Mode', detail: 'Record a timed study session.', to: '/focus' },
];
const onboardingDone = computed(() => Object.values(app.milestones?.onboarding ?? {}).filter(Boolean).length);
const updatingSetup = ref(false);

async function hideSetup() {
    updatingSetup.value = true;
    try {
        await auth.updateEngagement({ onboarding_dismissed: true });
    } catch {
        app.toast('We couldn’t hide the checklist. Try again.', 'error');
    } finally {
        updatingSetup.value = false;
    }
}

const riskToneClass = computed(() => {
    const level = data.value?.academic_risk?.level;
    if (level === 'Critical Week') return 'tone-danger';
    if (level === 'High Risk') return 'tone-orange';
    if (level === 'Moderate Risk') return 'tone-warn';
    return 'tone-safe';
});

const goalProgress = computed(() => {
    return Math.min(100, Math.floor((goalMinutes.value - remainingMinutes.value) / goalMinutes.value * 100));
});

const ringCircumference = 2 * Math.PI * 22;
const ringOffset = computed(() => ringCircumference * (1 - goalProgress.value / 100));
const upNextItems = computed(() => (Array.isArray(data.value?.today_priorities) ? data.value.today_priorities : []).slice(0, 2));

const palette = computed(() => chartThemeColors(isDark.value));

const weeklyStudyChart = computed(() => {
    const items = data.value?.charts?.weekly_study || [];
    const c = palette.value;
    return {
        labels: items.map((d) => d.label),
        datasets: [
            {
                label: 'Study hours',
                data: items.map((d) => d.hours),
                backgroundColor: c.bar,
                hoverBackgroundColor: c.barHover,
                borderRadius: 5,
                maxBarThickness: 28,
            },
        ],
    };
});

const weeklyStudyOptions = computed(() => {
    const c = palette.value;
    return {
        responsive: true,
        animation: false,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: c.tooltipBg,
                titleColor: c.tooltipFg,
                bodyColor: c.tooltipFg,
                padding: 10,
                cornerRadius: 8,
                callbacks: {
                    label: (ctx) => `${ctx.parsed.y.toFixed(1)}h studied`,
                },
            },
        },
        scales: {
            y: {
                beginAtZero: true,
                grid: { color: c.grid },
                ticks: { color: c.tick, font: { size: 11 } },
                border: { display: false },
            },
            x: {
                grid: { display: false },
                ticks: { color: c.tick, font: { size: 11 } },
                border: { display: false },
            },
        },
    };
});

const statusChart = computed(() => {
    const status = data.value?.charts?.task_status || {};
    const c = palette.value;
    return {
        labels: ['Pending', 'In Progress', 'Completed', 'Overdue'],
        datasets: [
            {
                data: [
                    status['Pending'] || 0,
                    status['In Progress'] || 0,
                    status['Completed'] || 0,
                    status['Overdue'] || 0,
                ],
                backgroundColor: [c.muted, c.info, c.safe, c.danger],
                borderWidth: 0,
                hoverOffset: 4,
            },
        ],
    };
});

const statusOptions = computed(() => {
    const c = palette.value;
    return {
        responsive: true,
        animation: false,
        maintainAspectRatio: false,
        cutout: '68%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    boxWidth: 9,
                    boxHeight: 9,
                    usePointStyle: true,
                    pointStyle: 'circle',
                    padding: 12,
                    color: c.text,
                    font: { size: 11 },
                },
            },
            tooltip: {
                backgroundColor: c.tooltipBg,
                titleColor: c.tooltipFg,
                bodyColor: c.tooltipFg,
                padding: 9,
                cornerRadius: 8,
            },
        },
    };
});

async function load() {
    if (!data.value) {
        loading.value = true;
    }
    loadError.value = false;
    if (!app.milestones) {
        void app.fetchMilestones().catch(() => {});
    }
    try {
        const res = await api.get('/dashboard');
        data.value = res.data;
        app.hydrateFromDashboard(res.data);
    } catch {
        if (!data.value) {
            loadError.value = true;
        }
    } finally {
        loading.value = false;
    }
}

onMounted(load);
useSyncRefresh(['subjects', 'tasks', 'reviewers', 'sessions', 'planner', 'learning', 'notifications', 'account'], load);
</script>

<template>
    <div class="space-y-6">
        <LoadingSkeleton v-if="loading" layout="dashboard" label="Getting your dashboard ready…" />
        <div v-else-if="loadError" class="panel p-5">
            <p role="alert" class="text-sm text-fg-secondary">Your dashboard couldn’t load.</p>
            <button type="button" class="btn-secondary mt-3" @click="load">Try again</button>
        </div>

        <template v-else-if="data">
            <!-- Asymmetric Botanical Academic Hero + Weekly Velocity Cockpit -->
            <div class="dashboard-intro grid grid-cols-1 @min-[58rem]/workspace:grid-cols-12 gap-[var(--section-gap)] items-stretch">
                <section class="@min-[58rem]/workspace:col-span-8 @container/intro botanical-hero p-[clamp(0.875rem,3vi,1.75rem)] flex flex-col justify-between gap-6">
                    <BotanicalHorizon variant="hero" />
                    <div class="relative z-10 grid grid-cols-1 @min-[37rem]/intro:grid-cols-12 gap-5 items-end">
                        <div class="@min-[37rem]/intro:col-span-7 space-y-2.5">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-surface/80 backdrop-blur-xs border border-line/80 px-3 py-1 text-xs font-medium text-fg-secondary">
                                {{ dateLabel }}
                            </span>
                            <h1 class="font-display text-[clamp(1.65rem,1.2rem_+_1.8vi,2.375rem)] font-bold leading-[1.08] text-fg">
                                {{ greeting }}, <span class="dashboard-greeting-name">{{ firstName }}</span>.
                            </h1>
                            <p class="text-sm leading-relaxed text-fg-secondary max-w-md">{{ supportingMessage }}</p>
                            <div class="flex flex-wrap items-center gap-2.5 pt-2">
                                <router-link to="/study-plan" class="btn-primary py-2!">
                                    Study plan <ArrowRight class="size-4" aria-hidden="true" />
                                </router-link>
                                <router-link to="/flashcards/practice" class="btn-secondary py-2! bg-surface/90 backdrop-blur-xs">
                                    Start recall
                                </router-link>
                            </div>
                        </div>

                        <!-- Floating translucent warm-ivory Up Next card -->
                        <div class="@min-[37rem]/intro:col-span-5 panel-glass p-4 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-display text-xs font-semibold text-fg">Up next</span>
                                <span class="font-mono text-[11px] text-fg-muted">{{ data.overview.pending_tasks }} open</span>
                            </div>
                            <div v-if="upNextItems.length === 0" class="text-xs text-fg-secondary py-2">
                                Nothing urgent queued right now.
                            </div>
                            <ul v-else class="space-y-2">
                                <li
                                    v-for="item in upNextItems"
                                    :key="item.task_id"
                                    class="flex items-start justify-between gap-2.5 rounded-xl bg-surface/80 border border-line/80 px-3 py-2"
                                >
                                    <div class="flex items-start gap-2 min-w-0">
                                        <span class="w-1 h-8 rounded-full shrink-0 mt-0.5" :style="{ backgroundColor: item.subject?.color || 'var(--brand-accent)' }" aria-hidden="true" />
                                        <div class="min-w-0">
                                            <router-link :to="`/tasks/${item.task_id}`" class="block text-xs font-semibold text-fg hover:text-accent truncate">
                                                {{ item.title }}
                                            </router-link>
                                            <span class="block text-[11px] text-fg-muted font-mono">
                                                {{ item.subject?.code }} · {{ formatRelativeDue(item.days_until_due) }}
                                            </span>
                                        </div>
                                    </div>
                                    <router-link
                                        :to="`/focus?task_id=${item.task_id}&minutes=${item.suggested_minutes}`"
                                        class="p-1.5 rounded-lg bg-accent-soft text-accent hover:opacity-85 shrink-0 transition"
                                        :aria-label="`Start focus for ${item.title}`"
                                    >
                                        <Play class="w-3 h-3" aria-hidden="true" />
                                    </router-link>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- Weekly Goal Ring + 7-Day Velocity Cockpit -->
                <section class="@min-[58rem]/workspace:col-span-4 panel p-5 flex flex-col justify-between gap-4" aria-labelledby="weekly-goal-title">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <div class="relative size-14 shrink-0 flex items-center justify-center">
                                <svg class="size-14 -rotate-90" viewBox="0 0 52 52" aria-hidden="true">
                                    <circle cx="26" cy="26" r="22" stroke="var(--brand-accent-soft)" stroke-width="5" fill="none" />
                                    <circle
                                        cx="26"
                                        cy="26"
                                        r="22"
                                        stroke="var(--brand-accent)"
                                        stroke-width="5"
                                        stroke-linecap="round"
                                        fill="none"
                                        :stroke-dasharray="ringCircumference"
                                        :stroke-dashoffset="ringOffset"
                                        class="transition-all duration-500"
                                    />
                                </svg>
                                <span class="absolute font-mono text-xs font-bold text-fg">{{ goalProgress }}%</span>
                            </div>
                            <div class="min-w-0">
                                <h2 id="weekly-goal-title" class="font-display text-sm font-semibold text-fg">Weekly study goal</h2>
                                <p class="text-xs text-fg-secondary mt-0.5">
                                    {{ formatMinutes(data.overview.study_minutes_this_week) }} of {{ formatMinutes(goalMinutes) }}
                                </p>
                                <p class="text-[11px] text-fg-muted mt-0.5 truncate">
                                    {{ remainingMinutes ? formatMinutes(remainingMinutes) + ' left this week' : 'Goal reached this week' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="min-w-0 pt-2 border-t border-line">
                        <div class="flex items-center justify-between text-[11px] text-fg-muted mb-1.5">
                            <span>7-day study rhythm</span>
                            <router-link to="/weekly-review" class="font-medium text-accent hover:underline">Weekly review</router-link>
                        </div>
                        <div class="h-24"><Bar :data="weeklyStudyChart" :options="weeklyStudyOptions" aria-label="Recent study hours" /></div>
                    </div>
                </section>
            </div>

            <!-- Refined Botanical Glance Strip (ivory surfaces + muted semantic accents) -->
            <div class="fluid-grid [--grid-min:14rem]">
                <router-link to="/flashcards/practice" class="panel-interactive px-4 py-3.5 flex items-center gap-3.5">
                    <span class="size-10 rounded-xl tone-review flex items-center justify-center shrink-0">
                        <BookOpen class="size-4" aria-hidden="true" />
                    </span>
                    <div class="min-w-0">
                        <strong class="block font-display text-xl leading-tight text-fg">{{ data.learning.due_today }}</strong>
                        <span class="text-xs text-fg-secondary">Cards ready to review</span>
                    </div>
                </router-link>
                <router-link to="/weekly-review" class="panel-interactive px-4 py-3.5 flex items-center gap-3.5">
                    <span class="size-10 rounded-xl tone-warn flex items-center justify-center shrink-0">
                        <CalendarClock class="size-4" aria-hidden="true" />
                    </span>
                    <div class="min-w-0">
                        <strong class="block font-display text-xl leading-tight text-fg">{{ app.milestones?.study_days ?? '—' }}</strong>
                        <span class="text-xs text-fg-secondary">Study days this month (15m+)</span>
                    </div>
                </router-link>
                <router-link to="/milestones" class="panel-interactive px-4 py-3.5 flex items-center gap-3.5">
                    <span class="size-10 rounded-xl tone-safe flex items-center justify-center shrink-0">
                        <Trophy class="size-4" aria-hidden="true" />
                    </span>
                    <div class="min-w-0">
                        <strong class="block font-display text-xl leading-tight text-fg">{{ app.milestones ? earnedCount : '—' }}</strong>
                        <span class="text-xs text-fg-secondary">Milestones unlocked</span>
                    </div>
                </router-link>
            </div>

            <details v-if="app.milestones && !auth.user?.onboarding_dismissed && onboardingDone < setupSteps.length" class="panel px-4 sm:px-5">
                <summary class="cursor-pointer py-3 font-medium">Set up your workspace <span class="ml-2 text-xs text-fg-secondary">{{ onboardingDone }} of {{ setupSteps.length }} complete</span></summary>
                <p class="text-sm text-fg-secondary">Pick any step that would help you get started.</p>
                <ul class="mt-2 divide-y divide-line">
                    <li v-for="step in setupSteps" :key="step.key" class="flex items-start gap-3 py-2 text-sm">
                        <Check v-if="app.milestones.onboarding[step.key]" class="mt-1 size-4 shrink-0 text-accent" aria-label="Complete" />
                        <span v-else class="mt-1 size-4 shrink-0 rounded-full border border-line-strong" aria-hidden="true" />
                        <div>
                            <router-link :to="step.to" class="font-medium text-accent hover:underline">{{ step.title }}</router-link>
                            <p class="text-xs text-fg-secondary">{{ step.detail }}</p>
                        </div>
                    </li>
                </ul>
                <button type="button" class="btn-ghost mb-3 px-2!" :disabled="updatingSetup" @click="hideSetup">Hide checklist</button>
            </details>
            <!-- Priority Task Queue (tududi-inspired flat list) + Subject Health -->
            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-7 panel overflow-hidden flex flex-col">
                    <div class="px-5 py-4 border-b border-line flex items-center justify-between gap-3">
                        <div>
                            <h2 class="font-display text-base font-semibold text-fg">Today’s next steps</h2>
                            <p class="text-xs text-fg-muted mt-0.5">Start with the tasks that need attention soonest.</p>
                        </div>
                        <router-link to="/study-plan" class="text-xs font-medium text-accent hover:underline inline-flex items-center gap-1 shrink-0">
                            Full plan <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                        </router-link>
                    </div>

                    <div v-if="data.today_priorities.length === 0" class="px-5 py-12 text-center text-sm text-fg-muted">
                        No active tasks yet.
                        <router-link to="/tasks" class="text-accent font-medium hover:underline">Add a task</router-link>.
                    </div>

                    <ul v-else class="divide-y divide-line">
                        <li
                            v-for="item in data.today_priorities"
                            :key="item.task_id"
                            class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-subtle/40 transition-colors"
                        >
                            <div class="flex items-start gap-3 min-w-0 flex-1">
                                <span
                                    class="w-3.5 h-3.5 rounded-full border-[2px] shrink-0 mt-1"
                                    :style="{ borderColor: item.subject?.color || 'var(--brand-accent)' }"
                                    aria-hidden="true"
                                />
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <router-link
                                            :to="`/tasks/${item.task_id}`"
                                            class="text-sm font-semibold text-fg hover:text-accent transition truncate"
                                        >
                                            {{ item.title }}
                                        </router-link>
                                        <StatusBadge :label="item.risk_label" />
                                    </div>
                                    <div class="text-xs text-fg-muted mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                                        <span v-if="item.subject" class="font-mono text-[11px] text-fg-secondary">{{ item.subject.code }}</span>
                                        <span>{{ formatRelativeDue(item.days_until_due) }}</span>
                                        <span>{{ item.progress }}% done</span>
                                        <span class="font-mono text-[11px]">{{ item.priority_score }} pts</span>
                                    </div>
                                </div>
                            </div>
                            <router-link
                                :to="`/focus?task_id=${item.task_id}&minutes=${item.suggested_minutes}`"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-line bg-canvas hover:bg-subtle px-2.5 py-1.5 text-xs font-medium text-fg shrink-0 transition"
                                :aria-label="`Start ${item.suggested_minutes} minute focus session for ${item.title}`"
                            >
                                <Play class="w-3 h-3 text-accent" aria-hidden="true" />
                                <span class="hidden sm:inline font-mono">{{ item.suggested_minutes }}m</span>
                            </router-link>
                        </li>
                    </ul>
                </section>

                <!-- Subject Health -->
                <section class="@min-[50rem]/workspace:col-span-5 panel p-5 flex flex-col">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div>
                            <h2 class="font-display text-base font-semibold text-fg">Subject progress</h2>
                            <p class="text-xs text-fg-muted mt-0.5">Open a subject to see which work needs attention.</p>
                        </div>
                        <router-link to="/subjects" class="text-xs font-medium text-accent hover:underline inline-flex items-center gap-1 shrink-0">
                            All <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                        </router-link>
                    </div>

                    <div v-if="data.subject_health.length === 0" class="py-10 text-center text-sm text-fg-muted">
                        No subjects added yet.
                    </div>
                    <div v-else class="space-y-4">
                        <router-link
                            v-for="sub in data.subject_health"
                            :key="sub.id"
                            :to="`/subjects/${sub.id}`"
                            class="block group"
                        >
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: sub.color }" aria-hidden="true" />
                                    <span class="text-[13.5px] font-medium text-fg group-hover:text-accent transition truncate">
                                        {{ sub.name }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span class="font-mono text-xs font-semibold text-fg">{{ sub.health.score === null ? '—' : `${sub.health.score}%` }}</span>
                                    <StatusBadge :label="sub.health.label" />
                                </div>
                            </div>
                            <div class="h-1.5 rounded-full bg-muted overflow-hidden">
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :style="{ width: `${sub.health.score ?? 0}%`, backgroundColor: healthBarColor(sub.health.label) }"
                                />
                            </div>
                            <p class="text-[11px] text-fg-muted mt-1 line-clamp-1">{{ sub.health.explanation }}</p>
                        </router-link>
                    </div>
                </section>
            </div>

            <!-- Concise Smart Recovery Strip (Phase 12E) -->
            <section
                v-if="data.recovery?.needs_recovery"
                class="panel px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3"
            >
                <div class="min-w-0 space-y-0.5">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-fg">Schedule recovery</span>
                        <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold tone-warn">
                            {{ data.recovery.status_label }}
                        </span>
                        <span v-if="data.recovery.missed_count > 0" class="font-mono text-fg-muted">
                            {{ data.recovery.missed_count }} missed · {{ formatMinutes(data.recovery.missed_shortfall_minutes) }} left
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-fg-secondary">{{ data.recovery.explanation }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <router-link to="/recovery" class="btn-secondary py-1.5! text-xs!">
                        Catch up <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                    </router-link>
                </div>
            </section>

            <!-- Concise Learning Intelligence Strip (Phase 11E) -->
            <section
                v-if="data.learning_intelligence && (data.learning_intelligence.top_gap || data.learning_intelligence.measured_topics > 0)"
                class="panel px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3"
            >
                <div class="min-w-0 space-y-0.5">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-fg">Learning Intelligence</span>
                        <span class="text-fg-muted">·</span>
                        <span class="font-mono text-fg-secondary">
                            {{ data.learning_intelligence.proficient_or_strong }}/{{ data.learning_intelligence.measured_topics }} topics on track
                        </span>
                    </div>
                    <p v-if="data.learning_intelligence.top_gap" class="text-xs sm:text-sm text-fg-secondary">
                        <strong class="text-fg">{{ data.learning_intelligence.top_gap.topic_name }}</strong>
                        ({{ data.learning_intelligence.top_gap.subject?.code }}) — {{ data.learning_intelligence.top_gap.identified }}
                    </p>
                    <p v-else class="text-xs sm:text-sm text-fg-secondary">
                        All measured topics are holding steady. Review your retention map anytime.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <router-link
                        v-if="data.learning_intelligence.top_gap"
                        :to="data.learning_intelligence.top_gap.action_url"
                        class="btn-primary py-1.5! text-xs!"
                    >
                        <Play class="w-3.5 h-3.5" aria-hidden="true" /> {{ data.learning_intelligence.top_gap.action_label }}
                    </router-link>
                    <router-link to="/learning-intelligence" class="btn-secondary py-1.5! text-xs!">
                        Open intelligence
                    </router-link>
                </div>
            </section>

            <!-- Concise Workload Outlook Strip -->
            <section class="panel px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5 text-xs sm:text-sm text-fg-secondary min-w-0">
                    <span class="inline-flex items-center rounded-md px-2.5 py-0.5 text-xs font-semibold shrink-0" :class="riskToneClass">
                        {{ data.academic_risk.level }}
                    </span>
                    <span class="truncate sm:whitespace-normal">{{ data.academic_risk.explanation }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-xs shrink-0">
                    <span v-if="data.forecast_summary.has_availability_configured" class="font-mono text-fg-muted">
                        {{ formatMinutes(data.forecast_summary.estimated_workload_minutes) }} / {{ formatMinutes(data.forecast_summary.usable_capacity_minutes) }} (7d)
                    </span>
                    <router-link v-else to="/settings#availability" class="font-medium text-accent hover:underline">Set study hours</router-link>
                    <router-link to="/scenarios" class="font-medium text-accent hover:underline">What if?</router-link>
                    <router-link to="/exam-prep" class="font-medium text-fg-secondary hover:text-fg">Exam prep</router-link>
                </div>
            </section>

            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-4 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Task status</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-3">See how many tasks are open, overdue, or complete.</p>
                    <div class="h-52 flex items-center justify-center">
                        <Doughnut v-if="data.overview.total_tasks > 0" :data="statusChart" :options="statusOptions" />
                        <span v-else class="text-xs text-fg-muted">Add tasks to populate chart.</span>
                    </div>
                </section>

                <section class="@min-[50rem]/workspace:col-span-4 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                        <h2 class="font-display text-base font-semibold text-fg inline-flex items-center gap-2">
                            <CalendarClock class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Deadlines
                        </h2>
                        <router-link to="/timeline" class="text-xs font-medium text-accent hover:underline">Calendar</router-link>
                    </div>
                    <div v-if="data.upcoming_deadlines.length === 0" class="px-5 py-10 text-center text-xs text-fg-muted">
                        No deadlines in the next two weeks.
                    </div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="dl in data.upcoming_deadlines.slice(0, 5)" :key="dl.id">
                            <router-link :to="`/tasks/${dl.id}`" class="px-5 py-2.5 flex items-center justify-between gap-2 hover:bg-subtle/40 transition">
                                <div class="min-w-0">
                                    <div class="text-[13px] font-medium text-fg truncate">{{ dl.title }}</div>
                                    <div class="text-[11px] text-fg-muted">{{ dl.subject?.code }} · {{ dl.progress }}%</div>
                                </div>
                                <span class="font-mono text-[11px] text-fg-secondary shrink-0">{{ formatRelativeDue(dl.days_until_due) }}</span>
                            </router-link>
                        </li>
                    </ul>
                </section>

                <section class="@min-[50rem]/workspace:col-span-4 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                        <h2 class="font-display text-base font-semibold text-fg inline-flex items-center gap-2">
                            <Bell class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Alerts
                        </h2>
                        <span v-if="data.unread_notifications_count > 0" class="text-[11px] font-semibold tone-danger rounded-md px-2 py-0.5">
                            {{ data.unread_notifications_count }} unread
                        </span>
                    </div>
                    <div v-if="data.recent_notifications.length === 0" class="px-5 py-10 text-center text-xs text-fg-muted">
                        No alerts right now.
                    </div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="n in data.recent_notifications.slice(0, 4)" :key="n.id">
                            <router-link
                                :to="n.action_url || '/dashboard'"
                                class="block px-5 py-2.5 hover:bg-subtle/40 transition"
                                :class="{ 'bg-accent-soft/35': !n.is_read }"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[12.5px] font-medium text-fg truncate">{{ n.title }}</span>
                                    <span class="text-[10px] text-fg-muted shrink-0">{{ formatTimeAgo(n.created_at) }}</span>
                                </div>
                                <p class="text-[11px] text-fg-muted mt-0.5 line-clamp-1">{{ n.message }}</p>
                            </router-link>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
    </div>
</template>
