<script setup>
import { ref, onMounted, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
    ArrowLeft,
    CheckCircle2,
    Circle,
    Plus,
    Trash2,
    Timer,
    Clock,
    AlertTriangle,
} from "lucide-vue-next";
import api from "@/lib/api";
import { useAppStore } from "@/stores/app";
import { useSyncRefresh } from "@/composables/useLiveSync";
import { formatDate, formatMinutes, formatRelativeDue } from "@/lib/format";
import StatusBadge from "@/components/StatusBadge.vue";
import LoadingSkeleton from "@/components/LoadingSkeleton.vue";

const route = useRoute();
const router = useRouter();
const app = useAppStore();

const task = ref(null);
const loading = ref(true);
const progressDraft = ref(0);
const newSubtask = ref("");

async function load(silent = false) {
    if (!silent || !task.value) {
        loading.value = true;
    }
    try {
        const { data } = await api.get(`/tasks/${route.params.id}`);
        task.value = data.data;
        if (!silent) {
            progressDraft.value = task.value.progress;
        }
    } catch {
        if (!silent) {
            app.toast("Task not found.", "error");
            router.push("/tasks");
        }
    } finally {
        loading.value = false;
    }
}

async function saveProgress() {
    try {
        const { data } = await api.patch(`/tasks/${task.value.id}/progress`, {
            progress: progressDraft.value,
        });
        task.value = { ...task.value, ...data.data };
        app.toast("Progress updated.");
        void app.fetchMilestones(true).catch(() => {});
    } catch {
        app.toast("Could not update progress.", "error");
    }
}

async function toggleComplete() {
    try {
        const { data } = await api.post(
            `/tasks/${task.value.id}/toggle-complete`,
        );
        task.value = { ...task.value, ...data.data };
        progressDraft.value = task.value.progress;
        app.toast(data.message);
        void app.fetchMilestones(true).catch(() => {});
    } catch {
        app.toast("Could not update task.", "error");
    }
}

async function addSubtask() {
    const title = newSubtask.value.trim();
    if (!title) return;
    try {
        const { data } = await api.post(`/tasks/${task.value.id}/subtasks`, {
            title,
        });
        task.value.subtasks.push(data.data);
        newSubtask.value = "";
    } catch {
        app.toast("Could not add subtask.", "error");
    }
}

async function toggleSubtask(st) {
    try {
        const { data } = await api.patch(
            `/tasks/${task.value.id}/subtasks/${st.id}`,
            { is_completed: !st.is_completed },
        );
        st.is_completed = data.data.is_completed;
        void app.fetchMilestones(true).catch(() => {});
    } catch {
        app.toast("Could not update subtask.", "error");
    }
}

async function removeSubtask(id) {
    try {
        await api.delete(`/tasks/${task.value.id}/subtasks/${id}`);
        task.value.subtasks = task.value.subtasks.filter((s) => s.id !== id);
        void app.fetchMilestones(true).catch(() => {});
    } catch {
        app.toast("Could not remove subtask.", "error");
    }
}

watch(
    () => route.params.id,
    () => load(false),
);
onMounted(() => load(false));
useSyncRefresh(["tasks", "subjects", "sessions"], () => load(true));
</script>

