<script setup>
import { ref, computed, onMounted } from 'vue';
import {
    LifeBuoy,
    RefreshCw,
    CheckCircle2,
    Clock,
    AlertCircle,
    ArrowRight,
    Check,
    X,
    CalendarClock,
    SlidersHorizontal,
} from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatClockRange, formatMinutes, formatShortDate } from '@/lib/format';
import ScheduleComparison from '@/components/ScheduleComparison.vue';
import RecoveryApprovalDialog from '@/components/RecoveryApprovalDialog.vue';
import RecoveryHistory from '@/components/RecoveryHistory.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const app = useAppStore();

const activeTab = ref('plan'); // plan | history
const days = ref(7);
const loading = ref(true);
const loadError = ref(false);
const comparing = ref(false);

const assessment = ref(null);
const strategies = ref(null);
const selectedStrategy = ref('balanced');
const editedBlocks = ref(null);
const historyData = ref({ outcomes: null, history: [] });

const approvalOpen = ref(false);
const applying = ref(false);
const approvalError = ref('');
const staleConflict = ref(false);
const rejecting = ref(false);
const resolvingBlockId = ref(null);

const strategyOrder = ['balanced', 'deadline_first', 'light', 'focused'];

const currentPlan = computed(() => strategies.value?.[selectedStrategy.value] || null);

const statusTone = computed(() => {
    const s = assessment.value?.status;
    if (s === 'on_track') return 'tone-safe';
    if (s === 'needs_rescheduling' || s === 'recovery_recommended') return 'tone-warn';
    if (s === 'high_workload' || s === 'deadline_at_risk') return 'tone-orange';
    return 'tone-neutral';
});

const capacityPercent = computed(() => {
    const u = assessment.value?.summary?.utilization_percent;
    if (u === null || u === undefined) return 0;
    return Math.min(100, Math.round(u));
});

