<script setup>
import { ref, computed, onMounted } from 'vue';
import { Bar, Line } from 'vue-chartjs';
import {
    Chart as ChartJS,
    Title,
    Tooltip,
    Legend,
    BarElement,
    LineElement,
    PointElement,
    CategoryScale,
    LinearScale,
    Filler,
} from 'chart.js';
import { Trophy, CheckCircle2, Flame, ShieldCheck, BookOpen, Sparkles, Lock } from 'lucide-vue-next';
import api from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import { formatMinutes, healthBarColor, chartThemeColors } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

ChartJS.register(Title, Tooltip, Legend, BarElement, LineElement, PointElement, CategoryScale, LinearScale, Filler);

const app = useAppStore();
const { isDark } = useTheme();
const data = ref(null);
const behavior = ref(null);
const recommendations = ref([]);
const behaviorDays = ref(30);
const loading = ref(true);

const iconMap = {
    'check-circle': CheckCircle2,
    trophy: Trophy,
    flame: Flame,
    'shield-check': ShieldCheck,
    'book-open': BookOpen,
    sparkles: Sparkles,
};

const palette = computed(() => chartThemeColors(isDark.value));

const weeklyHoursChart = computed(() => {
    const items = data.value?.weekly_trend || [];
    const c = palette.value;
    return {
        labels: items.map((w) => w.label),
        datasets: [
            {
                label: 'Study hours',
                data: items.map((w) => w.hours),
                borderColor: c.accent,
                backgroundColor: c.accentSoft,
                fill: true,
                tension: 0.35,
                pointBackgroundColor: c.accent,
                pointRadius: 3.5,
            },
        ],
    };
});

const overdueTrendChart = computed(() => {
    const items = data.value?.weekly_trend || [];
    const c = palette.value;
    return {
        labels: items.map((w) => w.label),
        datasets: [
            {
                label: 'Overdue tasks',
                data: items.map((w) => w.overdue_count),
                backgroundColor: c.danger,
                borderRadius: 5,
                maxBarThickness: 28,
            },
        ],
    };
});

const tasksBySubjectChart = computed(() => {
    const items = data.value?.tasks_by_subject || [];
    const c = palette.value;
    return {
        labels: items.map((s) => s.code),
        datasets: [
            { label: 'Completed', data: items.map((s) => s.completed_tasks), backgroundColor: c.accent, borderRadius: 4 },
            { label: 'Pending', data: items.map((s) => s.pending_tasks), backgroundColor: c.muted, borderRadius: 4 },
        ],
    };
});

const hoursBySubjectChart = computed(() => {
    const items = data.value?.tasks_by_subject || [];
    return {
        labels: items.map((s) => s.code),
        datasets: [
            {
                label: 'Hours',
                data: items.map((s) => s.study_hours),
                backgroundColor: items.map((s) => s.color),
                borderRadius: 5,
                maxBarThickness: 32,
            },
        ],
    };
});

const baseAxisOpts = computed(() => {
    const c = palette.value;
    return {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 }, color: c.text } },
            tooltip: { backgroundColor: c.tooltipBg, titleColor: c.tooltipFg, bodyColor: c.tooltipFg, padding: 9, cornerRadius: 8 },
        },
        scales: {
            y: { beginAtZero: true, grid: { color: c.grid }, ticks: { color: c.tick, font: { size: 11 } }, border: { display: false } },
            x: { grid: { display: false }, ticks: { color: c.tick, font: { size: 11 } }, border: { display: false } },
        },
    };
});

const stackedOpts = computed(() => ({
    ...baseAxisOpts.value,
    scales: {
        ...baseAxisOpts.value.scales,
        x: { ...baseAxisOpts.value.scales.x, stacked: true },
        y: { ...baseAxisOpts.value.scales.y, stacked: true },
    },
}));

async function loadBehavior() {
    try {
        const res = await api.get('/analytics/behavior', { params: { days: behaviorDays.value } });
        behavior.value = res.data;
    } catch {
        // leave existing view intact
    }
}

