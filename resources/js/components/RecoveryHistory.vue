<script setup>
import { CheckCircle2, Clock, XCircle, RefreshCw } from 'lucide-vue-next';
import { formatDate, formatMinutes, formatTimeAgo } from '@/lib/format';

defineProps({
    outcomes: { type: Object, default: null },
    history: { type: Array, default: () => [] },
});
</script>

<template>
    <div class="space-y-5">
        <!-- Non-judgmental Recovery Outcome Indicators -->
        <section v-if="outcomes" class="panel px-5 py-4 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 divide-y sm:divide-y-0 sm:divide-x divide-line">
            <div class="sm:pr-3">
                <div class="text-xs text-fg-muted">Plans applied</div>
                <div class="font-display text-xl font-bold text-fg mt-0.5">{{ outcomes.plans_accepted }}</div>
            </div>
            <div class="pt-3 sm:pt-0 sm:px-3">
                <div class="text-xs text-fg-muted">Blocks completed</div>
                <div class="font-display text-xl font-bold text-accent mt-0.5">{{ outcomes.recovery_blocks_completed }}</div>
            </div>
            <div class="pt-3 sm:pt-0 sm:px-3">
                <div class="text-xs text-fg-muted">Blocks pending</div>
                <div class="font-display text-xl font-bold text-fg mt-0.5">{{ outcomes.recovery_blocks_pending }}</div>
            </div>
            <div class="pt-3 sm:pt-0 sm:px-3">
                <div class="text-xs text-fg-muted">Rescheduled time</div>
                <div class="font-display text-xl font-bold text-fg mt-0.5">{{ formatMinutes(outcomes.workload_rescheduled_minutes) }}</div>
            </div>
            <div class="pt-3 sm:pt-0 sm:px-3">
                <div class="text-xs text-fg-muted">Deadlines recovered</div>
                <div class="font-display text-xl font-bold text-[var(--tone-safe-fg)] mt-0.5">{{ outcomes.deadlines_recovered }}</div>
            </div>
            <div class="pt-3 sm:pt-0 sm:pl-3">
                <div class="text-xs text-fg-muted">Missed again</div>
                <div class="font-display text-xl font-bold mt-0.5" :class="outcomes.repeated_missed_blocks > 0 ? 'text-[var(--tone-warn-fg)]' : 'text-fg'">
                    {{ outcomes.repeated_missed_blocks }}
                </div>
            </div>
        </section>

        <!-- History List -->
        <section class="panel overflow-hidden">
            <div class="px-5 py-4 border-b border-line">
                <h2 class="font-display text-base font-semibold text-fg">Recovery history</h2>
                <p class="text-xs text-fg-muted mt-0.5">Private record of recovery plans you applied or declined, and how they went.</p>
            </div>

            <div v-if="history.length === 0" class="px-5 py-10 text-center text-xs text-fg-muted">
                No recovery decisions recorded yet.
            </div>

            <ul v-else class="divide-y divide-line">
                <li v-for="item in history" :key="item.id" class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-display font-semibold text-sm text-fg">{{ item.strategy_label }}</span>
                            <span
                                class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[10.5px] font-medium"
                                :class="item.status === 'accepted' ? 'tone-safe' : 'tone-neutral'"
                            >
                                <CheckCircle2 v-if="item.status === 'accepted'" class="w-3 h-3" aria-hidden="true" />
                                <XCircle v-else class="w-3 h-3" aria-hidden="true" />
                                {{ item.status === 'accepted' ? 'Applied' : 'Declined' }}
                            </span>
                            <span class="font-mono text-[11px] text-fg-muted">
                                {{ formatDate(item.period_start) }} – {{ formatDate(item.period_end) }}
                            </span>
                        </div>
                        <p v-if="item.recovery_reason" class="text-xs text-fg-secondary leading-relaxed">{{ item.recovery_reason }}</p>
                        <div class="text-[11px] text-fg-muted flex flex-wrap items-center gap-x-3 gap-y-0.5">
                            <span>Decided {{ formatTimeAgo(item.decided_at) }}</span>
                            <span v-if="item.changes_summary?.planned_minutes">
                                {{ formatMinutes(item.changes_summary.planned_minutes) }} planned
                            </span>
                            <span v-if="item.changes_summary?.moved_count">
                                {{ item.changes_summary.moved_count }} rescheduled
                            </span>
                        </div>
                    </div>

                    <div v-if="item.status === 'accepted' && item.outcomes?.total_blocks > 0" class="flex flex-wrap items-center gap-2 text-xs shrink-0">
                        <span class="inline-flex items-center gap-1 rounded-md tone-safe px-2 py-1 font-mono text-[11px]">
                            <CheckCircle2 class="w-3 h-3" aria-hidden="true" /> {{ item.outcomes.completed_blocks }} done
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-md tone-neutral px-2 py-1 font-mono text-[11px]">
                            <Clock class="w-3 h-3" aria-hidden="true" /> {{ item.outcomes.pending_blocks }} pending
                        </span>
                        <span
                            v-if="item.outcomes.missed_again_blocks > 0"
                            class="inline-flex items-center gap-1 rounded-md tone-warn px-2 py-1 font-mono text-[11px]"
                        >
                            <RefreshCw class="w-3 h-3" aria-hidden="true" /> {{ item.outcomes.missed_again_blocks }} missed
                        </span>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
