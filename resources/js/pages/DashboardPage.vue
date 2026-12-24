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
    Target,
    Trophy,
    Check,
    CalendarClock,
    Bell,
} from 'lucide-vue-next';
import api from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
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

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement);

const auth = useAuthStore();
const app = useAppStore();
const { isDark } = useTheme();

const data = ref(null);
const loading = ref(true);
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
    const upcoming = data.value.overview.tasks_due_tomorrow;
    if (upcoming) return upcoming === 1 ? 'A task is due tomorrow. See your next steps below.' : upcoming + ' tasks are due tomorrow. See where to start below.';
    if (!remainingMinutes.value) return 'You’ve reached your study goal for this week.';
    if (data.value.learning.due_today) return 'You have flashcards ready. Start with a short review whenever you’re ready.';
    if (data.value.today_blocks.some(block => block.status === 'scheduled')) return 'You have study time planned today. See what’s on your schedule.';
    return data.value.overview.pending_tasks ? 'Pick one task below to give today a clear starting point.' : 'Add a task or plan some study time whenever you’re ready.';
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
    return Math.floor((goalMinutes.value - remainingMinutes.value) / goalMinutes.value * 100);
});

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
    loading.value = true;
    loadError.value = false;
    void app.fetchMilestones().catch(() => {});
    try {
        const res = await api.get('/dashboard');
        data.value = res.data;
        app.unreadCount = res.data.unread_notifications_count ?? app.unreadCount;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-6">
        <LoadingSkeleton v-if="loading" layout="dashboard" label="Getting your dashboard ready…" />
        <div v-else-if="loadError" class="panel p-5">
            <p role="alert" class="text-sm text-fg-secondary">Your dashboard couldn’t load.</p>
            <button type="button" class="btn-secondary mt-3" @click="load">Try again</button>
        </div>

        <template v-else-if="data">
            <header class="dashboard-intro flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="mb-1 text-sm text-fg-secondary">{{ dateLabel }}</p>
                    <h1 class="font-display text-3xl font-bold leading-tight text-fg sm:text-4xl">
                        {{ greeting }}, <span class="dashboard-greeting-name">{{ firstName }}</span>.
                    </h1>
                    <p class="mt-2 text-sm leading-relaxed text-fg-secondary">{{ supportingMessage }}</p>
                </div>
                <router-link to="/study-plan" class="btn-primary">
                    Study plan <ArrowRight class="size-4" aria-hidden="true" />
                </router-link>
            </header>

            <section class="panel p-4 sm:p-5" aria-labelledby="weekly-goal-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="rounded-lg tone-safe p-2"><Target class="size-5" aria-hidden="true" /></span>
                        <div>
                            <h2 id="weekly-goal-title" class="font-display font-semibold">Your weekly study goal</h2>
                            <p class="text-sm text-fg-secondary">{{ formatMinutes(data.overview.study_minutes_this_week) }} of {{ formatMinutes(goalMinutes) }} recorded</p>
                        </div>
                    </div>
                    <span class="font-display text-lg font-semibold text-accent">{{ goalProgress }}%</span>
                </div>
                <progress class="student-progress mt-3" :value="goalProgress" max="100" aria-labelledby="weekly-goal-title" />
                <div class="mt-2 flex flex-wrap justify-between gap-2 text-xs text-fg-secondary">
                    <p>{{ remainingMinutes ? formatMinutes(remainingMinutes) + ' to reach your goal' : 'You reached your goal this week.' }}</p>
                    <router-link to="/weekly-review" class="font-medium text-accent hover:underline">Weekly review</router-link>
                </div>
            </section>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <router-link to="/flashcards/practice" class="rounded-lg border tone-review px-4 py-3 hover:underline">
                    <BookOpen class="mb-1 size-4" aria-hidden="true" />
                    <strong class="block font-display text-xl">{{ data.learning.due_today }}</strong>
                    <span class="text-sm">Cards ready to review</span>
                </router-link>
                <router-link to="/weekly-review" class="rounded-lg border tone-warn px-4 py-3 hover:underline">
                    <CalendarClock class="mb-1 size-4" aria-hidden="true" />
                    <strong class="block font-display text-xl">{{ app.milestones?.study_days ?? '—' }}</strong>
                    <span class="block text-sm">Study days this month</span>
                    <span class="block text-xs">15 minutes or more</span>
                </router-link>
                <router-link to="/milestones" class="rounded-lg border tone-safe px-4 py-3 hover:underline">
                    <Trophy class="mb-1 size-4" aria-hidden="true" />
                    <strong class="block font-display text-xl">{{ app.milestones ? earnedCount : '—' }}</strong>
                    <span class="text-sm">Milestones unlocked</span>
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
                <button type="button" class="btn-ghost mb-3 !px-2" :disabled="updatingSetup" @click="hideSetup">Hide checklist</button>
            </details>
            <!-- Priority Task Queue (tududi-inspired flat list) + Subject Health -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-7 panel overflow-hidden flex flex-col">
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
                <section class="lg:col-span-5 panel p-5 flex flex-col">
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

            <!-- Bottom row: Task Status + Upcoming Deadlines + Recent Alerts -->
            <details class="panel px-4 sm:px-5">
                <summary class="cursor-pointer py-3 font-medium">Workload outlook</summary>
                <div class="pb-4 grid gap-4 lg:grid-cols-2">
                    <div class="space-y-2 text-sm text-fg-secondary">
                        <p><span class="inline-block rounded px-2 py-0.5 text-xs" :class="riskToneClass">{{ data.academic_risk.level }}</span></p>
                        <p>{{ data.academic_risk.explanation }}</p>
                        <p v-if="data.forecast_summary.has_availability_configured">
                            {{ formatMinutes(data.forecast_summary.estimated_workload_minutes) }} of work and {{ formatMinutes(data.forecast_summary.usable_capacity_minutes) }} available in the next seven days.
                        </p>
                        <router-link v-else to="/settings#availability" class="text-accent hover:underline">Set your study hours</router-link>
                        <p class="flex gap-3"><router-link to="/scenarios" class="text-accent hover:underline">What if?</router-link><router-link to="/exam-prep" class="text-accent hover:underline">Exam prep</router-link></p>
                    </div>
                    <div class="min-w-0">
                        <p class="mb-2 text-xs text-fg-secondary">Recent study time</p>
                        <div class="h-28"><Bar :data="weeklyStudyChart" :options="weeklyStudyOptions" aria-label="Recent study hours" /></div>
                    </div>
                </div>
            </details>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-4 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Task status</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-3">See how many tasks are open, overdue, or complete.</p>
                    <div class="h-52 flex items-center justify-center">
                        <Doughnut v-if="data.overview.total_tasks > 0" :data="statusChart" :options="statusOptions" />
                        <span v-else class="text-xs text-fg-muted">Add tasks to populate chart.</span>
                    </div>
                </section>

                <section class="lg:col-span-4 panel overflow-hidden">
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

                <section class="lg:col-span-4 panel overflow-hidden">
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
