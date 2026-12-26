<script setup>
import { computed } from 'vue';
import { Play, Link2, Info, TrendingUp, TrendingDown, AlertCircle, X } from 'lucide-vue-next';
import MasteryBadge from './MasteryBadge.vue';
import StatusBadge from './StatusBadge.vue';
import { formatShortDate, formatTimeAgo } from '@/lib/format';

const props = defineProps({
    topic: { type: Object, required: true },
    canManageLinks: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'manage-links']);

const mastery = computed(() => props.topic?.mastery || null);

const dimensions = computed(() => {
    const d = mastery.value?.dimensions;
    if (!d) return [];
    const list = [];
    if (d.assessment_accuracy !== null && d.assessment_accuracy !== undefined) {
        list.push({ key: 'assessment', label: 'Assessment accuracy', value: d.assessment_accuracy, hint: '45% weight' });
    }
    if (d.recall_quality !== null && d.recall_quality !== undefined) {
        list.push({
            key: 'recall',
            label: 'Recall quality',
            value: d.recall_quality,
            hint: d.assessment_accuracy !== null ? '30% weight' : '55% weight · scheduled reviews prioritized',
        });
    }
    if (d.consistency !== null && d.consistency !== undefined) {
        list.push({
            key: 'consistency',
            label: 'Consistency',
            value: d.consistency,
            hint: d.assessment_accuracy !== null ? '15% weight' : '25% weight · stability across days',
        });
    }
    if (d.retention_recency !== null && d.retention_recency !== undefined) {
        list.push({
            key: 'retention',
            label: 'Retention & recency',
            value: d.retention_recency,
            hint: d.assessment_accuracy !== null ? '10% weight' : '20% weight · interval maturity & freshness',
        });
    }
    return list;
});

const attemptSlots = computed(() => {
    const items = mastery.value?.attempt_strip || [];
    const total = Math.max(14, items.length);
    return Array.from({ length: total }, (_, idx) => items[idx] || null);
});

function tickClass(item) {
    if (!item) return 'bg-muted/65';
    if (item.rating === 'easy' || item.rating === 'good' || item.rating === 'correct') {
        return 'bg-[var(--brand-accent)]';
    }
    if (item.rating === 'hard') {
        return 'bg-[var(--accent-gold)]';
    }
    return 'bg-[var(--accent-coral)]';
}

function tickHeight(item) {
    if (!item) return 'h-[6px]';
    if (item.rating === 'easy' || item.rating === 'correct') return 'h-[22px]';
    if (item.rating === 'good') return 'h-[16px]';
    if (item.rating === 'hard') return 'h-[11px]';
    return 'h-[7px]';
}
</script>

