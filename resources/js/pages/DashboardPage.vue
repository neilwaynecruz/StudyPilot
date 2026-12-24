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
    AlertTriangle,
    Plus,
    CalendarClock,
    Bell,
} from 'lucide-vue-next';
import api from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import {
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

const greeting = computed(() => {
    const h = new Date().getHours();
    if (h < 12) return 'Good morning';
    if (h < 18) return 'Good afternoon';
    return 'Good evening';
});

const firstName = computed(() => auth.user?.name?.split(' ')[0] || 'Student');

const dateStamp = computed(() => {
    const now = new Date();
    return {
        month: now.toLocaleDateString('en-US', { month: 'short' }),
        day: now.getDate(),
    };
});

const riskToneClass = computed(() => {
    const level = data.value?.academic_risk?.level;
    if (level === 'Critical Week') return 'tone-danger';
    if (level === 'High Risk') return 'tone-orange';
    if (level === 'Moderate Risk') return 'tone-warn';
    return 'tone-safe';
});

const goalProgress = computed(() => {
    const hrs = data.value?.overview?.study_hours_this_week || 0;
    const goal = data.value?.overview?.weekly_study_goal_hours || 15;
    return Math.min(100, Math.round((hrs / Math.max(1, goal)) * 100));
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
    try {
        const res = await api.get('/dashboard');
        data.value = res.data;
        app.unreadCount = res.data.unread_notifications_count ?? app.unreadCount;
    } catch {
        app.toast('Failed to load dashboard.', 'error');
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-6">
        <LoadingSkeleton v-if="loading" :rows="3" />

        <template v-else-if="data">
            <!-- Editorial Overview Strip (inspired by LifePath calm header) -->
            <section class="panel p-5 sm:p-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center">
                    <!-- Date tile + greeting + remaining count -->
                    <div class="lg:col-span-5 flex items-center gap-4">
                        <div class="w-14 h-16 rounded-[10px] border border-line bg-canvas flex flex-col items-center justify-center shrink-0">
                            <span class="text-[10px] font-medium text-fg-muted uppercase tracking-wide">{{ dateStamp.month }}</span>
                            <span class="font-display text-2xl font-bold text-fg leading-none mt-0.5">{{ dateStamp.day }}</span>
                        </div>
                        <div class="min-w-0">
                            <h1 class="font-display text-xl sm:text-2xl font-bold text-fg truncate">
                                {{ greeting }}, {{ firstName }}.
                            </h1>
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mt-1">
                                <span class="font-display text-2xl font-bold text-fg leading-none">{{ data.overview.pending_tasks }}</span>
                                <span class="text-xs text-fg-secondary">
                                    active {{ data.overview.pending_tasks === 1 ? 'task' : 'tasks' }}
                                    <template v-if="data.overview.overdue_tasks > 0">
                                        · <span class="font-semibold text-[var(--tone-danger-fg)]">{{ data.overview.overdue_tasks }} overdue</span>
                                    </template>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Mini 7-day study bar chart -->
                    <div class="lg:col-span-4 lg:border-l lg:border-line lg:pl-6">
                        <div class="flex items-center justify-between text-xs mb-2">
                            <span class="font-medium text-fg-secondary">Study time this week</span>
                            <span class="font-mono font-semibold text-fg">{{ data.overview.study_hours_this_week }}h / {{ data.overview.weekly_study_goal_hours }}h</span>
                        </div>
                        <div class="h-24">
                            <Bar :data="weeklyStudyChart" :options="weeklyStudyOptions" />
                        </div>
                    </div>

                    <!-- Completion progress + primary CTA -->
                    <div class="lg:col-span-3 lg:border-l lg:border-line lg:pl-6 space-y-3">
                        <div class="flex items-baseline justify-between">
                            <span class="font-display text-3xl font-bold text-fg leading-none">{{ data.overview.completion_rate }}%</span>
                            <span class="text-xs text-fg-muted">{{ data.overview.completed_tasks }}/{{ data.overview.total_tasks }} done</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-muted overflow-hidden">
                            <div class="h-full rounded-full bg-accent transition-all duration-500" :style="{ width: `${data.overview.completion_rate}%` }" />
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-fg-muted">
                            <span>Weekly goal</span>
                            <span class="font-mono">{{ goalProgress }}%</span>
                        </div>
                    </div>
                </div>

                <!-- Quiet inline Academic Risk row -->
                <div class="mt-5 pt-4 border-t border-line flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start sm:items-center gap-2.5 text-xs sm:text-[13px] min-w-0">
                        <span class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-semibold shrink-0" :class="riskToneClass">
                            <AlertTriangle v-if="data.academic_risk.score >= 52" class="w-3 h-3" aria-hidden="true" />
                            {{ data.academic_risk.level }} · {{ data.academic_risk.score }}/100
                        </span>
                        <span class="text-fg-secondary truncate sm:whitespace-normal">{{ data.academic_risk.explanation }}</span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <router-link to="/tasks" class="btn-secondary !py-1.5 !text-xs">
                            <Plus class="w-3.5 h-3.5" aria-hidden="true" />
                            Tasks
                        </router-link>
                        <router-link to="/study-plan" class="btn-primary !py-1.5 !text-xs">
                            Study plan
                        </router-link>
                    </div>
                </div>

                <!-- Concise today's schedule & capacity forecast row -->
                <div v-if="data.forecast_summary" class="mt-3 pt-3 border-t border-line flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2 text-fg-secondary">
                        <span class="font-medium text-fg">7-day forecast:</span>
                        <span
                            class="rounded px-1.5 py-0.5 text-[10.5px] font-semibold"
                            :class="data.forecast_summary.classification === 'Overloaded' ? 'tone-danger' : data.forecast_summary.classification === 'Limited Flexibility' ? 'tone-warn' : data.forecast_summary.classification === 'Manageable' ? 'tone-safe' : 'tone-neutral'"
                        >
                            {{ data.forecast_summary.classification }}
                            <template v-if="data.forecast_summary.utilization_percent !== null"> · {{ data.forecast_summary.utilization_percent }}%</template>
                        </span>
                        <span v-if="data.forecast_summary.shortfalls_count > 0" class="text-[var(--tone-danger-fg)] font-medium">
                            {{ data.forecast_summary.shortfalls_count }} deadline shortfall{{ data.forecast_summary.shortfalls_count === 1 ? '' : 's' }}
                        </span>
                    </div>
                    <span class="font-mono text-[11px] text-fg-muted">
                        <template v-if="data.today_blocks?.length">{{ data.today_blocks.length }} block{{ data.today_blocks.length === 1 ? '' : 's' }} today</template>
                        <template v-else-if="!data.forecast_summary.has_availability_configured">
                            <router-link to="/settings#availability" class="text-accent hover:underline font-sans font-medium">Set availability</router-link>
                        </template>
                        <template v-else>No blocks scheduled today</template>
                    </span>
                </div>

                <!-- Concise active recall & exam prep strip -->
                <div v-if="data.learning" class="mt-2.5 pt-2.5 border-t border-line flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-fg-secondary">
                        <span>
                            <strong class="text-fg font-mono">{{ data.learning.due_today }}</strong> flashcard{{ data.learning.due_today === 1 ? '' : 's' }} in daily queue
                        </span>
                        <span v-if="data.learning.overdue_reviews > 0" class="text-[var(--tone-danger-fg)] font-medium">
                            {{ data.learning.overdue_reviews }} overdue
                        </span>
                        <span v-if="data.learning.upcoming_exams_count > 0" class="text-fg-muted">
                            · {{ data.learning.upcoming_exams_count }} upcoming exam{{ data.learning.upcoming_exams_count === 1 ? '' : 's' }}
                        </span>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <router-link to="/scenarios" class="text-fg-secondary hover:text-fg font-medium">Simulator</router-link>
                        <router-link to="/weekly-review" class="text-fg-secondary hover:text-fg font-medium">Weekly review</router-link>
                        <router-link v-if="data.learning.upcoming_exams_count > 0" to="/exam-prep" class="text-fg-secondary hover:text-fg font-medium">Exam prep</router-link>
                        <router-link to="/flashcards/practice" class="text-accent hover:underline font-medium">Start recall</router-link>
                    </div>
                </div>
            </section>

            <!-- Priority Task Queue (tududi-inspired flat list) + Subject Health -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-7 panel overflow-hidden flex flex-col">
                    <div class="px-5 py-4 border-b border-line flex items-center justify-between gap-3">
                        <div>
                            <h2 class="font-display text-base font-semibold text-fg">Recommended next</h2>
                            <p class="text-xs text-fg-muted mt-0.5">Ranked by deadline, difficulty, progress, and priority score.</p>
                        </div>
                        <router-link to="/study-plan" class="text-xs font-medium text-accent hover:underline inline-flex items-center gap-1 shrink-0">
                            Full plan <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                        </router-link>
                    </div>

                    <div v-if="data.today_priorities.length === 0" class="px-5 py-12 text-center text-sm text-fg-muted">
                        No active tasks yet.
                        <router-link to="/tasks" class="text-accent font-medium hover:underline">Add your first task</router-link>.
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
                            <h2 class="font-display text-base font-semibold text-fg">Subject health</h2>
                            <p class="text-xs text-fg-muted mt-0.5">Lowest scores appear first.</p>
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
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-4 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Task status</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-3">Distribution across all coursework.</p>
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
