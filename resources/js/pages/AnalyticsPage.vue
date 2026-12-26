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
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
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
const topicGaps = ref(null);
const recoveryHistory = ref(null);
const behaviorDays = ref(30);
const loading = ref(true);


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
    const days = behaviorDays.value;
    try {
        const res = await api.get('/analytics/behavior', { params: { days, include_learning: 0 } });
        if (days === behaviorDays.value) behavior.value = res.data;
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

async function load(silent = false) {
    const days = behaviorDays.value;
    const cacheKey = `analytics_${days}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        data.value = cached.data;
        behavior.value = cached.behavior;
        recommendations.value = cached.recommendations;
        topicGaps.value = cached.topicGaps;
        recoveryHistory.value = cached.recoveryHistory;
        loading.value = false;
    } else if (!silent || !data.value) {
        loading.value = true;
    }
    try {
        const [aRes, bRes, rRes, gRes, recRes] = await Promise.all([
            api.get('/analytics').then((response) => {
                data.value = response.data;
                loading.value = false;
                return response;
            }),
            api.get('/analytics/behavior', { params: { days, include_learning: 0 } }),
            api.get('/recommendations'),
            api.get('/learning-intelligence/gaps').catch(() => ({ data: { data: null } })),
            api.get('/recovery/history').catch(() => ({ data: null })),
        ]);
        data.value = aRes.data;
        if (days === behaviorDays.value) behavior.value = bRes.data;
        recommendations.value = rRes.data.data || [];
        topicGaps.value = gRes.data?.data || null;
        recoveryHistory.value = recRes.data?.data || null;
        app.setCached(cacheKey, {
            data: data.value,
            behavior: bRes.data,
            recommendations: recommendations.value,
            topicGaps: topicGaps.value,
            recoveryHistory: recoveryHistory.value,
        });
    } catch {
        if (!cached) app.toast('Failed to load analytics.', 'error');
    } finally {
        loading.value = false;
    }
}

async function dismissRecommendation(rec) {
    if (!rec?.recommendation_key) return;
    try {
        const { data: res } = await api.post('/recommendations/state', {
            recommendation_key: rec.recommendation_key,
            status: 'dismissed',
        });
        recommendations.value = recommendations.value.filter((r) => r.recommendation_key !== rec.recommendation_key);
        app.toast(res.message || 'Suggestion hidden.');
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not hide suggestion.'), 'error');
    }
}

onMounted(load);
useSyncRefresh(['tasks', 'sessions', 'reviewers', 'planner', 'learning', 'reflections'], () => load(true));
</script>

<template>
    <div class="space-y-5">
        <div>
            <h1 class="page-title text-fg">Analytics</h1>
            <p class="text-sm text-fg-secondary mt-0.5">Measured study activity alongside rule-based academic health indicators.</p>
        </div>

        <LoadingSkeleton v-if="loading" :rows="3" />

        <template v-else-if="data">
            <div class="panel px-5 py-4 fluid-grid [--grid-min:9rem]">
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
                    <div class="font-mono text-[11px] text-fg-muted mt-1">{{ data.academic_risk.score }}/100 workload score</div>
                </div>
            </div>

            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-7 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Study hours per week</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">Six-week logged trend.</p>
                    <div class="h-60"><Line :data="weeklyHoursChart" :options="baseAxisOpts" /></div>
                </section>

                <section class="@min-[50rem]/workspace:col-span-5 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Hours by subject</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">All-time distribution.</p>
                    <div class="h-60 flex items-center justify-center">
                        <Bar v-if="data.summary.total_study_hours > 0" :data="hoursBySubjectChart" :options="{ ...baseAxisOpts, plugins: { ...baseAxisOpts.plugins, legend: { display: false } } }" />
                        <span v-else class="text-xs text-fg-muted">Log study sessions to populate chart.</span>
                    </div>
                </section>

                <section class="@min-[50rem]/workspace:col-span-6 panel p-5">
                    <h2 class="font-display text-base font-semibold text-fg">Tasks by subject</h2>
                    <p class="text-xs text-fg-muted mt-0.5 mb-4">Completed vs pending.</p>
                    <div class="h-60"><Bar :data="tasksBySubjectChart" :options="stackedOpts" /></div>
                </section>

                <section class="@min-[50rem]/workspace:col-span-6 panel p-5">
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
                <div class="fluid-grid [--grid-min:8rem] text-sm">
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
                            {{ data.planning.block_completion_rate === null ? 'Not enough activity yet' : `${data.planning.block_completion_rate}%` }}
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="recoveryHistory?.outcomes" class="panel px-5 py-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Catch-up results</h2>
                    <router-link to="/recovery" class="text-[11px] font-medium text-accent hover:underline">Open schedule recovery</router-link>
                </div>
                <div class="fluid-grid [--grid-min:8rem] text-sm">
                    <div>
                        <div class="text-xs text-fg-muted">Plans used</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ recoveryHistory.outcomes.plans_accepted }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Done / upcoming</div>
                        <div class="font-mono font-semibold text-accent mt-0.5">
                            {{ recoveryHistory.outcomes.recovery_blocks_completed }} / {{ recoveryHistory.outcomes.recovery_blocks_pending }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Time moved</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ formatMinutes(recoveryHistory.outcomes.workload_rescheduled_minutes) }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Deadlines met</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ recoveryHistory.outcomes.deadlines_recovered }}</div>
                    </div>
                </div>
            </section>

            <section v-if="data.learning" class="panel px-5 py-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Flashcard progress (last 30 days)</h2>
                    <router-link to="/flashcards?tab=retention" class="text-[11px] font-medium text-accent hover:underline">See flashcard progress</router-link>
                </div>
                <div class="fluid-grid [--grid-min:8rem] text-sm">
                    <div>
                        <div class="text-xs text-fg-muted">Self-rated recall</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ data.learning.recall_success_label }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Scheduled reviews / extra practice</div>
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
                        <h2 class="font-display text-base font-semibold text-fg">Study habits</h2>
                        <p class="text-xs text-fg-muted mt-0.5">Observable records only — no inferred personality or grade predictions.</p>
                    </div>
                    <select v-model.number="behaviorDays" @change="loadBehavior" aria-label="Behavior reporting period" class="input-field w-auto! py-1.5! text-xs">
                        <option :value="14">Last 14 days</option>
                        <option :value="30">Last 30 days</option>
                        <option :value="90">Last 90 days</option>
                    </select>
                </div>

                <div class="fluid-grid [--grid-min:8rem] text-sm pt-2 border-t border-line">
                    <div>
                        <div class="text-xs text-fg-muted">Study consistency</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">{{ behavior.consistency.consistency_percent }}%</div>
                        <div class="text-[11px] text-fg-muted">{{ behavior.consistency.active_study_days }} / {{ behavior.consistency.elapsed_days }} active days</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">On-time completion</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ behavior.completion_patterns.on_time_rate_percent === null ? 'Not enough activity yet' : `${behavior.completion_patterns.on_time_rate_percent}%` }}
                        </div>
                        <div class="text-[11px] text-fg-muted">{{ behavior.completion_patterns.within_24h_count }} finished within one day of the deadline</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Planned vs actual (linked)</div>
                        <div class="font-mono font-semibold text-fg mt-0.5">
                            {{ behavior.planned_vs_actual.ratio_percent === null ? 'Not enough activity yet' : `${behavior.planned_vs_actual.ratio_percent}%` }}
                        </div>
                        <div class="text-[11px] text-fg-muted">{{ formatMinutes(behavior.planned_vs_actual.actual_linked_minutes) }} tied to the plan · {{ formatMinutes(behavior.planned_vs_actual.unlinked_minutes) }} studied outside the plan</div>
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
                    <div class="grid grid-cols-7 @min-[18rem]/workspace:grid-cols-14 @min-[36rem]/workspace:grid-cols-28 gap-1" role="img" :aria-label="`28-day study activity heatmap showing ${behavior.consistency.heatmap_28d.filter((d) => d.minutes > 0).length} active days`">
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
                        Not enough activity yet — at least {{ behavior.effort_estimation.min_sample_size }} comparable completed tasks with effort estimates and linked study sessions are required per task type (currently {{ behavior.effort_estimation.comparable_tasks_total }} total).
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
                        <div class="flex items-center gap-2 shrink-0 self-start sm:self-auto">
                            <router-link :to="rec.action_url" class="btn-secondary py-1.5! px-3! text-xs!">{{ rec.action_label }}</router-link>
                            <button
                                v-if="rec.recommendation_key"
                                type="button"
                                class="btn-ghost text-xs!"
                                @click="dismissRecommendation(rec)"
                            >
                                Hide
                            </button>
                        </div>
                    </li>
                </ul>
            </section>

            <section class="panel p-5">
                <h2 class="font-display text-base font-semibold text-fg mb-4">Subject progress</h2>
                <div class="fluid-grid">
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

            <section class="panel flex flex-wrap items-center justify-between gap-3 p-5">
                <div>
                    <h2 class="font-display text-base font-semibold">Topic mastery &amp; knowledge gaps</h2>
                    <p class="text-sm text-fg-secondary">
                        <template v-if="topicGaps">
                            {{ topicGaps.gaps.length }} topic{{ topicGaps.gaps.length === 1 ? '' : 's' }} needing practice ·
                            {{ topicGaps.improving_topics.length }} improving ·
                            {{ topicGaps.counts.performing_well }} performing well
                        </template>
                        <template v-else>Inspect topic-level retention, confidence mismatches, and mastery history.</template>
                    </p>
                </div>
                <router-link to="/learning-intelligence" class="btn-secondary">Open Learning Intelligence</router-link>
            </section>

            <section class="panel flex flex-wrap items-center justify-between gap-3 p-5">
                <div>
                    <h2 class="font-display text-base font-semibold">Milestones</h2>
                    <p class="text-sm text-fg-secondary">{{ data.achievements.filter(item => item.unlocked).length }} of {{ data.achievements.length }} unlocked</p>
                </div>
                <router-link to="/milestones" class="btn-secondary">See your milestones</router-link>
            </section>
        </template>
    </div>
</template>