function heatCellClass(minutes) {
    if (minutes >= 90) return 'bg-accent';
    if (minutes >= 45) return 'bg-accent/65';
    if (minutes > 0) return 'bg-accent/30';
    return 'bg-muted';
}

async function load() {
    loading.value = true;
    try {
        const [aRes, bRes, rRes] = await Promise.all([
            api.get('/analytics'),
            api.get('/analytics/behavior', { params: { days: behaviorDays.value } }),
            api.get('/recommendations'),
        ]);
        data.value = aRes.data;
        behavior.value = bRes.data;
        recommendations.value = rRes.data.data || [];
    } catch {
        app.toast('Failed to load analytics.', 'error');
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-5">
        <div>
            <h1 class="font-display text-2xl font-bold text-fg">Analytics</h1>
            <p class="text-sm text-fg-secondary mt-0.5">Measured study activity alongside rule-based academic health indicators.</p>
        </div>

        <LoadingSkeleton v-if="loading" :rows="3" />

        <template v-else-if="data">
            <div class="panel px-5 py-4 grid grid-cols-2 lg:grid-cols-4 gap-4 divide-y lg:divide-y-0 lg:divide-x divide-line">
                <div class="lg:pr-5">
                    <div class="text-xs text-fg-muted">Completion rate</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ data.summary.completion_rate }}%</div>
                    <div class="text-[11px] text-fg-muted">{{ data.summary.completed_tasks }}/{{ data.summary.total_tasks }} tasks</div>
                </div>
                <div class="pt-3 lg:pt-0 lg:px-5">
                    <div class="text-xs text-fg-muted">Study time (week)</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ data.summary.weekly_study_hours }}h</div>
                    <div class="text-[11px] text-fg-muted">Avg {{ formatMinutes(data.summary.avg_daily_minutes_week) }}/day</div>
                </div>
                <div class="pt-3 lg:pt-0 lg:px-5">
                    <div class="text-xs text-fg-muted">Weak topics</div>
                    <div class="font-display text-2xl font-bold mt-0.5" :class="data.summary.weak_topics_count > 0 ? 'text-[var(--tone-review-fg)]' : 'text-accent'">
                        {{ data.summary.weak_topics_count }}
                    </div>
                    <div class="text-[11px] text-fg-muted">of {{ data.summary.reviewers_count }} reviewers</div>
                </div>
                <div class="pt-3 lg:pt-0 lg:pl-5">
                    <div class="text-xs text-fg-muted">Academic risk</div>
                    <div class="mt-1.5"><StatusBadge :label="data.academic_risk.level" /></div>
                    <div class="font-mono text-[11px] text-fg-muted mt-1">{{ data.academic_risk.score }}/100 (rule-based)</div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-7 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Study hours per week</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">Six-week logged trend.</p>
                    <div class="h-60"><Line :data="weeklyHoursChart" :options="baseAxisOpts" /></div>
                </section>

                <section class="lg:col-span-5 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Hours by subject</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">All-time distribution.</p>
                    <div class="h-60 flex items-center justify-center">
                        <Bar v-if="data.summary.total_study_hours > 0" :data="hoursBySubjectChart" :options="{ ...baseAxisOpts, plugins: { ...baseAxisOpts.plugins, legend: { display: false } } }" />
                        <span v-else class="text-xs text-fg-muted">Log study sessions to populate chart.</span>
                    </div>
                </section>

                <section class="lg:col-span-6 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Tasks by subject</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">Completed vs pending.</p>
                    <div class="h-60"><Bar :data="tasksBySubjectChart" :options="stackedOpts" /></div>
                </section>

                <section class="lg:col-span-6 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Overdue trend</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">Tasks missed or finished past due date.</p>
                    <div class="h-60"><Bar :data="overdueTrendChart" :options="baseAxisOpts" /></div>
                </section>
            </div>

            <section v-if="data.planning" class="panel px-5 py-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Planning execution</h2>
                    <span class="text-[11px] text-fg-muted">Actual study sessions are tracked separately from planned minutes (no double-counting).</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                    <div>
                        <div class="text-xs text-fg-muted">Planned blocks</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ formatMinutes(data.planning.planned_minutes) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Actual logged</div>
                        <div class="font-mono font-semibold text-accent mt-0.5">{{ formatMinutes(data.planning.actual_minutes) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Completed / missed</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ data.planning.completed_blocks }} / {{ data.planning.missed_blocks }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Block completion rate</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ data.planning.block_completion_rate === null ? 'Insufficient data' : `${data.planning.block_completion_rate}%` }}
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="data.learning" class="panel px-5 py-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Recall & retention (30d)</h2>
                    <router-link to="/flashcards?tab=retention" class="text-[11px] font-medium text-accent hover:underline">Open flashcards retention</router-link>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                    <div>
                        <div class="text-xs text-fg-muted">Self-rated recall</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ data.learning.recall_success_label }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Scheduled / practice</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ data.learning.scheduled_reviews_30d }} / {{ data.learning.free_practice_reviews_30d }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Due / overdue cards</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ data.learning.due_now }} / {{ data.learning.overdue_count }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Active cards</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ data.learning.total_active_cards }}</div>
                    </div>
                </div>
            </section>

            <!-- Phase 6C Behavioral Analytics, Heatmap & Effort Estimation -->
            <section v-if="behavior" class="panel p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="font-display text-base font-semibold text-fg">Study behavior & consistency</h2>
                        <p class="text-xs text-fg-muted mt-0.5">Observable records only — no inferred personality or grade predictions.</p>
                    </div>
                    <select v-model.number="behaviorDays" @change="loadBehavior" aria-label="Behavior reporting period" class="input-field !w-auto !py-1.5 text-xs">
                        <option :value="14">Last 14 days</option>
                        <option :value="30">Last 30 days</option>
                        <option :value="90">Last 90 days</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm pt-2 border-t border-line">
                    <div>
                        <div class="text-xs text-fg-muted">Study consistency</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ behavior.consistency.consistency_percent }}%</div>
                        <div class="text-[11px] text-fg-muted">{{ behavior.consistency.active_study_days }} / {{ behavior.consistency.elapsed_days }} active days</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">On-time completion</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ behavior.completion_patterns.on_time_rate_percent === null ? 'Insufficient data' : `${behavior.completion_patterns.on_time_rate_percent}%` }}
                        </div>
                        <div class="text-[11px] text-fg-muted">{{ behavior.completion_patterns.within_24h_count }} finished ≤24h before due</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Planned vs actual (linked)</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ behavior.planned_vs_actual.ratio_percent === null ? 'Insufficient data' : `${behavior.planned_vs_actual.ratio_percent}%` }}
                        </div>
                        <div class="text-[11px] text-fg-muted">{{ formatMinutes(behavior.planned_vs_actual.actual_linked_minutes) }} linked · {{ formatMinutes(behavior.planned_vs_actual.unlinked_minutes) }} unlinked</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Weekly goal attainment</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ behavior.consistency.weekly_goal_attainment_percent === null ? '—' : `${behavior.consistency.weekly_goal_attainment_percent}%` }}
                        </div>
                        <div class="text-[11px] text-fg-muted">{{ formatMinutes(behavior.consistency.week_minutes) }} this week</div>
                    </div>
                </div>

                <!-- 28-day study activity heatmap -->
                <div class="space-y-2 pt-2">
                    <div class="flex items-center justify-between text-xs text-fg-muted">
                        <span>28-day study activity</span>
                        <span>{{ behavior.consistency.heatmap_28d.filter((d) => d.minutes > 0).length }} active day(s)</span>
                    </div>
                    <div class="grid grid-cols-14 sm:grid-cols-28 gap-1" role="img" :aria-label="`28-day study activity heatmap showing ${behavior.consistency.heatmap_28d.filter((d) => d.minutes > 0).length} active days`">
                        <div
                            v-for="cell in behavior.consistency.heatmap_28d"
                            :key="cell.date"
                            class="h-4 rounded-[3px] transition-colors"
                            :class="heatCellClass(cell.minutes)"
                            :title="`${cell.label}: ${formatMinutes(cell.minutes)}`"
                        />
                    </div>
                </div>

                <!-- Effort-estimation insights -->
                <div class="pt-3 border-t border-line space-y-1.5 text-xs">
                    <div class="font-semibold text-fg">Historical effort-estimation insights</div>
                    <p v-if="!behavior.effort_estimation.has_sufficient_data" class="text-fg-muted">
                        Insufficient data — at least {{ behavior.effort_estimation.min_sample_size }} comparable completed tasks with effort estimates and linked study sessions are required per task type (currently {{ behavior.effort_estimation.comparable_tasks_total }} total).
                    </p>
                    <ul v-else class="list-disc pl-5 space-y-0.5 text-fg-secondary">
                        <li v-for="g in behavior.effort_estimation.by_task_type" :key="g.task_type">{{ g.suggestion }}</li>
                    </ul>
                </div>

                <ul v-if="behavior.patterns?.length" class="pt-2 border-t border-line list-disc pl-5 space-y-0.5 text-xs text-fg-secondary">
                    <li v-for="(pat, i) in behavior.patterns" :key="i">{{ pat }}</li>
                </ul>
            </section>

            <!-- Centralized Recommendations -->
            <section v-if="recommendations.length" class="panel p-5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-display text-base font-semibold text-fg">Actionable recommendations</h2>
                    <router-link to="/weekly-review" class="text-xs font-medium text-accent hover:underline">Open weekly review</router-link>
                </div>
                <ul class="divide-y divide-line">
                    <li v-for="rec in recommendations" :key="`${rec.type}-${rec.title}`" class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-fg">{{ rec.title }}</div>
                            <p class="text-xs text-fg-secondary mt-0.5">{{ rec.explanation }} <span class="text-fg-muted">({{ rec.evidence }})</span></p>
                        </div>
                        <router-link :to="rec.action_url" class="btn-secondary !py-1.5 !px-3 !text-xs shrink-0 self-start sm:self-auto">{{ rec.action_label }}</router-link>
                    </li>
                </ul>
            </section>

            <section class="panel p-5">
                <h2 class="font-display text-base font-semibold text-fg mb-4">Subject health</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <router-link v-for="s in data.subject_health" :key="s.id" :to="`/subjects/${s.id}`" class="rounded-[10px] border border-line bg-canvas p-4 hover:border-line-strong transition">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-xs text-fg-muted">{{ s.code }}</span>
                            <StatusBadge :label="s.health.label" />
                        </div>
                        <div class="font-display font-semibold text-sm text-fg mt-1 truncate">{{ s.name }}</div>
                        <div class="mt-2.5 flex items-center gap-2">
                            <div class="flex-1 h-1.5 rounded-full bg-muted overflow-hidden">
                                <div class="h-full rounded-full" :style="{ width: `${s.health.score ?? 0}%`, backgroundColor: healthBarColor(s.health.label) }" />
                            </div>
                            <span class="font-mono text-xs font-semibold text-fg">{{ s.health.score === null ? '—' : `${s.health.score}%` }}</span>
                        </div>
                    </router-link>
                </div>
            </section>

            <section class="panel p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-display text-base font-semibold text-fg">Milestones</h2>
                    <span class="font-mono text-xs text-fg-muted">{{ data.achievements.filter((a) => a.unlocked).length }}/{{ data.achievements.length }} unlocked</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div
                        v-for="ach in data.achievements"
                        :key="ach.slug"
                        class="rounded-[10px] border p-3.5 flex items-start gap-3"
                        :class="ach.unlocked ? 'border-accent-border bg-accent-soft/50' : 'border-line bg-canvas opacity-65'"
                    >
                        <div
                            class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0"
                            :class="ach.unlocked ? 'bg-accent text-accent-fg' : 'bg-subtle text-fg-muted'"
                        >
                            <component :is="ach.unlocked ? (iconMap[ach.icon] || Trophy) : Lock" class="w-4 h-4" aria-hidden="true" />
                        </div>
                        <div>
                            <div class="text-sm font-semibold text-fg">{{ ach.title }}</div>
                            <p class="text-xs text-fg-secondary mt-0.5">{{ ach.description }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </template>
    </div>
</template>
