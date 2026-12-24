<script setup>
import { ref, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft, Clock, CheckSquare, FileText, User, Timer, Calendar } from 'lucide-vue-next';
import api from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { formatDate, formatMinutes, formatRelativeDue, healthBarColor } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const route = useRoute();
const router = useRouter();
const app = useAppStore();

const subject = ref(null);
const loading = ref(true);

async function load() {
    loading.value = true;
    try {
        const { data } = await api.get(`/subjects/${route.params.id}`);
        subject.value = data.data;
    } catch {
        app.toast('Subject not found.', 'error');
        router.push('/subjects');
    } finally {
        loading.value = false;
    }
}

watch(() => route.params.id, load);
onMounted(load);
</script>

<template>
    <div class="space-y-5">
        <router-link to="/subjects" class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-secondary hover:text-fg">
            <ArrowLeft class="w-4 h-4" aria-hidden="true" />
            Subjects
        </router-link>

        <LoadingSkeleton v-if="loading" :rows="2" />

        <template v-else-if="subject">
            <section class="panel p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <div class="flex items-start gap-4">
                    <span class="w-2.5 h-16 rounded-full shrink-0 mt-1" :style="{ backgroundColor: subject.color }" aria-hidden="true" />
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs text-fg-muted">{{ subject.code }} · {{ subject.semester }}</span>
                            <StatusBadge kind="neutral" :label="subject.difficulty_level" />
                            <StatusBadge :label="subject.health.label" />
                        </div>
                        <h1 class="font-display text-2xl sm:text-3xl font-bold text-fg mt-1">{{ subject.name }}</h1>
                        <p v-if="subject.description" class="text-sm text-fg-secondary mt-1.5 max-w-2xl leading-relaxed">{{ subject.description }}</p>
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-fg-muted mt-3">
                            <span v-if="subject.instructor" class="inline-flex items-center gap-1.5"><User class="w-3.5 h-3.5" aria-hidden="true" /> {{ subject.instructor }}</span>
                            <span v-if="subject.schedule" class="inline-flex items-center gap-1.5"><Calendar class="w-3.5 h-3.5" aria-hidden="true" /> {{ subject.schedule }}</span>
                        </div>
                    </div>
                </div>

                <div class="w-full lg:w-64 shrink-0 lg:border-l lg:border-line lg:pl-6">
                    <div class="flex items-baseline justify-between">
                        <span class="text-xs text-fg-muted">Subject progress</span>
                        <span class="font-display text-3xl font-bold text-fg">{{ subject.health.score === null ? '—' : `${subject.health.score}%` }}</span>
                    </div>
                    <div class="h-1.5 rounded-full bg-muted overflow-hidden mt-2">
                        <div class="h-full rounded-full" :style="{ width: `${subject.health.score ?? 0}%`, backgroundColor: healthBarColor(subject.health.label) }" />
                    </div>
                    <p class="text-xs text-fg-muted mt-2 leading-relaxed">{{ subject.health.explanation }}</p>
                </div>
            </section>

            <div class="panel px-5 py-4 grid grid-cols-2 sm:grid-cols-5 gap-4 divide-y sm:divide-y-0 sm:divide-x divide-line">
                <div class="sm:pr-4">
                    <div class="text-xs text-fg-muted">Completion</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ subject.health.metrics.completion_rate }}%</div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">Avg progress</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ subject.health.metrics.avg_progress }}%</div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">Overdue</div>
                    <div class="font-display text-xl font-bold mt-0.5" :class="subject.health.metrics.overdue_tasks > 0 ? 'text-[var(--tone-danger-fg)]' : 'text-fg'">
                        {{ subject.health.metrics.overdue_tasks }}
                    </div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">This week</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">{{ formatMinutes(subject.health.metrics.study_minutes_week) }}</div>
                </div>
                <div class="pt-3 sm:pt-0 sm:pl-4">
                    <div class="text-xs text-fg-muted">Weak topics</div>
                    <div class="font-display text-xl font-bold mt-0.5" :class="subject.health.metrics.weak_topics_count > 0 ? 'text-[var(--tone-danger-fg)]' : 'text-accent'">
                        {{ subject.health.metrics.weak_topics_count }}
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <section class="lg:col-span-7 panel overflow-hidden">
                    <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                        <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                            <CheckSquare class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Tasks ({{ subject.tasks.length }})
                        </h2>
                        <router-link to="/tasks" class="text-xs font-medium text-accent hover:underline">Manage</router-link>
                    </div>
                    <div v-if="subject.tasks.length === 0" class="px-5 py-10 text-center text-xs text-fg-muted">No tasks under this subject yet.</div>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="task in subject.tasks" :key="task.id">
                            <router-link :to="`/tasks/${task.id}`" class="px-5 py-3 flex items-center justify-between gap-3 hover:bg-subtle/40 transition">
                                <div class="min-w-0">
                                    <div class="text-sm font-medium text-fg truncate" :class="{ 'line-through text-fg-muted': task.status === 'Completed' }">
                                        {{ task.title }}
                                    </div>
                                    <div class="text-[11px] text-fg-muted mt-0.5">
                                        {{ task.task_type }} · {{ formatRelativeDue(task.days_until_due) }} · {{ task.progress }}%
                                    </div>
                                </div>
                                <StatusBadge :label="task.status === 'Completed' ? 'Completed' : task.risk_label" />
                            </router-link>
                        </li>
                    </ul>
                </section>

                <div class="lg:col-span-5 space-y-5">
                    <section class="panel overflow-hidden">
                        <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                            <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                                <FileText class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Reviewers ({{ subject.reviewers.length }})
                            </h2>
                            <router-link to="/reviewers" class="text-xs font-medium text-accent hover:underline">Open</router-link>
                        </div>
                        <div v-if="subject.reviewers.length === 0" class="px-5 py-8 text-center text-xs text-fg-muted">No reviewers yet.</div>
                        <ul v-else class="divide-y divide-line">
                            <li v-for="rev in subject.reviewers" :key="rev.id" class="px-5 py-3 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-fg truncate">{{ rev.topic }}</div>
                                    <div class="text-[11px] text-fg-muted truncate">{{ rev.title }}</div>
                                </div>
                                <StatusBadge kind="confidence" :value="rev.confidence_level" :label="rev.is_weak ? 'Weak' : 'Confident'" />
                            </li>
                        </ul>
                    </section>

                    <section class="panel overflow-hidden">
                        <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                            <h2 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                                <Clock class="w-4 h-4 text-fg-muted" aria-hidden="true" /> Recent sessions
                            </h2>
                            <router-link :to="`/focus?subject_id=${subject.id}`" class="text-xs font-medium text-accent hover:underline inline-flex items-center gap-1">
                                <Timer class="w-3.5 h-3.5" aria-hidden="true" /> Focus
                            </router-link>
                        </div>
                        <div v-if="subject.study_sessions.length === 0" class="px-5 py-8 text-center text-xs text-fg-muted">No sessions logged yet.</div>
                        <ul v-else class="divide-y divide-line">
                            <li v-for="s in subject.study_sessions.slice(0, 6)" :key="s.id" class="px-5 py-2.5 flex items-center justify-between gap-3 text-xs">
                                <div class="min-w-0">
                                    <div class="font-medium text-fg truncate">{{ s.task?.title || s.reviewer?.title || 'General study' }}</div>
                                    <div class="text-[10px] text-fg-muted">{{ formatDate(s.session_date) }}</div>
                                </div>
                                <span class="font-mono font-semibold text-accent shrink-0">{{ formatMinutes(s.duration_minutes) }}</span>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </template>
    </div>
</template>