<template>
    <div class="space-y-5">
        <router-link
            to="/tasks"
            class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-secondary hover:text-fg"
        >
            <ArrowLeft class="w-4 h-4" aria-hidden="true" />
            Tasks
        </router-link>

        <LoadingSkeleton v-if="loading" :rows="2" />

        <template v-else-if="task">
            <div
                class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5"
            >
                <div class="@min-[50rem]/workspace:col-span-8 space-y-5">
                    <section class="panel p-6">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <router-link
                                v-if="task.subject"
                                :to="`/subjects/${task.subject.id}`"
                                class="inline-flex items-center gap-1.5 text-xs font-mono text-fg-secondary hover:text-accent"
                            >
                                <span
                                    class="w-2 h-2 rounded-full"
                                    :style="{
                                        backgroundColor: task.subject.color,
                                    }"
                                    aria-hidden="true"
                                />
                                {{ task.subject.code }} ·
                                {{ task.subject.name }}
                            </router-link>
                            <StatusBadge
                                kind="neutral"
                                :label="task.task_type"
                            />
                            <StatusBadge
                                kind="priority"
                                :label="task.priority"
                            />
                            <StatusBadge
                                :label="
                                    task.status === 'Completed'
                                        ? 'Completed'
                                        : task.risk_label
                                "
                            />
                        </div>

                        <h1 class="page-title text-fg">{{ task.title }}</h1>
                        <p
                            v-if="task.description"
                            class="text-sm text-fg-secondary mt-3 leading-relaxed"
                        >
                            {{ task.description }}
                        </p>

                        <div class="flex flex-wrap items-center gap-2.5 mt-6">
                            <button
                                type="button"
                                @click="toggleComplete"
                                class="btn-primary"
                            >
                                <CheckCircle2
                                    class="w-4 h-4"
                                    aria-hidden="true"
                                />
                                {{
                                    task.status === "Completed"
                                        ? "Reopen task"
                                        : "Mark completed"
                                }}
                            </button>
                            <router-link
                                v-if="task.status !== 'Completed'"
                                :to="`/focus?task_id=${task.id}`"
                                class="btn-secondary"
                            >
                                <Timer
                                    class="w-4 h-4 text-accent"
                                    aria-hidden="true"
                                />
                                Start Focus
                            </router-link>
                            <router-link
                                v-if="task.task_type === 'Exam'"
                                :to="`/exam-prep?task_id=${task.id}`"
                                class="btn-secondary"
                            >
                                Exam prep workspace
                            </router-link>
                        </div>

                        <div
                            class="mt-6 rounded-[10px] bg-canvas border border-line p-4 flex items-start gap-3"
                        >
                            <AlertTriangle
                                class="w-4 h-4 text-accent shrink-0 mt-0.5"
                                aria-hidden="true"
                            />
                            <div>
                                <div class="text-xs font-semibold text-fg">
                                    Risk assessment · {{ task.risk_score }}/100
                                </div>
                                <p
                                    class="text-xs text-fg-secondary mt-0.5 leading-relaxed"
                                >
                                    {{ task.risk_reason }}
                                </p>
                                <p
                                    v-if="task.suggested_action"
                                    class="text-xs text-accent font-medium mt-1"
                                >
                                    {{ task.suggested_action }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="task.missed_blocks?.length"
                            class="mt-3 rounded-[10px] border border-line bg-canvas/80 px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs"
                        >
                            <span class="text-fg-secondary">
                                <strong class="text-fg"
                                    >{{ task.missed_blocks.length }} missed
                                    study
                                    {{
                                        task.missed_blocks.length === 1
                                            ? "time"
                                            : "times"
                                    }}</strong
                                >
                                for this task can be moved into your open week.
                            </span>
                            <router-link
                                to="/recovery"
                                class="font-medium text-accent hover:underline shrink-0"
                            >
                                Catch up
                            </router-link>
                        </div>
                    </section>

                    <section class="panel p-6">
                        <h2
                            class="font-display text-base font-semibold text-fg mb-4"
                        >
                            Subtasks
                        </h2>
                        <form
                            @submit.prevent="addSubtask"
                            class="flex gap-2 mb-4"
                        >
                            <input
                                v-model="newSubtask"
                                type="text"
                                aria-label="New subtask"
                                placeholder="Add a step..."
                                class="input-field"
                            />
                            <button
                                type="submit"
                                class="btn-secondary shrink-0"
                            >
                                <Plus class="w-4 h-4" aria-hidden="true" /> Add
                            </button>
                        </form>
                        <div
                            v-if="task.subtasks.length === 0"
                            class="py-5 text-center text-xs text-fg-muted"
                        >
                            No subtasks yet.
                        </div>
                        <ul v-else class="divide-y divide-line">
                            <li
                                v-for="st in task.subtasks"
                                :key="st.id"
                                class="py-2.5 flex items-center justify-between gap-3"
                            >
                                <button
                                    type="button"
                                    @click="toggleSubtask(st)"
                                    class="flex items-center gap-3 text-left flex-1 min-w-0"
                                >
                                    <CheckCircle2
                                        v-if="st.is_completed"
                                        class="w-4 h-4 text-accent shrink-0"
                                        aria-hidden="true"
                                    />
                                    <Circle
                                        v-else
                                        class="w-4 h-4 text-fg-muted shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="text-sm"
                                        :class="
                                            st.is_completed
                                                ? 'line-through text-fg-muted'
                                                : 'text-fg'
                                        "
                                        >{{ st.title }}</span
                                    >
                                </button>
                                <button
                                    type="button"
                                    @click="removeSubtask(st.id)"
                                    class="p-1 text-fg-muted hover:text-red-500"
                                    :aria-label="`Remove ${st.title}`"
                                >
                                    <Trash2
                                        class="w-3.5 h-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </li>
                        </ul>
                    </section>

                    <section v-if="task.notes" class="panel p-6">
                        <h2
                            class="font-display text-base font-semibold text-fg mb-2"
                        >
                            Notes
                        </h2>
                        <p
                            class="text-sm text-fg-secondary whitespace-pre-wrap leading-relaxed"
                        >
                            {{ task.notes }}
                        </p>
                    </section>
                </div>

                <div class="@min-[50rem]/workspace:col-span-4 space-y-5">
                    <section class="panel p-5 space-y-4">
                        <div class="flex items-baseline justify-between">
                            <span class="text-xs text-fg-muted">Progress</span>
                            <span
                                class="font-display text-2xl font-bold text-fg"
                                >{{ progressDraft }}%</span
                            >
                        </div>
                        <input
                            v-model.number="progressDraft"
                            type="range"
                            min="0"
                            max="100"
                            step="5"
                            aria-label="Task progress percentage"
                            class="w-full accent-accent"
                        />
                        <button
                            type="button"
                            @click="saveProgress"
                            class="btn-secondary w-full py-2!"
                        >
                            Update progress
                        </button>

                        <dl
                            class="pt-4 border-t border-line space-y-2.5 text-sm"
                        >
                            <div class="flex justify-between">
                                <dt class="text-fg-muted">Due date</dt>
                                <dd class="font-mono font-medium text-fg">
                                    {{ formatDate(task.due_date) }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-fg-muted">Countdown</dt>
                                <dd class="font-medium text-fg">
                                    {{ formatRelativeDue(task.days_until_due) }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-fg-muted">Difficulty</dt>
                                <dd class="font-medium text-fg">
                                    {{ task.difficulty }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-fg-muted">Est. effort</dt>
                                <dd class="font-mono font-medium text-fg">
                                    {{ task.estimated_hours }}h
                                </dd>
                            </div>
                            <div
                                v-if="
                                    task.status !== 'Completed' &&
                                    task.remaining_workload?.has_estimate
                                "
                                class="flex justify-between"
                            >
                                <dt class="text-fg-muted">Work left</dt>
                                <dd class="font-mono font-medium text-fg">
                                    {{
                                        formatMinutes(
                                            task.remaining_workload
                                                .remaining_minutes,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                v-if="task.status !== 'Completed'"
                                class="flex justify-between"
                            >
                                <dt class="text-fg-muted">Priority score</dt>
                                <dd class="font-mono font-semibold text-accent">
                                    {{ task.priority_score }} pts
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section class="panel p-5">
                        <h2
                            class="font-display text-sm font-semibold text-fg flex items-center gap-2 mb-3"
                        >
                            <Clock
                                class="w-4 h-4 text-fg-muted"
                                aria-hidden="true"
                            />
                            Study sessions
                        </h2>
                        <div
                            v-if="!task.study_sessions?.length"
                            class="text-xs text-fg-muted py-2"
                        >
                            No sessions logged yet.
                        </div>
                        <ul v-else class="divide-y divide-line">
                            <li
                                v-for="s in task.study_sessions"
                                :key="s.id"
                                class="flex items-center justify-between text-xs py-2"
                            >
                                <span class="text-fg-secondary">{{
                                    formatDate(s.session_date)
                                }}</span>
                                <span
                                    class="font-mono font-semibold text-accent"
                                    >{{
                                        formatMinutes(s.duration_minutes)
                                    }}</span
                                >
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </template>
    </div>
</template>
