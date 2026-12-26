<script setup>
import { ref, onMounted } from 'vue';
import { ChevronLeft, ChevronRight, Save } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { forecastLabel, formatDate, formatMinutes } from '@/lib/format';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const app = useAppStore();
const loading = ref(true);
const saving = ref(false);
const review = ref(null);
const reflection = ref({
    went_well: '',
    challenges: '',
    improvements: '',
    next_week_priorities: '',
});

async function loadWeek(weekStart = null, silent = false) {
    const cacheKey = `weekly_review_${weekStart || 'current'}`;
    const cached = app.getCached(cacheKey);
    const isEditingReflection = typeof document !== 'undefined' && document.activeElement?.tagName === 'TEXTAREA';
    if (cached) {
        review.value = cached;
        if (!isEditingReflection) {
            reflection.value = {
                went_well: cached.reflection?.went_well || '',
                challenges: cached.reflection?.challenges || '',
                improvements: cached.reflection?.improvements || '',
                next_week_priorities: cached.reflection?.next_week_priorities || '',
            };
        }
        loading.value = false;
    } else if (!silent || !review.value) {
        loading.value = true;
    }
    try {
        const { data } = await api.get('/weekly-review', {
            params: weekStart ? { week_start: weekStart } : {},
        });
        review.value = data;
        if (!isEditingReflection) {
            reflection.value = {
                went_well: data.reflection?.went_well || '',
                challenges: data.reflection?.challenges || '',
                improvements: data.reflection?.improvements || '',
                next_week_priorities: data.reflection?.next_week_priorities || '',
            };
        }
        app.setCached(cacheKey, data);
    } catch {
        if (!cached && !silent) app.toast('Failed to load weekly review.', 'error');
    } finally {
        loading.value = false;
    }
}

async function saveReflection() {
    if (!review.value || saving.value) return;
    saving.value = true;
    try {
        const { data } = await api.put('/weekly-review/reflection', {
            week_start: review.value.week_start,
            ...reflection.value,
        });
        review.value.reflection = data.data;
        app.toast('Weekly reflection saved.');
        void app.fetchMilestones().catch(() => {});
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not save reflection.'), 'error');
    } finally {
        saving.value = false;
    }
}

onMounted(() => loadWeek());
useSyncRefresh(['reflections', 'tasks', 'sessions', 'planner', 'learning'], () => loadWeek(review.value?.week_start || null, true));
</script>

