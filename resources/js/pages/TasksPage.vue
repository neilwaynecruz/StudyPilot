<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from "vue";
import { useRoute } from "vue-router";
import {
    CheckSquare,
    Plus,
    Search,
    CheckCircle2,
    Circle,
    Pencil,
    Trash2,
    Play,
    RotateCcw,
} from "lucide-vue-next";
import api, { extractErrorMessage } from "@/lib/api";
import { useAppStore } from "@/stores/app";
import { useSyncRefresh } from "@/composables/useLiveSync";
import {
    TASK_TYPES,
    formatRelativeDue,
    formatShortDate,
    todayIso,
} from "@/lib/format";
import ModalDialog from "@/components/ModalDialog.vue";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import EmptyState from "@/components/EmptyState.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import LoadingSkeleton from "@/components/LoadingSkeleton.vue";

const route = useRoute();
const app = useAppStore();

const tasks = ref([]);
const subjects = ref([]);
const loading = ref(true);
const ready = ref(false);
const taskError = ref(false);
const changingTasks = ref(new Set());
let taskRequest;

const filters = ref({
    search: "",
    subject_id: "",
    status: route.query.status || "",
    priority: "",
    due_filter: "",
    sort: "load",
});

const modalOpen = ref(false);
const saving = ref(false);
const editingId = ref(null);
const formError = ref("");
const deleteTarget = ref(null);
const deleting = ref(false);

const newSubtaskText = ref("");
const form = ref(emptyForm());

function emptyForm() {
    return {
        subject_id: subjects.value[0]?.id || "",
        title: "",
        description: "",
        task_type: "Assignment",
        priority: "Medium",
        difficulty: "Moderate",
        due_date: todayIso(),
        estimated_hours: 2,
        progress: 0,
        status: "Pending",
        notes: "",
        subtasks: [],
    };
}

function openCreate() {
    editingId.value = null;
    formError.value = "";
    newSubtaskText.value = "";
    form.value = emptyForm();
    modalOpen.value = true;
}

function openEdit(task) {
    editingId.value = task.id;
    formError.value = "";
    form.value = {
        subject_id: task.subject_id,
        title: task.title,
        description: task.description || "",
        task_type: task.task_type,
        priority: task.priority,
        difficulty: task.difficulty,
        due_date: task.due_date,
        estimated_hours: task.estimated_hours,
        progress: task.progress,
        status: task.raw_status || task.status,
        notes: task.notes || "",
        subtasks: [],
    };
    modalOpen.value = true;
}

function addSubtaskDraft() {
    const t = newSubtaskText.value.trim();
    if (!t) return;
    form.value.subtasks.push(t);
    newSubtaskText.value = "";
}

function removeSubtaskDraft(idx) {
    form.value.subtasks.splice(idx, 1);
}

const taskLimit = ref(40);
const taskMeta = ref({ total: 0, loaded: 0, has_more: false });
const loadingMore = ref(false);

