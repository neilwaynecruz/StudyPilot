<script setup>
import { ref, onMounted } from 'vue';
import { Play, AlertCircle, RefreshCw, ArrowRight } from 'lucide-vue-next';
import api from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { formatMinutes, formatRelativeDue } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const app = useAppStore();
const plan = ref(null);
const loadData = ref(null);
const loading = ref(true);

async function fetchData() {
    loading.value = true;
    try {
        const [pRes, lRes] = await Promise.all([api.get('/study-plan'), api.get('/study-load')]);
        plan.value = pRes.data;
        loadData.value = lRes.data;
    } catch {
        app.toast('Failed to generate study plan.', 'error');
    } finally {
        loading.value = false;
    }
}

function blockRoute(block) {
    if (block.task_id) return `/focus?task_id=${block.task_id}&minutes=${block.duration_minutes}`;
    if (block.reviewer_id) return `/focus?reviewer_id=${block.reviewer_id}&minutes=${block.duration_minutes}`;
    return '/timeline';
}

onMounted(fetchData);
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-2xl font-bold text-fg">Study plan</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Suggested workload ordered by deadline urgency, difficulty, and weak topics.</p>
            </div>
            <button type="button" @click="fetchData" class="btn-secondary self-start sm:self-auto">
                <RefreshCw class="w-4 h-4" aria-hidden="true" />
                Refresh
            </button>
        </div>

        <LoadingSkeleton v-if="loading" :rows="3" />

        <template v-else-if="plan && loadData">
            <div v-if="plan.neglected_subject_alert" class="rounded-[10px] tone-warn px-4 py-3 flex items-start gap-2.5 text-sm">
                <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                <span>{{ plan.neglected_subject_alert }}</span>
            </div>

            <!-- Suggested sequence -->
            <section class="panel overflow-hidden">
                <div class="px-5 py-4 border-b border-line flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="font-display text-base font-semibold text-fg">Suggested sequence</h2>
                        <p class="text-xs text-fg-muted mt-0.5">{{ plan.summary }}</p>
                    </div>
                    <span class="font-mono text-xs font-semibold text-fg bg-subtle px-2.5 py-1 rounded-md self-start sm:self-auto">
                        {{ formatMinutes(plan.total_minutes) }} total
                    </span>
                </div>

                <div v-if="plan.blocks.length === 0" class="px-5 py-12 text-center text-sm text-fg-muted">
                    All caught up. Add tasks or reviewers to generate recommendations.
                </div>
                <ol v-else class="divide-y divide-line">
                    <li v-for="(block, i) in plan.blocks" :key="block.id" class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-subtle/40 transition">
                        <div class="flex items-start gap-3.5 min-w-0">
                            <span class="font-mono text-xs font-semibold text-fg-muted pt-0.5 w-5 shrink-0">{{ i + 1 }}.</span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-sm text-fg">{{ block.title }}</span>
                                    <StatusBadge :label="block.risk_label" />
                                </div>
                                <p class="text-xs text-fg-secondary mt-1">{{ block.reason }}</p>
                                <div class="flex items-center gap-3 text-[11px] text-fg-muted mt-1">
                                    <span v-if="block.subject" class="inline-flex items-center gap-1.5 font-mono text-fg-secondary">
                                        <span class="w-2 h-2 rounded-full" :style="{ backgroundColor: block.subject.color }" aria-hidden="true" />
                                        {{ block.subject.code }}
                                    </span>
                                    <span class="font-mono">{{ block.duration_minutes }} min</span>
                                </div>
                            </div>
                        </div>
                        <router-link :to="blockRoute(block)" class="btn-secondary !py-1.5 !text-xs shrink-0 self-start sm:self-auto">
                            <Play class="w-3 h-3 text-accent" aria-hidden="true" />
                            {{ block.action_label }}
                            <ArrowRight class="w-3 h-3" aria-hidden="true" />
                        </router-link>
                    </li>
                </ol>
            </section>

            <!-- Ranked queue + scoring reference -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-8 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line">
                        <h2 class="font-display text-base font-semibold text-fg">Active priority queue</h2>
                        <p class="text-xs text-fg-muted mt-0.5">Raw points out of 130 (not a percentage).</p>
                    </div>
                    <div v-if="loadData.ranked_tasks.length === 0" class="px-5 py-10 text-center text-sm text-fg-muted">
                        No active tasks in the queue.
                    </div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="(item, idx) in loadData.ranked_tasks" :key="item.task_id" class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <span class="font-mono text-xs font-semibold text-fg-muted pt-0.5 w-6 shrink-0">#{{ idx + 1 }}</span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <router-link :to="`/tasks/${item.task_id}`" class="text-sm font-semibold text-fg hover:text-accent truncate">{{ item.title }}</router-link>
                                        <StatusBadge :label="item.risk_label" />
                                    </div>
                                    <p class="text-xs text-fg-muted mt-0.5">{{ item.reason }}</p>
                                    <div class="flex flex-wrap items-center gap-3 text-[11px] text-fg-muted mt-1">
                                        <span v-if="item.subject" class="font-mono">{{ item.subject.code }}</span>
                                        <span>{{ formatRelativeDue(item.days_until_due) }}</span>
                                        <span>{{ item.progress }}% done</span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 shrink-0 pl-9 sm:pl-0">
                                <span class="font-mono text-sm font-semibold text-fg">{{ item.priority_score }} pts</span>
                                <router-link :to="`/focus?task_id=${item.task_id}&minutes=${item.suggested_minutes}`" class="btn-ghost !py-1 !text-xs border border-line">
                                    {{ item.suggested_minutes }}m
                                </router-link>
                            </div>
                        </li>
                    </ul>
                </section>

                <section class="lg:col-span-4 panel p-5 h-fit">
                    <h2 class="font-display text-base font-semibold text-fg mb-1">Scoring rules</h2>
                    <p class="text-xs text-fg-muted mb-3">Weights applied server-side to rank active work.</p>
                    <ul class="divide-y divide-line text-xs">
                        <li v-for="rule in loadData.scoring_rules" :key="rule.label" class="py-2 flex items-center justify-between gap-2">
                            <span class="text-fg-secondary">{{ rule.label }}</span>
                            <span class="font-mono font-semibold text-fg shrink-0">{{ rule.points }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
    </div>
</template>