<template>
    <aside class="rounded-2xl border border-line bg-surface p-5 space-y-4 self-start @min-[50rem]/workspace:max-h-[calc(100dvh-6rem)] @min-[50rem]/workspace:overflow-y-auto" style="box-shadow: var(--shadow-subtle)">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div v-if="topic.ancestors?.length" class="text-[11px] text-fg-muted truncate">
                    {{ topic.ancestors.map((a) => a.name).join(' / ') }}
                </div>
                <h3 class="font-display text-lg font-bold text-fg mt-0.5 leading-snug">{{ topic.name }}</h3>
                <p v-if="topic.description" class="text-xs text-fg-secondary mt-1 leading-relaxed">{{ topic.description }}</p>
            </div>
            <button
                type="button"
                class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle shrink-0"
                aria-label="Close topic details"
                @click="emit('close')"
            >
                <X class="w-4 h-4" aria-hidden="true" />
            </button>
        </div>

        <!-- Mastery Summary -->
        <div v-if="mastery" class="rounded-xl bg-canvas/65 border border-line p-3.5 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <MasteryBadge :mastery="mastery" />
                <span
                    v-if="mastery.score_delta !== null && mastery.score_delta !== undefined && mastery.score_delta !== 0"
                    class="inline-flex items-center gap-0.5 font-mono text-[11px] font-semibold"
                    :class="mastery.score_delta > 0 ? 'text-[var(--tone-safe-fg)]' : 'text-[var(--tone-danger-fg)]'"
                >
                    <TrendingUp v-if="mastery.score_delta > 0" class="w-3.5 h-3.5" aria-hidden="true" />
                    <TrendingDown v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ mastery.score_delta > 0 ? `+${mastery.score_delta}` : mastery.score_delta }} pts
                </span>
            </div>

            <p class="text-xs text-fg-secondary leading-relaxed">{{ mastery.explanation }}</p>

            <!-- Dimension Bars -->
            <div v-if="dimensions.length" class="space-y-2.5 pt-2 border-t border-line">
                <div v-for="dim in dimensions" :key="dim.key">
                    <div class="flex items-baseline justify-between text-xs">
                        <span class="font-medium text-fg">{{ dim.label }}</span>
                        <span class="font-mono font-semibold text-fg">{{ dim.value }}%</span>
                    </div>
                    <div class="h-1.5 rounded-full bg-muted overflow-hidden mt-1">
                        <div
                            class="h-full rounded-full transition-all duration-200"
                            :style="{
                                width: `${dim.value}%`,
                                backgroundColor: dim.value >= 70 ? 'var(--brand-accent)' : dim.value >= 50 ? 'var(--accent-gold)' : 'var(--accent-coral)',
                            }"
                        />
                    </div>
                    <div class="text-[10.5px] text-fg-muted mt-0.5">{{ dim.hint }}</div>
                </div>
            </div>

            <!-- Segmented Recent Attempt Strip -->
            <div v-if="mastery.attempt_strip?.length" class="pt-2.5 border-t border-line">
                <div class="flex items-center justify-between gap-2 text-[11px] text-fg-muted mb-2">
                    <span>Recent practice pattern ({{ mastery.attempt_strip.length }})</span>
                    <span>Last: {{ formatTimeAgo(mastery.evidence?.last_practiced_at) }}</span>
                </div>
                <div
                    class="grid grid-cols-[repeat(14,minmax(0,1fr))] items-end gap-1.5 h-10 px-2.5 py-2 rounded-lg bg-surface border border-line"
                    role="img"
                    :aria-label="`${mastery.attempt_strip.filter((a) => a.is_positive).length} positive out of ${mastery.attempt_strip.length} recent practice attempts`"
                >
                    <span
                        v-for="(item, idx) in attemptSlots"
                        :key="idx"
                        class="w-full rounded-[3px] transition-all"
                        :class="[tickClass(item), tickHeight(item), item && !item.is_scheduled ? 'opacity-65' : '']"
                        :title="item ? `${item.rating} (${item.is_scheduled ? 'scheduled' : 'practice'}) · ${formatShortDate(item.occurred_at)}` : 'Upcoming practice slot'"
                    />
                </div>
                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1 text-[10.5px] text-fg-muted mt-2">
                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-[2px] bg-[var(--brand-accent)]" /> Good / Easy</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-[2px] bg-[var(--accent-gold)]" /> Hard</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-[2px] bg-[var(--accent-coral)]" /> Again</span>
                </div>
            </div>

            <!-- Self-Reported Confidence Divergence (kept strictly separate from mastery score) -->
            <div
                v-if="mastery.confidence?.self_level"
                class="pt-2 border-t border-line text-xs"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-fg-muted">Self-rated confidence:</span>
                    <StatusBadge kind="confidence" :value="mastery.confidence.self_level" :label="mastery.confidence.self_label" />
                </div>
                <p
                    v-if="mastery.confidence.divergence === 'overconfident'"
                    class="mt-1.5 rounded-lg tone-warn px-2.5 py-1.5 text-[11px] flex items-start gap-1.5"
                >
                    <AlertCircle class="w-3.5 h-3.5 shrink-0 mt-0.5" aria-hidden="true" />
                    <span>{{ mastery.confidence.divergence_message }}</span>
                </p>
                <p
                    v-else-if="mastery.confidence.divergence === 'underconfident'"
                    class="mt-1.5 rounded-lg tone-safe px-2.5 py-1.5 text-[11px]"
                >
                    {{ mastery.confidence.divergence_message }}
                </p>
            </div>

            <p class="text-[10.5px] text-fg-muted flex items-start gap-1.5 pt-1">
                <Info class="w-3 h-3 shrink-0 mt-0.5" aria-hidden="true" />
                <span>Rule-based indicator of recorded practice ({{ mastery.algorithm_version }}), not a formal test grade.</span>
            </p>
        </div>

        <!-- Actions -->
        <div class="flex flex-wrap gap-2">
            <router-link
                v-if="topic.flashcards?.length || topic.decks?.length"
                :to="`/flashcards/practice?mode=scheduled&topic_id=${topic.id}`"
                class="btn-primary py-1.5! text-xs!"
            >
                <Play class="w-3.5 h-3.5" aria-hidden="true" /> Practice topic
            </router-link>
            <button
                v-if="canManageLinks"
                type="button"
                class="btn-secondary py-1.5! text-xs!"
                @click="emit('manage-links', topic)"
            >
                <Link2 class="w-3.5 h-3.5" aria-hidden="true" /> Manage links
            </button>
        </div>

        <!-- Historical Snapshots -->
        <div v-if="mastery?.history?.length > 1" class="pt-3 border-t border-line space-y-1.5">
            <div class="text-xs font-semibold text-fg">Recent mastery history</div>
            <div class="flex flex-wrap gap-1.5">
                <span
                    v-for="snap in mastery.history.slice(-6)"
                    :key="snap.date"
                    class="rounded-md bg-subtle px-2 py-0.5 text-[11px] font-mono text-fg-secondary"
                >
                    {{ formatShortDate(snap.date) }}: {{ snap.score === null ? '—' : `${snap.score}%` }}
                </span>
            </div>
        </div>

        <!-- Linked Materials -->
        <div class="space-y-3 pt-3 border-t border-line text-xs">
            <div>
                <div class="font-semibold text-fg mb-1">Linked decks ({{ topic.decks?.length || 0 }})</div>
                <p v-if="!topic.decks?.length" class="text-fg-muted">None linked.</p>
                <div v-else class="flex flex-wrap gap-1.5">
                    <span v-for="d in topic.decks" :key="d.id" class="rounded-md px-2 py-0.5 tone-info text-[11px]">
                        {{ d.name }} ({{ d.active_cards_count }})
                    </span>
                </div>
            </div>

            <div>
                <div class="font-semibold text-fg mb-1">Linked flashcards ({{ topic.flashcards?.length || 0 }})</div>
                <p v-if="!topic.flashcards?.length" class="text-fg-muted">None linked directly.</p>
                <ul v-else class="space-y-1">
                    <li v-for="c in topic.flashcards.slice(0, 5)" :key="c.id" class="text-fg-secondary truncate">
                        • {{ c.front }}
                    </li>
                </ul>
            </div>

            <div>
                <div class="font-semibold text-fg mb-1">Linked reviewers ({{ topic.reviewers?.length || 0 }})</div>
                <p v-if="!topic.reviewers?.length" class="text-fg-muted">None linked.</p>
                <ul v-else class="space-y-1">
                    <li v-for="r in topic.reviewers" :key="r.id" class="flex items-center justify-between gap-2">
                        <span class="text-fg-secondary truncate">{{ r.title }}</span>
                        <StatusBadge kind="confidence" :value="r.confidence_level" :label="r.is_weak ? 'Low confidence' : 'Confident'" />
                    </li>
                </ul>
            </div>
        </div>
    </aside>
</template>