function genIdemKey() {
    if (window.crypto?.randomUUID) return `rec-${window.crypto.randomUUID().slice(0, 28)}`;
    return `rec-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

async function fetchAll(keepStrategy = false, silent = false) {
    const cacheKey = `recovery_${days.value}`;
    const cached = !keepStrategy ? app.getCached(cacheKey) : null;
    if (cached) {
        assessment.value = cached.assessment;
        strategies.value = cached.strategies;
        selectedStrategy.value = cached.recommended_strategy || 'balanced';
        historyData.value = cached.historyData;
        loading.value = false;
    } else if (!silent || !assessment.value) {
        loading.value = true;
    }
    loadError.value = false;
    staleConflict.value = false;
    editedBlocks.value = null;
    try {
        const [compRes, histRes] = await Promise.all([
            api.post('/recovery/preview', { days: days.value, compare_all: true }),
            api.get('/recovery/history'),
        ]);
        const payload = compRes.data.data;
        assessment.value = payload.assessment;
        strategies.value = payload.strategies;
        if (!keepStrategy) {
            selectedStrategy.value = payload.recommended_strategy || 'balanced';
        }
        historyData.value = histRes.data.data || { outcomes: null, history: [] };
        app.setCached(cacheKey, {
            assessment: assessment.value,
            strategies: strategies.value,
            recommended_strategy: payload.recommended_strategy,
            historyData: historyData.value,
        });
    } catch {
        if (!cached) {
            loadError.value = true;
            app.toast('Could not load Recovery Assistant.', 'error');
        }
    } finally {
        loading.value = false;
    }
}

async function refreshPreviews() {
    comparing.value = true;
    staleConflict.value = false;
    editedBlocks.value = null;
    try {
        const { data } = await api.post('/recovery/preview', { days: days.value, compare_all: true });
        assessment.value = data.data.assessment;
        strategies.value = data.data.strategies;
        app.toast('Recovery options recalculated.');
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not recalculate recovery options.'), 'error');
    } finally {
        comparing.value = false;
    }
}

function selectStrategy(key) {
    selectedStrategy.value = key;
    editedBlocks.value = null;
    approvalError.value = '';
}

async function resolveMissedBlock(block, action) {
    resolvingBlockId.value = block.id;
    try {
        const { data } = await api.post(`/recovery/blocks/${block.id}/resolve`, { action });
        app.toast(data.message);
        await fetchAll(true);
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not update block.'), 'error');
    } finally {
        resolvingBlockId.value = null;
    }
}

async function applyPlan(note) {
    if (!currentPlan.value) return;
    applying.value = true;
    approvalError.value = '';
    try {
        const payload = {
            strategy: selectedStrategy.value,
            days: days.value,
            fingerprint: currentPlan.value.schedule_fingerprint,
            idempotency_key: genIdemKey(),
            reason: note || undefined,
            edited_blocks: editedBlocks.value || undefined,
        };
        const { data } = await api.post('/recovery/accept', payload);
        approvalOpen.value = false;
        app.toast(data.message || 'Recovery plan applied.');
        await fetchAll(false);
    } catch (e) {
        if (e?.response?.status === 409) {
            approvalOpen.value = false;
            staleConflict.value = true;
            app.toast('Your schedule changed since this preview was generated. Recalculate to review fresh options.', 'error');
        } else {
            approvalError.value = extractErrorMessage(e, 'Could not apply recovery plan.');
        }
    } finally {
        applying.value = false;
    }
}

async function rejectPlan() {
    if (!currentPlan.value) return;
    rejecting.value = true;
    try {
        const { data } = await api.post('/recovery/reject', {
            strategy: selectedStrategy.value,
            days: days.value,
            fingerprint: currentPlan.value.schedule_fingerprint,
            reason: `Declined ${currentPlan.value.strategy_label} preview.`,
        });
        app.toast(data.message || 'Kept your existing schedule.');
        const histRes = await api.get('/recovery/history');
        historyData.value = histRes.data.data || historyData.value;
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not record decision.'), 'error');
    } finally {
        rejecting.value = false;
    }
}

onMounted(() => fetchAll(false));
useSyncRefresh(['planner', 'tasks', 'sessions', 'learning'], () => fetchAll(true, true), {
    skipWhen: () => Boolean(editedBlocks.value),
});
</script>

<template>
    <div class="space-y-6">
        <!-- Editorial Header -->
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div class="min-w-0">
                <h1 class="page-title text-fg">Schedule recovery</h1>
                <p class="text-sm text-fg-secondary mt-1 max-w-2xl">
                    Missed a study time or fell behind? Compare ways to catch up — nothing changes until you approve.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                <select
                    v-model.number="days"
                    aria-label="Days to plan"
                    class="input-field w-auto! py-2! text-xs font-medium"
                    @change="fetchAll(true)"
                >
                    <option :value="7">Next 7 days</option>
                    <option :value="14">Next 14 days</option>
                </select>
                <button type="button" class="btn-secondary py-2! text-xs!" :disabled="comparing || loading" @click="refreshPreviews">
                    <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': comparing }" aria-hidden="true" />
                    Refresh
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <div role="tablist" aria-label="Recovery Assistant sections" class="flex flex-wrap items-center gap-1 border-b border-line">
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'plan'"
                class="px-3.5 py-2.5 text-sm font-medium border-b-2 transition-colors whitespace-nowrap"
                :class="activeTab === 'plan' ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'"
                @click="activeTab = 'plan'"
            >
                Catch-up options
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'history'"
                class="px-3.5 py-2.5 text-sm font-medium border-b-2 transition-colors whitespace-nowrap"
                :class="activeTab === 'history' ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'"
                @click="activeTab = 'history'"
            >
                History ({{ historyData.history.length }})
            </button>
        </div>

        <LoadingSkeleton v-if="loading" layout="dashboard" label="Checking missed blocks and available study time…" :rows="3" />

        <section v-else-if="loadError" class="panel p-8 text-center space-y-3">
            <p class="font-display text-base font-semibold text-fg">We couldn’t assess your schedule right now.</p>
            <button type="button" class="btn-secondary py-2! text-xs!" @click="fetchAll(false)">
                <RefreshCw class="w-3.5 h-3.5" aria-hidden="true" /> Try again
            </button>
        </section>

        <RecoveryHistory
            v-else-if="activeTab === 'history'"
            :outcomes="historyData.outcomes"
            :history="historyData.history"
        />

        <template v-else-if="assessment && strategies">
            <!-- Stale conflict banner (409 recovery) -->
            <div v-if="staleConflict" role="alert" class="rounded-xl tone-warn px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div class="flex items-start gap-2">
                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                    <span>Your schedule changed while you were looking. Refresh to see updated options.</span>
                </div>
                <button type="button" class="btn-secondary py-1.5! text-xs! shrink-0 self-start sm:self-auto" @click="refreshPreviews">
                    Refresh options
                </button>
            </div>

            <!-- Calm Asymmetric Status Hero -->
            <div class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5">
                <section class="@min-[50rem]/workspace:col-span-8 panel p-6 flex flex-col justify-between gap-4">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-0.5 text-xs font-semibold" :class="statusTone">
                                <CheckCircle2 v-if="assessment.status === 'on_track'" class="w-3.5 h-3.5" aria-hidden="true" />
                                <LifeBuoy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                                {{ assessment.status_label }}
                            </span>
                            <span class="font-mono text-[11px] text-fg-muted">{{ assessment.timezone }} · {{ assessment.horizon_days }}d window</span>
                        </div>

                        <div>
                            <h2 class="font-display text-xl sm:text-2xl font-bold text-fg leading-snug">
                                {{ assessment.status === 'on_track'
                                    ? 'Your schedule is on track'
                                    : assessment.status === 'no_available_time'
                                        ? 'Add your study hours to get catch-up options'
                                        : 'Let’s adjust your week' }}
                            </h2>
                            <p class="text-sm text-fg-secondary mt-1.5 leading-relaxed">
                                {{ assessment.explanation }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-line">
                        <router-link
                            v-if="!assessment.summary.has_availability_configured"
                            to="/settings#availability"
                            class="btn-primary py-2! text-xs!"
                        >
                            <CalendarClock class="w-3.5 h-3.5" aria-hidden="true" /> Set study hours
                        </router-link>
                        <button
                            v-else-if="currentPlan && currentPlan.metrics.blocks_count > 0"
                            type="button"
                            class="btn-primary py-2! text-xs!"
                            @click="approvalError = ''; approvalOpen = true"
                        >
                            Apply {{ currentPlan.strategy_label }} plan
                            <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <router-link to="/study-plan" class="btn-secondary py-2! text-xs!">
                            Study plan
                        </router-link>
                        <router-link to="/scenarios" class="btn-ghost text-xs!">
                            <SlidersHorizontal class="w-3.5 h-3.5" aria-hidden="true" /> What if?
                        </router-link>
                    </div>
                </section>

                <section class="@min-[50rem]/workspace:col-span-4 panel p-5 flex flex-col justify-between gap-4">
                    <div class="space-y-3">
                        <div class="flex items-baseline justify-between">
                            <span class="text-xs font-medium text-fg-muted">Work vs. free time</span>
                            <span class="font-mono text-sm font-bold text-fg">
                                {{ assessment.summary.utilization_percent === null ? '—' : `${assessment.summary.utilization_percent}%` }}
                            </span>
                        </div>
                        <div class="h-2 rounded-full bg-muted overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all duration-300"
                                :style="{
                                    width: `${capacityPercent}%`,
                                    backgroundColor: (assessment.summary.utilization_percent ?? 0) > 100
                                        ? 'var(--accent-coral)'
                                        : (assessment.summary.utilization_percent ?? 0) > 80
                                            ? 'var(--accent-gold)'
                                            : 'var(--brand-accent)',
                                }"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-3 text-xs pt-1">
                            <div>
                                <div class="text-fg-muted">Work left</div>
                                <div class="font-display text-lg font-bold text-fg mt-0.5">
                                    {{ formatMinutes(assessment.summary.true_remaining_workload_minutes) }}
                                </div>
                            </div>
                            <div>
                                <div class="text-fg-muted">Free time</div>
                                <div class="font-display text-lg font-bold text-accent mt-0.5">
                                    {{ formatMinutes(assessment.summary.usable_capacity_minutes) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2 pt-3 border-t border-line text-center">
                        <div>
                            <div class="font-display text-base font-bold text-fg">{{ assessment.summary.total_needing_attention }}</div>
                            <div class="text-[10.5px] text-fg-muted">Missed</div>
                        </div>
                        <div>
                            <div class="font-display text-base font-bold text-fg">{{ assessment.summary.deadline_shortfalls_count }}</div>
                            <div class="text-[10.5px] text-fg-muted">Tight due</div>
                        </div>
                        <div>
                            <div class="font-display text-base font-bold text-fg">{{ assessment.summary.due_flashcards_count }}</div>
                            <div class="text-[10.5px] text-fg-muted">Cards due</div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Missed & Partially Completed Activities -->
            <section v-if="assessment.missed_blocks.length || assessment.completed_outside_block.length" class="panel overflow-hidden">
                <div class="px-5 py-4 border-b border-line flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="font-display text-base font-semibold text-fg">Missed study times ({{ assessment.missed_blocks.length }})</h2>
                        <p class="text-xs text-fg-muted mt-0.5">Unfinished sessions you missed. Tasks you already finished are skipped.</p>
                    </div>
                    <span v-if="assessment.completed_outside_block.length" class="rounded-md tone-safe px-2.5 py-1 text-[11px] font-medium">
                        {{ assessment.completed_outside_block.length }} already finished outside schedule
                    </span>
                </div>

                <div v-if="assessment.missed_blocks.length === 0" class="px-5 py-6 text-xs text-fg-muted">
                    No unfinished missed blocks remain.
                </div>

                <ul v-else class="divide-y divide-line">
                    <li
                        v-for="mb in assessment.missed_blocks"
                        :key="mb.id"
                        class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                    >
                        <div class="min-w-0 flex items-start gap-3">
                            <span
                                class="w-2 h-2 rounded-full shrink-0 mt-1.5"
                                :style="{ backgroundColor: mb.subject?.color || 'var(--brand-accent)' }"
                                aria-hidden="true"
                            />
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-fg">{{ mb.task?.title || mb.subject?.name || 'Study block' }}</span>
                                    <span class="rounded-md px-1.5 py-0.5 text-[10.5px] font-medium" :class="mb.classification === 'partially_completed' ? 'tone-info' : 'tone-warn'">
                                        {{ mb.classification === 'partially_completed' ? `Partial (${formatMinutes(mb.logged_minutes)} logged)` : 'Missed block' }}
                                    </span>
                                    <span v-if="mb.subject?.code" class="font-mono text-[11px] text-fg-muted">{{ mb.subject.code }}</span>
                                </div>
                                <div class="text-xs text-fg-muted mt-0.5">
                                    Originally {{ formatShortDate(mb.date) }} · {{ formatClockRange(mb.scheduled_start, mb.scheduled_end) }}
                                    <template v-if="mb.task?.remaining_minutes !== null && mb.task?.remaining_minutes !== undefined">
                                        · <strong class="text-fg-secondary">{{ formatMinutes(mb.task.remaining_minutes) }} left</strong>
                                    </template>
                                </div>
                                <p class="text-[11px] text-fg-muted mt-0.5">{{ mb.note }}</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0 pl-5 sm:pl-0">
                            <button
                                type="button"
                                class="btn-secondary py-1.5! px-2.5! text-xs!"
                                :disabled="resolvingBlockId === mb.id"
                                @click="resolveMissedBlock(mb, 'completed')"
                            >
                                <Check class="w-3.5 h-3.5" aria-hidden="true" /> Already done
                            </button>
                            <button
                                type="button"
                                class="btn-ghost text-xs!"
                                :disabled="resolvingBlockId === mb.id"
                                @click="resolveMissedBlock(mb, 'cancelled')"
                            >
                                <X class="w-3.5 h-3.5" aria-hidden="true" /> Dismiss
                            </button>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- 4 Recovery Strategy Comparison Selector -->
            <section class="space-y-3">
                <div>
                    <h2 class="font-display text-base font-semibold text-fg">Choose how to catch up</h2>
                    <p class="text-xs text-fg-muted mt-0.5">Every option fits your study hours, daily limit, breaks, and locked times.</p>
                </div>

                <div class="fluid-grid [--grid-min:13rem]">
                    <button
                        v-for="key in strategyOrder"
                        :key="key"
                        type="button"
                        class="text-left panel p-4 transition-all flex flex-col justify-between gap-3"
                        :class="selectedStrategy === key
                            ? 'border-accent ring-1 ring-accent bg-accent-soft/25'
                            : 'hover:border-line-strong hover:bg-subtle/30'"
                        :aria-pressed="selectedStrategy === key"
                        @click="selectStrategy(key)"
                    >
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-display font-semibold text-sm text-fg">{{ strategies[key].strategy_label }}</span>
                                <span v-if="strategies[key].is_recommended" class="rounded-md tone-safe px-1.5 py-0.5 text-[10px] font-semibold shrink-0">
                                    Recommended
                                </span>
                            </div>
                            <p class="text-[11.5px] text-fg-secondary leading-relaxed">{{ strategies[key].strategy_tagline }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-2 pt-2.5 border-t border-line text-[11px]">
                            <div>
                                <span class="text-fg-muted block">Planned</span>
                                <span class="font-mono font-semibold text-fg">{{ formatMinutes(strategies[key].metrics.planned_new_minutes) }}</span>
                            </div>
                            <div>
                                <span class="text-fg-muted block">Busiest day</span>
                                <span class="font-mono font-semibold text-fg">{{ formatMinutes(strategies[key].metrics.peak_daily_minutes) }}</span>
                            </div>
                            <div>
                                <span class="text-fg-muted block">Study days</span>
                                <span class="font-mono font-semibold text-fg">{{ strategies[key].metrics.active_days_count }}d</span>
                            </div>
                            <div>
                                <span class="text-fg-muted block">Extra needed</span>
                                <span
                                    class="font-mono font-semibold"
                                    :class="strategies[key].metrics.unallocated_minutes > 0 ? 'text-[var(--tone-warn-fg)]' : 'text-[var(--tone-safe-fg)]'"
                                >
                                    {{ strategies[key].metrics.unallocated_minutes > 0 ? formatMinutes(strategies[key].metrics.unallocated_minutes) : 'None' }}
                                </span>
                            </div>
                        </div>
                    </button>
                </div>
            </section>

            <!-- Selected Strategy Explanation & Comparison -->
            <template v-if="currentPlan">
                <section class="panel p-5 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h3 class="font-display text-base font-semibold text-fg">{{ currentPlan.strategy_label }} — Plan overview</h3>
                            <p class="text-xs text-fg-secondary mt-0.5">{{ currentPlan.explanations.manageability_summary }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                class="btn-secondary py-2! text-xs!"
                                :disabled="rejecting"
                                @click="rejectPlan"
                            >
                                {{ rejecting ? 'Saving…' : 'Keep current schedule' }}
                            </button>
                            <button
                                type="button"
                                class="btn-primary py-2! text-xs!"
                                :disabled="currentPlan.metrics.blocks_count === 0"
                                @click="approvalError = ''; approvalOpen = true"
                            >
                                Review &amp; apply
                            </button>
                        </div>
                    </div>

                    <div class="fluid-grid [--grid-min:12rem] pt-3 border-t border-line text-xs">
                        <div class="rounded-xl bg-canvas/60 border border-line p-3 space-y-1">
                            <div class="font-semibold text-fg">What changes</div>
                            <p class="text-fg-secondary leading-relaxed">{{ currentPlan.explanations.moved_summary }}</p>
                        </div>
                        <div class="rounded-xl bg-canvas/60 border border-line p-3 space-y-1">
                            <div class="font-semibold text-fg">Why these days</div>
                            <p class="text-fg-secondary leading-relaxed">{{ currentPlan.explanations.day_selection_summary }} {{ currentPlan.explanations.prioritized_summary }}</p>
                        </div>
                        <div class="rounded-xl bg-canvas/60 border border-line p-3 space-y-1">
                            <div class="font-semibold text-fg">What fits</div>
                            <p class="text-fg-secondary leading-relaxed">{{ currentPlan.explanations.limitations }}</p>
                        </div>
                    </div>
                </section>

                <ScheduleComparison
                    :plan="currentPlan"
                    :edited-blocks="editedBlocks"
                    @update:edited-blocks="editedBlocks = $event"
                    @reset-edits="editedBlocks = null"
                />
            </template>

            <RecoveryApprovalDialog
                :open="approvalOpen"
                :plan="currentPlan"
                :has-edits="editedBlocks !== null"
                :loading="applying"
                :error-message="approvalError"
                @close="approvalOpen = false"
                @confirm="applyPlan"
            />
        </template>
    </div>
</template>