async function fetchTasks(silent = false) {
    taskRequest?.abort();
    const request = new AbortController();
    taskRequest = request;
    const params = {
        ...Object.fromEntries(
            Object.entries(filters.value).filter(
                ([, v]) => v !== "" && v !== null,
            ),
        ),
        limit: taskLimit.value,
    };
    const cacheKey = `tasks_${JSON.stringify(params)}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        tasks.value = cached.items ?? cached;
        if (cached.meta) taskMeta.value = cached.meta;
        ready.value = true;
        loading.value = false;
    } else if (!silent || !ready.value) {
        loading.value = true;
    }
    taskError.value = false;
    try {
        const { data } = await api.get("/tasks", {
            params,
            signal: request.signal,
        });
        if (taskRequest !== request) return;
        tasks.value = data.data;
        taskMeta.value = data.meta || {
            total: tasks.value.length,
            loaded: tasks.value.length,
            has_more: false,
        };
        ready.value = true;
        app.setCached(cacheKey, { items: tasks.value, meta: taskMeta.value });
    } catch {
        if (
            taskRequest === request &&
            !request.signal.aborted &&
            !cached &&
            !silent
        )
            taskError.value = true;
    } finally {
        if (taskRequest === request) {
            loading.value = false;
            loadingMore.value = false;
        }
    }
}

async function loadMoreTasks() {
    if (loadingMore.value || !taskMeta.value.has_more) return;
    loadingMore.value = true;
    taskLimit.value += 40;
    await fetchTasks(true);
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    formError.value = "";
    try {
        if (editingId.value) {
            await api.put(`/tasks/${editingId.value}`, form.value);
            app.toast("Task updated.");
        } else {
            await api.post("/tasks", form.value);
            app.toast("Task added.");
        }
        modalOpen.value = false;
        void app.fetchMilestones(true).catch(() => {});
        await fetchTasks();
    } catch (e) {
        formError.value = extractErrorMessage(e, "Could not save task.");
    } finally {
        saving.value = false;
    }
}

async function toggleComplete(task) {
    if (changingTasks.value.has(task.id)) return;
    changingTasks.value.add(task.id);
    try {
        const { data } = await api.post(
            "/tasks/" + task.id + "/toggle-complete",
        );
        app.toast(data.message);
        void app.fetchMilestones(true).catch(() => {});
        await fetchTasks();
    } catch {
        app.toast(
            "We couldn’t confirm the update. Check the task before trying again.",
            "error",
        );
        await fetchTasks();
    } finally {
        changingTasks.value.delete(task.id);
    }
}

async function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    try {
        await api.delete(`/tasks/${deleteTarget.value.id}`);
        app.toast("Task deleted.");
        void app.fetchMilestones(true).catch(() => {});
        deleteTarget.value = null;
        await fetchTasks();
    } catch {
        app.toast("Could not delete task.", "error");
    } finally {
        deleting.value = false;
    }
}

function resetFilters() {
    filters.value = {
        search: "",
        subject_id: "",
        status: "",
        priority: "",
        due_filter: "",
        sort: "load",
    };
}

let searchTimer;
watch(
    filters,
    () => {
        taskLimit.value = 40;
        taskRequest?.abort();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => fetchTasks(false), 180);
    },
    { deep: true },
);

onBeforeUnmount(() => {
    clearTimeout(searchTimer);
    taskRequest?.abort();
});

onMounted(async () => {
    try {
        subjects.value = await app.fetchSubjects();
    } catch {
        // silent
    }
    await fetchTasks();
});

useSyncRefresh(["tasks", "subjects", "sessions"], async () => {
    try {
        subjects.value = await app.fetchSubjects();
    } catch {
        // silent
    }
    await fetchTasks(true);
});
</script>

<template>
    <div class="space-y-5">
        <div
            class="flex flex-wrap items-end justify-between gap-(--section-gap)"
        >
            <div>
                <h1 class="page-title text-fg">Tasks</h1>
                <p class="text-sm text-fg-secondary mt-0.5">
                    See when your tasks are due, how far along they are, and
                    what needs attention.
                </p>
            </div>
            <button
                type="button"
                class="btn-primary self-start sm:self-auto"
                :disabled="subjects.length === 0"
                @click="openCreate"
            >
                <Plus class="w-4 h-4" aria-hidden="true" />
                Add task
            </button>
        </div>

        <div
            v-if="subjects.length === 0 && !loading"
            class="rounded-[10px] tone-warn px-4 py-3 text-sm"
        >
            Add a subject before creating tasks.
            <router-link to="/subjects" class="font-semibold underline ml-1"
                >Go to Subjects</router-link
            >
        </div>

        <!-- Toolbar -->
        <div class="panel p-3.5 space-y-3">
            <div
                class="grid grid-cols-1 sm:grid-cols-2 @min-[50rem]/workspace:grid-cols-12 gap-2.5 items-center"
            >
                <div
                    class="sm:col-span-2 @min-[50rem]/workspace:col-span-4 relative"
                >
                    <Search
                        class="w-4 h-4 text-fg-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"
                        aria-hidden="true"
                    />
                    <input
                        v-model="filters.search"
                        type="search"
                        aria-label="Search tasks"
                        placeholder="Search tasks..."
                        class="input-field pl-9! h-10"
                    />
                </div>
                <select
                    v-model="filters.subject_id"
                    aria-label="Filter by subject"
                    class="input-field @min-[50rem]/workspace:col-span-2 h-10"
                >
                    <option value="">All subjects</option>
                    <option v-for="s in subjects" :key="s.id" :value="s.id">
                        {{ s.code }} — {{ s.name }}
                    </option>
                </select>
                <select
                    v-model="filters.status"
                    aria-label="Filter by status"
                    class="input-field @min-[50rem]/workspace:col-span-2 h-10"
                >
                    <option value="">All statuses</option>
                    <option>Pending</option>
                    <option>In Progress</option>
                    <option>Overdue</option>
                    <option>Completed</option>
                </select>
                <select
                    v-model="filters.priority"
                    aria-label="Filter by priority"
                    class="input-field @min-[50rem]/workspace:col-span-2 h-10"
                >
                    <option value="">All priorities</option>
                    <option>High</option>
                    <option>Medium</option>
                    <option>Low</option>
                </select>
                <select
                    v-model="filters.sort"
                    aria-label="Sort tasks"
                    class="input-field @min-[50rem]/workspace:col-span-2 h-10"
                >
                    <option value="load">Sort: Load</option>
                    <option value="risk">Sort: Risk</option>
                    <option value="deadline">Sort: Due date</option>
                    <option value="priority">Sort: Priority</option>
                </select>
            </div>
            <div
                class="flex flex-wrap items-center justify-between gap-2 text-xs"
            >
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="pill in [
                            { label: 'All dates', value: '' },
                            { label: 'Today', value: 'today' },
                            { label: 'Next 7 days', value: 'week' },
                            { label: 'Overdue', value: 'overdue' },
                        ]"
                        :key="pill.value"
                        type="button"
                        @click="filters.due_filter = pill.value"
                        class="px-2.5 py-1 rounded-md font-medium transition"
                        :class="
                            filters.due_filter === pill.value
                                ? 'bg-fg text-canvas'
                                : 'bg-subtle text-fg-secondary hover:text-fg'
                        "
                    >
                        {{ pill.label }}
                    </button>
                </div>
                <button
                    type="button"
                    @click="resetFilters"
                    class="btn-ghost py-1! text-xs!"
                >
                    <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" /> Reset
                </button>
            </div>
        </div>

        <p role="status" class="sr-only">
            {{ loading && ready ? "Updating tasks…" : "" }}
        </p>
        <div v-if="taskError" class="panel p-4">
            <p role="alert" class="text-sm">Your tasks couldn’t load.</p>
            <button
                type="button"
                class="btn-secondary mt-2"
                @click="fetchTasks"
            >
                Try again
            </button>
        </div>
        <LoadingSkeleton
            v-else-if="loading && !ready"
            layout="list"
            label="Loading tasks…"
            :rows="2"
        />

        <EmptyState
            v-else-if="tasks.length === 0"
            :icon="CheckSquare"
            title="No matching tasks"
            description="Adjust your filters or add an assignment, quiz, exam, or project."
        >
            <template #action v-if="subjects.length > 0">
                <button type="button" class="btn-primary" @click="openCreate">
                    <Plus class="w-4 h-4" aria-hidden="true" /> Add task
                </button>
            </template>
        </EmptyState>

        <!-- Clean tududi-style flat task list -->
        <div v-else class="panel overflow-hidden" :aria-busy="loading">
            <ul class="divide-y divide-line">
                <li
                    v-for="task in tasks"
                    :key="task.id"
                    class="px-4 sm:px-5 py-3.5 flex flex-col sm:flex-row sm:items-center gap-3 hover:bg-subtle/40 transition-colors"
                    :class="{ 'opacity-65': task.status === 'Completed' }"
                >
                    <div class="flex items-start gap-3 flex-1 min-w-0">
                        <button
                            type="button"
                            :disabled="changingTasks.has(task.id)"
                            @click="toggleComplete(task)"
                            class="mt-0.5 shrink-0 text-fg-muted hover:text-accent transition"
                            :aria-label="
                                task.status === 'Completed'
                                    ? `Reopen ${task.title}`
                                    : `Complete ${task.title}`
                            "
                        >
                            <CheckCircle2
                                v-if="task.status === 'Completed'"
                                class="w-4.75 h-4.75 text-accent"
                                aria-hidden="true"
                            />
                            <Circle
                                v-else
                                class="w-4.75 h-4.75"
                                :style="{ color: task.subject?.color }"
                                aria-hidden="true"
                            />
                        </button>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <router-link
                                    :to="`/tasks/${task.id}`"
                                    class="text-sm font-semibold text-fg hover:text-accent transition truncate"
                                    :class="{
                                        'line-through text-fg-muted':
                                            task.status === 'Completed',
                                    }"
                                >
                                    {{ task.title }}
                                </router-link>
                                <StatusBadge
                                    v-if="task.status !== 'Completed'"
                                    :label="task.risk_label"
                                />
                                <StatusBadge v-else label="Completed" />
                            </div>
                            <div
                                class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11.5px] text-fg-muted"
                            >
                                <span
                                    v-if="task.subject"
                                    class="font-mono text-fg-secondary"
                                    >{{ task.subject.code }}</span
                                >
                                <span>{{ task.task_type }}</span>
                                <span>{{ task.priority }} priority</span>
                                <span class="font-mono"
                                    >{{ formatShortDate(task.due_date) }} ({{
                                        formatRelativeDue(task.days_until_due)
                                    }})</span
                                >
                                <span
                                    v-if="task.status !== 'Completed'"
                                    class="font-mono"
                                    >{{ task.priority_score }} pts</span
                                >
                                <span v-if="task.subtasks?.length"
                                    >{{
                                        task.subtasks.filter(
                                            (s) => s.is_completed,
                                        ).length
                                    }}/{{ task.subtasks.length }} subtasks</span
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pl-8 sm:pl-0"
                    >
                        <div class="w-20">
                            <div
                                class="h-1.5 rounded-full bg-muted overflow-hidden"
                            >
                                <div
                                    class="h-full rounded-full"
                                    :style="{
                                        width: `${task.progress}%`,
                                        backgroundColor:
                                            task.status === 'Completed'
                                                ? 'var(--tone-safe-fg)'
                                                : task.risk_label ===
                                                        'Overdue' ||
                                                    task.risk_label ===
                                                        'Critical'
                                                  ? 'var(--tone-danger-fg)'
                                                  : 'var(--brand-accent)',
                                    }"
                                />
                            </div>
                            <div
                                class="text-[10px] font-mono text-fg-muted text-right mt-0.5"
                            >
                                {{ task.progress }}%
                            </div>
                        </div>

                        <div class="flex items-center gap-0.5">
                            <router-link
                                v-if="task.status !== 'Completed'"
                                :to="`/focus?task_id=${task.id}`"
                                class="p-1.5 rounded-lg text-fg-muted hover:text-accent hover:bg-subtle transition"
                                :aria-label="`Start focus mode for ${task.title}`"
                            >
                                <Play class="w-3.5 h-3.5" aria-hidden="true" />
                            </router-link>
                            <button
                                type="button"
                                @click="openEdit(task)"
                                class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition"
                                :aria-label="`Edit ${task.title}`"
                            >
                                <Pencil
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                @click="deleteTarget = task"
                                class="p-1.5 rounded-lg text-fg-muted hover:text-red-500 hover:bg-subtle transition"
                                :aria-label="`Delete ${task.title}`"
                            >
                                <Trash2
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </div>
                </li>
            </ul>
            <div
                v-if="taskMeta.has_more"
                class="px-5 py-3 border-t border-line bg-canvas/40 flex items-center justify-between gap-3"
            >
                <span class="text-xs text-fg-muted"
                    >Showing {{ tasks.length }} of
                    {{ taskMeta.total }} tasks</span
                >
                <button
                    type="button"
                    class="btn-secondary py-1.5! text-xs!"
                    :disabled="loadingMore"
                    @click="loadMoreTasks"
                >
                    {{
                        loadingMore
                            ? "Loading..."
                            : `Load more (${taskMeta.total - tasks.length} remaining)`
                    }}
                </button>
            </div>
        </div>

        <!-- Modal -->
        <ModalDialog
            :open="modalOpen"
            :title="editingId ? 'Edit task' : 'New task'"
            subtitle="Risk level and study load score update automatically."
            max-width="max-w-xl"
            @close="modalOpen = false"
        >
            <div
                v-if="formError"
                role="alert"
                class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium"
            >
                {{ formError }}
            </div>
            <form id="task-form" @submit.prevent="save" class="space-y-4">
                <div>
                    <label
                        for="task-title"
                        class="block text-xs font-medium text-fg-secondary mb-1.5"
                        >Title</label
                    >
                    <input
                        id="task-title"
                        v-model="form.title"
                        type="text"
                        required
                        placeholder="Finish Database ERD"
                        class="input-field"
                    />
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label
                            for="task-subject"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Subject</label
                        >
                        <select
                            id="task-subject"
                            v-model="form.subject_id"
                            required
                            class="input-field"
                        >
                            <option
                                v-for="s in subjects"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ s.code }} — {{ s.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="task-type"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Type</label
                        >
                        <select
                            id="task-type"
                            v-model="form.task_type"
                            required
                            class="input-field"
                        >
                            <option v-for="t in TASK_TYPES" :key="t">
                                {{ t }}
                            </option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label
                            for="task-priority"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Priority</label
                        >
                        <select
                            id="task-priority"
                            required
                            v-model="form.priority"
                            class="input-field"
                        >
                            <option>Low</option>
                            <option>Medium</option>
                            <option>High</option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="task-diff"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Difficulty</label
                        >
                        <select
                            id="task-diff"
                            required
                            v-model="form.difficulty"
                            class="input-field"
                        >
                            <option>Easy</option>
                            <option>Moderate</option>
                            <option>Hard</option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="task-due"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Due date</label
                        >
                        <input
                            id="task-due"
                            v-model="form.due_date"
                            type="date"
                            required
                            class="input-field"
                        />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label
                            for="task-hours"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Est. hours</label
                        >
                        <input
                            id="task-hours"
                            v-model.number="form.estimated_hours"
                            type="number"
                            step="0.25"
                            min="0.25"
                            max="100"
                            class="input-field"
                        />
                    </div>
                    <div>
                        <label
                            for="task-status"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Status</label
                        >
                        <select
                            id="task-status"
                            v-model="form.status"
                            class="input-field"
                        >
                            <option>Pending</option>
                            <option>In Progress</option>
                            <option>Completed</option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="task-progress"
                            class="block text-xs font-medium text-fg-secondary mb-1.5"
                            >Progress: {{ form.progress }}%</label
                        >
                        <input
                            id="task-progress"
                            v-model.number="form.progress"
                            type="range"
                            min="0"
                            max="100"
                            step="5"
                            class="w-full accent-accent mt-2"
                        />
                    </div>
                </div>
                <div>
                    <label
                        for="task-desc"
                        class="block text-xs font-medium text-fg-secondary mb-1.5"
                        >Description (optional)</label
                    >
                    <textarea
                        id="task-desc"
                        v-model="form.description"
                        rows="2"
                        class="input-field"
                    />
                </div>
                <div v-if="!editingId">
                    <label
                        for="task-subtask"
                        class="block text-xs font-medium text-fg-secondary mb-1.5"
                        >Subtasks (optional)</label
                    >
                    <div class="flex gap-2">
                        <input
                            id="task-subtask"
                            v-model="newSubtaskText"
                            type="text"
                            placeholder="Add a step..."
                            class="input-field"
                            @keydown.enter.prevent="addSubtaskDraft"
                        />
                        <button
                            type="button"
                            class="btn-secondary shrink-0"
                            @click="addSubtaskDraft"
                        >
                            Add
                        </button>
                    </div>
                    <ul v-if="form.subtasks.length" class="mt-2 space-y-1.5">
                        <li
                            v-for="(st, idx) in form.subtasks"
                            :key="idx"
                            class="flex items-center justify-between text-xs bg-canvas border border-line rounded-lg px-3 py-1.5"
                        >
                            <span>{{ st }}</span>
                            <button
                                type="button"
                                @click="removeSubtaskDraft(idx)"
                                class="text-(--tone-danger-fg) hover:underline"
                            >
                                Remove
                            </button>
                        </li>
                    </ul>
                </div>
                <div>
                    <label
                        for="task-notes"
                        class="block text-xs font-medium text-fg-secondary mb-1.5"
                        >Notes (optional)</label
                    >
                    <textarea
                        id="task-notes"
                        v-model="form.notes"
                        rows="2"
                        class="input-field"
                    />
                </div>
            </form>
            <template #footer>
                <button
                    type="button"
                    class="btn-secondary"
                    @click="modalOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    form="task-form"
                    :disabled="saving"
                    class="btn-primary"
                >
                    {{
                        saving
                            ? "Saving..."
                            : editingId
                              ? "Save changes"
                              : "Add task"
                    }}
                </button>
            </template>
        </ModalDialog>

        <ConfirmDialog
            :open="Boolean(deleteTarget)"
            title="Delete task"
            :message="
                deleteTarget
                    ? `Delete '${deleteTarget.title}'? Its subtasks will also be removed.`
                    : ''
            "
            :loading="deleting"
            @cancel="deleteTarget = null"
            @confirm="confirmDelete"
        />
    </div>
</template>