<template>
    <div class="max-w-4xl mx-auto space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div>
                <h1 class="page-title text-fg">Weekly review</h1>
                <p class="text-sm text-fg-secondary mt-0.5">See what you got done from Monday to Sunday and reflect privately if you’d like.</p>
            </div>
            <div v-if="review" class="flex items-center gap-1.5 self-start sm:self-auto shrink-0">
                <button type="button" class="btn-secondary !p-2" aria-label="Previous week" :disabled="loading || saving" @click="loadWeek(review.prev_week_start)">
                    <ChevronLeft class="w-4 h-4" aria-hidden="true" />
                </button>
                <span class="font-mono text-xs text-fg px-2 whitespace-nowrap">
                    {{ formatDate(review.week_start) }} – {{ formatDate(review.week_end) }}
                </span>
                <button type="button" class="btn-secondary !p-2" aria-label="Next week" :disabled="loading || saving" @click="loadWeek(review.next_week_start)">
                    <ChevronRight class="w-4 h-4" aria-hidden="true" />
                </button>
                <button v-if="!review.is_current_week" type="button" class="btn-secondary !py-1.5 !px-2.5 !text-xs ml-1" @click="loadWeek()">
                    This week
                </button>
            </div>
        </div>

        <LoadingSkeleton v-if="loading" :rows="3" />

        <template v-else-if="review">
            <div v-if="!review.is_future_week && (review.academic.tasks_completed_count || review.study.total_minutes || review.milestones_unlocked)" class="rounded-lg border tone-safe px-4 py-3 text-sm">
                You completed {{ review.academic.tasks_completed_count }} {{ review.academic.tasks_completed_count === 1 ? 'task' : 'tasks' }} and recorded {{ formatMinutes(review.study.total_minutes) }} of study time.
                <router-link v-if="review.milestones_unlocked" to="/milestones" class="underline">{{ review.milestones_unlocked }} {{ review.milestones_unlocked === 1 ? 'milestone' : 'milestones' }} unlocked.</router-link>
            </div>
            <div v-if="review.is_future_week" class="rounded-lg tone-neutral px-4 py-2.5 text-xs">
                You’re viewing a future week. Study activity will show here as the week happens.
            </div>

            <!-- Academic & Study summary -->
            <section class="panel p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Academic responsibilities</h2>
                    <dl class="space-y-2 text-xs">
                        <div class="flex justify-between"><dt class="text-fg-secondary">Tasks due this week</dt><dd class="font-mono font-semibold text-fg">{{ review.academic.tasks_due_count }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Tasks completed</dt><dd class="font-mono font-semibold text-fg">{{ review.academic.tasks_completed_count }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">On-time completion</dt><dd class="font-mono font-semibold text-fg">{{ review.academic.on_time_rate_percent === null ? 'Not enough activity yet' : `${review.academic.on_time_rate_percent}%` }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Still open (due this week)</dt><dd class="font-mono font-semibold text-fg">{{ review.academic.open_due_this_week }}</dd></div>
                    </dl>
                </div>

                <div class="space-y-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Study activity</h2>
                    <dl class="space-y-2 text-xs">
                        <div class="flex justify-between"><dt class="text-fg-secondary">Total recorded time</dt><dd class="font-mono font-semibold text-accent">{{ formatMinutes(review.study.total_minutes) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Weekly study goal</dt><dd class="font-mono font-semibold text-fg">{{ review.study.goal_attainment_percent === null ? '—' : `${review.study.goal_attainment_percent}%` }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Days with any study time</dt><dd class="font-mono font-semibold text-fg">{{ review.study.active_days }} / {{ review.elapsed_days }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Consistency</dt><dd class="font-mono font-semibold text-fg">{{ review.study.consistency_percent === null ? '—' : `${review.study.consistency_percent}%` }}</dd></div>
                    </dl>
                </div>
            </section>

            <!-- Planning & Learning -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <section class="panel p-5 space-y-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Study plan progress</h2>
                    <dl class="space-y-2 text-xs">
                        <div class="flex justify-between"><dt class="text-fg-secondary">Planned blocks</dt><dd class="font-mono font-semibold text-fg">{{ review.planning.total_blocks }} ({{ formatMinutes(review.planning.planned_minutes) }})</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Study time logged for blocks</dt><dd class="font-mono font-semibold text-accent">{{ formatMinutes(review.planning.actual_linked_minutes) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Completed / missed / cancelled</dt><dd class="font-mono font-semibold text-fg">{{ review.planning.completed_blocks }} / {{ review.planning.missed_blocks }} / {{ review.planning.cancelled_blocks }}</dd></div>
                        <div v-if="review.recovery && (review.recovery.plans_accepted > 0 || review.recovery.total_blocks > 0)" class="flex justify-between pt-1.5 border-t border-line">
                            <dt class="text-fg-secondary">Catch-up plans / done</dt>
                            <dd class="font-mono font-semibold text-accent">{{ review.recovery.plans_accepted }} · {{ review.recovery.completed_blocks }}/{{ review.recovery.total_blocks }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="panel p-5 space-y-3">
                    <h2 class="font-display text-sm font-semibold text-fg">Learning activity</h2>
                    <dl class="space-y-2 text-xs">
                        <div class="flex justify-between"><dt class="text-fg-secondary">Scheduled reviews</dt><dd class="font-mono font-semibold text-fg">{{ review.learning.scheduled_reviews_count }}</dd></div>
                        <div class="flex justify-between"><dt class="text-fg-secondary">Free practice</dt><dd class="font-mono font-semibold text-fg">{{ review.learning.free_practice_count }}</dd></div>
                        <div class="flex justify-between">
                            <dt class="text-fg-secondary">Ratings (Again / Hard / Good / Easy)</dt>
                            <dd class="font-mono text-fg">
                                {{ review.learning.rating_breakdown.again }} / {{ review.learning.rating_breakdown.hard }} / {{ review.learning.rating_breakdown.good }} / {{ review.learning.rating_breakdown.easy }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <!-- Next-week outlook (clearly current snapshot) -->
            <section class="panel p-5 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-display text-sm font-semibold text-fg">Upcoming week outlook</h2>
                    <span class="text-[11px] font-mono text-fg-muted">Current snapshot · {{ formatDate(review.outlook.period_start) }} – {{ formatDate(review.outlook.period_end) }}</span>
                </div>
                <p class="text-xs text-fg-secondary">
                    <strong class="text-fg">{{ forecastLabel(review.outlook.classification) }}</strong> ·
                    Time needed <span class="font-mono">{{ formatMinutes(review.outlook.estimated_workload_minutes) }}</span> compared with
                    <span class="font-mono">{{ formatMinutes(review.outlook.usable_capacity_minutes) }}</span> available to study
                    <template v-if="review.outlook.utilization_percent !== null"> ({{ review.outlook.utilization_percent }}%)</template>.
                    <span v-if="review.outlook.shortfalls_count > 0"> {{ review.outlook.shortfalls_count }} tasks may need more time before they’re due.</span>{{ ' ' }}
                    <span v-if="review.outlook.current_due_flashcards > 0">{{ review.outlook.current_due_flashcards }} flashcard(s) currently in your daily queue.</span>
                </p>
                <div class="flex flex-wrap gap-2 pt-1">
                    <router-link to="/scenarios" class="btn-secondary !py-1.5 !text-xs">Simulate next week</router-link>
                    <router-link to="/study-plan" class="btn-secondary !py-1.5 !text-xs">Open study plan</router-link>
                    <router-link to="/recovery" class="btn-secondary !py-1.5 !text-xs">Schedule recovery</router-link>
                </div>
            </section>

            <!-- Private optional weekly reflection -->
            <section class="panel p-6 space-y-4">
                <div>
                    <h2 class="font-display text-base font-semibold text-fg">Private reflection (optional)</h2>
                    <p class="text-xs text-fg-muted mt-0.5">Saved per week only for your account. Notes never overwrite your weekly study goal automatically.</p>
                </div>
                <form class="space-y-3" @submit.prevent="saveReflection">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label for="ref-well" class="label-text">What went well?</label>
                            <textarea id="ref-well" v-model="reflection.went_well" rows="2" maxlength="2000" class="input-field text-xs" />
                        </div>
                        <div>
                            <label for="ref-chal" class="label-text">Challenges encountered</label>
                            <textarea id="ref-chal" v-model="reflection.challenges" rows="2" maxlength="2000" class="input-field text-xs" />
                        </div>
                        <div>
                            <label for="ref-imp" class="label-text">What to adjust</label>
                            <textarea id="ref-imp" v-model="reflection.improvements" rows="2" maxlength="2000" class="input-field text-xs" />
                        </div>
                        <div>
                            <label for="ref-pri" class="label-text">Next week priorities</label>
                            <textarea id="ref-pri" v-model="reflection.next_week_priorities" rows="2" maxlength="2000" class="input-field text-xs" />
                        </div>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary !py-2 !text-xs" :disabled="saving">
                            <Save class="w-3.5 h-3.5" aria-hidden="true" /> {{ saving ? 'Saving...' : 'Save reflection' }}
                        </button>
                    </div>
                </form>
            </section>
        </template>
    </div>
</template>
