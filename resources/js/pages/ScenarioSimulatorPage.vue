<script setup>
import { ref, computed, onMounted } from "vue";
import {
    SlidersHorizontal,
    Plus,
    Trash2,
    RotateCcw,
    AlertCircle,
    Play,
} from "lucide-vue-next";
import api, { extractErrorMessage } from "@/lib/api";
import { useAppStore } from "@/stores/app";
import { forecastLabel, formatMinutes, todayIso } from "@/lib/format";
import LoadingSkeleton from "@/components/LoadingSkeleton.vue";

const app = useAppStore();

const days = ref(7);
const loading = ref(true);
const running = ref(false);
const error = ref("");
const result = ref(null);
const tasks = ref([]);

const addedTasks = ref([]);
const taskOverrides = ref([]);
const extraDailyMinutes = ref(0);
const dailyLimitOverride = ref("");
const unavailableDate = ref("");
const unavailableDates = ref([]);
const extraReviewMinutes = ref(0);

const draftTask = ref({
    title: "",
    due_date: todayIso(),
    estimated_hours: 3,
    task_type: "Assignment",
    priority: "High",
    difficulty: "Hard",
});

const draftOverrideTaskId = ref("");

const classificationTone = (cls) => {
    if (cls === "Overloaded") return "tone-danger";
    if (cls === "Limited Flexibility") return "tone-warn";
    if (cls === "Manageable") return "tone-safe";
    return "tone-neutral";
};

const deltaClass = (val, invert = false) => {
    if (val === 0 || val === null || val === undefined) return "text-fg-muted";
    const isBad = invert ? val < 0 : val > 0;
    return isBad ? "text-[var(--tone-danger-fg)]" : "text-accent";
};

const fmtDelta = (val, isPercent = false) => {
    if (val === null || val === undefined) return "—";
    if (val === 0) return isPercent ? "0%" : "0m";
    const sign = val > 0 ? "+" : "-";
    return isPercent
        ? `${sign}${Math.abs(val)}%`
        : `${sign}${formatMinutes(Math.abs(val))}`;
};

const selectableTasks = computed(() =>
    tasks.value.filter(
        (t) =>
            t.status !== "Completed" &&
            !taskOverrides.value.some(
                (o) => Number(o.task_id) === Number(t.id),
            ),
    ),
);

async function runSimulation() {
    running.value = true;
    error.value = "";
    try {
        const payload = {
            days: days.value,
            added_tasks: addedTasks.value,
            task_overrides: taskOverrides.value.map((o) => ({
                task_id: Number(o.task_id),
                exclude: !!o.exclude,
                due_date: o.due_date || null,
                estimated_hours: o.estimated_hours
                    ? Number(o.estimated_hours)
                    : null,
            })),
            unavailable_dates: unavailableDates.value,
            extra_daily_minutes: Number(extraDailyMinutes.value) || 0,
            daily_study_limit_override:
                dailyLimitOverride.value !== ""
                    ? Number(dailyLimitOverride.value)
                    : null,
            extra_review_minutes: Number(extraReviewMinutes.value) || 0,
        };
        const { data } = await api.post("/scenarios/simulate", payload);
        result.value = data;
    } catch (e) {
        error.value = extractErrorMessage(
            e,
            "Could not run scenario simulation.",
        );
    } finally {
        running.value = false;
        loading.value = false;
    }
}

function addHypotheticalTask() {
    if (!draftTask.value.title.trim()) return;
    addedTasks.value.push({
        title: draftTask.value.title.trim(),
        due_date: draftTask.value.due_date,
        estimated_hours: Number(draftTask.value.estimated_hours),
        task_type: draftTask.value.task_type,
        priority: draftTask.value.priority,
        difficulty: draftTask.value.difficulty,
    });
    draftTask.value.title = "";
    runSimulation();
}

function addTaskOverride() {
    const t = tasks.value.find(
        (item) => Number(item.id) === Number(draftOverrideTaskId.value),
    );
    if (!t) return;
    taskOverrides.value.push({
        task_id: t.id,
        title: t.title,
        due_date: t.due_date || "",
        estimated_hours: t.estimated_hours || "",
        exclude: false,
    });
    draftOverrideTaskId.value = "";
}

function addUnavailableDate() {
    if (
        !unavailableDate.value ||
        unavailableDates.value.includes(unavailableDate.value)
    )
        return;
    unavailableDates.value.push(unavailableDate.value);
    unavailableDate.value = "";
}

function resetScenario() {
    addedTasks.value = [];
    taskOverrides.value = [];
    unavailableDates.value = [];
    extraDailyMinutes.value = 0;
    dailyLimitOverride.value = "";
    extraReviewMinutes.value = 0;
    error.value = "";
    runSimulation();
}

onMounted(async () => {
    try {
        const { data } = await api.get("/tasks");
        tasks.value = data.data || [];
    } catch {
        app.toast("Could not load tasks list.", "error");
    }
    await runSimulation();
});
</script>

<template>
    <div class="space-y-5">
        <div
            class="flex flex-col lg:flex-row lg:items-end justify-between gap-4"
        >
            <div class="min-w-0">
                <h1 class="page-title text-fg">What if?</h1>
                <p class="text-sm text-fg-secondary mt-0.5">
                    See how a new task, a different deadline, or less study time
                    would affect your plan. Your saved schedule stays the same.
                </p>
            </div>
            <div
                class="flex flex-wrap lg:flex-nowrap items-center gap-2 shrink-0"
            >
                <select
                    v-model.number="days"
                    @change="runSimulation"
                    aria-label="Days to compare"
                    class="input-field w-auto! py-2! text-xs font-medium shrink-0"
                >
                    <option :value="7">Next 7 days</option>
                    <option :value="14">Next 14 days</option>
                </select>
                <button
                    type="button"
                    class="btn-secondary py-2! text-xs! whitespace-nowrap"
                    @click="resetScenario"
                >
                    <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" /> Reset
                </button>
                <button
                    type="button"
                    class="btn-primary py-2! text-xs! whitespace-nowrap"
                    :disabled="running"
                    @click="runSimulation"
                >
                    <Play class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ running ? "Comparing changes…" : "Compare changes" }}
                </button>
            </div>
        </div>

        <div
            class="rounded-lg tone-info px-4 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2"
        >
            <span
                >Try different changes here. Your saved tasks and study times
                stay the same.</span
            >
        </div>

        <p
            v-if="error"
            role="alert"
            class="rounded-lg tone-danger px-4 py-2.5 text-xs"
        >
            {{ error }}
        </p>

        <LoadingSkeleton v-if="loading" :rows="3" />

        <div
            v-else-if="result"
            class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5"
        >
            <!-- Controls -->
            <section class="@min-[50rem]/workspace:col-span-5 space-y-4">
                <!-- Possible new task -->
                <div class="panel p-5 space-y-3">
                    <h2
                        class="font-display text-sm font-semibold text-fg flex items-center gap-2"
                    >
                        <Plus class="w-4 h-4 text-accent" aria-hidden="true" />
                        Possible new task
                    </h2>
                    <form
                        class="space-y-2.5"
                        @submit.prevent="addHypotheticalTask"
                    >
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">Task name</span>
                            <input
                                v-model="draftTask.title"
                                required
                                maxlength="140"
                                placeholder="e.g., Extra Data Structures Lab"
                                class="input-field py-2! text-xs"
                            />
                        </label>
                        <div
                            class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end"
                        >
                            <label
                                class="block min-w-0 text-xs text-fg-secondary"
                            >
                                <span class="mb-1 block">Due date</span>
                                <input
                                    v-model="draftTask.due_date"
                                    type="date"
                                    required
                                    class="input-field py-2! text-xs"
                                />
                            </label>
                            <label
                                class="block min-w-0 text-xs text-fg-secondary"
                            >
                                <span class="mb-1 block"
                                    >Estimated time (hours)</span
                                >
                                <input
                                    v-model.number="draftTask.estimated_hours"
                                    type="number"
                                    step="0.25"
                                    min="0.25"
                                    max="80"
                                    required
                                    class="input-field py-2! text-xs"
                                    placeholder="Hours"
                                />
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <select
                                v-model="draftTask.task_type"
                                aria-label="Task type"
                                class="input-field py-2! text-xs"
                            >
                                <option>Assignment</option>
                                <option>Project</option>
                                <option>Exam</option>
                                <option>Quiz</option>
                                <option>Report</option>
                            </select>
                            <button
                                type="submit"
                                class="btn-secondary w-full py-2! text-xs! justify-center"
                            >
                                Add to comparison
                            </button>
                        </div>
                    </form>
                    <ul
                        v-if="addedTasks.length"
                        class="divide-y divide-line border-t border-line pt-2 text-xs"
                    >
                        <li
                            v-for="(t, i) in addedTasks"
                            :key="i"
                            class="py-1.5 flex items-center justify-between gap-2"
                        >
                            <span class="truncate text-fg"
                                >{{ t.title }} ·
                                <span class="font-mono text-fg-muted"
                                    >{{ t.estimated_hours }}h ·
                                    {{ t.due_date }}</span
                                ></span
                            >
                            <button
                                type="button"
                                class="text-fg-muted hover:text-(--tone-danger-fg)"
                                aria-label="Remove possible task"
                                @click="
                                    addedTasks.splice(i, 1);
                                    runSimulation();
                                "
                            >
                                <Trash2
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </li>
                    </ul>
                </div>

                <!-- Override existing task -->
                <div class="panel p-5 space-y-3">
                    <h2
                        class="font-display text-sm font-semibold text-fg flex items-center gap-2"
                    >
                        <SlidersHorizontal
                            class="w-4 h-4 text-accent"
                            aria-hidden="true"
                        />
                        Adjust existing task
                    </h2>
                    <div class="flex items-center gap-2">
                        <select
                            v-model="draftOverrideTaskId"
                            aria-label="Select task to adjust"
                            class="input-field py-2! text-xs min-w-0 flex-1"
                        >
                            <option value="">Choose an active task...</option>
                            <option
                                v-for="t in selectableTasks"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.title }}
                            </option>
                        </select>
                        <button
                            type="button"
                            class="btn-secondary shrink-0 py-2! text-xs!"
                            :disabled="!draftOverrideTaskId"
                            @click="addTaskOverride"
                        >
                            Adjust
                        </button>
                    </div>
                    <div
                        v-for="(ov, i) in taskOverrides"
                        :key="ov.task_id"
                        class="rounded-lg bg-subtle p-3 space-y-2 text-xs"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium text-fg truncate">{{
                                ov.title
                            }}</span>
                            <button
                                type="button"
                                class="text-fg-muted hover:text-(--tone-danger-fg)"
                                aria-label="Remove task change"
                                @click="
                                    taskOverrides.splice(i, 1);
                                    runSimulation();
                                "
                            >
                                <Trash2
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <div
                            class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 items-end"
                        >
                            <label
                                class="block min-w-0 text-[11px] text-fg-muted"
                            >
                                <span class="mb-1 block">New due date</span>
                                <input
                                    v-model="ov.due_date"
                                    type="date"
                                    aria-label="New due date"
                                    class="input-field py-1.5! text-xs"
                                />
                            </label>
                            <label
                                class="block min-w-0 text-[11px] text-fg-muted"
                            >
                                <span class="mb-1 block"
                                    >Estimated time (hours)</span
                                >
                                <input
                                    v-model="ov.estimated_hours"
                                    type="number"
                                    step="0.25"
                                    min="0.25"
                                    max="80"
                                    aria-label="New estimated hours"
                                    class="input-field py-1.5! text-xs"
                                />
                            </label>
                        </div>
                        <label
                            class="inline-flex items-center gap-2 text-fg-secondary"
                        >
                            <input
                                v-model="ov.exclude"
                                type="checkbox"
                                class="accent-accent"
                            />
                            Leave this task out of the comparison
                        </label>
                    </div>
                </div>

                <!-- Study and review time -->
                <div class="panel p-5 space-y-3.5 text-xs">
                    <h2 class="font-display text-sm font-semibold text-fg">
                        Study and review time
                    </h2>
                    <div
                        class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start"
                    >
                        <div class="min-w-0">
                            <label
                                for="sim-extra-min"
                                class="block text-[11px] text-fg-muted mb-1 sm:min-h-8 sm:flex sm:items-end"
                                >Change to daily study time (minutes)</label
                            >
                            <input
                                id="sim-extra-min"
                                v-model.number="extraDailyMinutes"
                                type="number"
                                min="-360"
                                max="360"
                                step="15"
                                class="input-field py-1.5! text-xs"
                            />
                            <p class="mt-1 text-[11px] text-fg-muted">
                                Use a minus sign to reduce time.
                            </p>
                        </div>
                        <div class="min-w-0">
                            <label
                                for="sim-cap"
                                class="block text-[11px] text-fg-muted mb-1 sm:min-h-8 sm:flex sm:items-end"
                                >Daily study limit (minutes)</label
                            >
                            <input
                                id="sim-cap"
                                v-model="dailyLimitOverride"
                                type="number"
                                min="30"
                                max="720"
                                placeholder="Current"
                                class="input-field py-1.5! text-xs"
                            />
                        </div>
                        <div class="min-w-0 sm:col-span-2">
                            <label
                                for="sim-rev"
                                class="block text-[11px] text-fg-muted mb-1"
                                >Extra flashcard review time (minutes)</label
                            >
                            <input
                                id="sim-rev"
                                v-model.number="extraReviewMinutes"
                                type="number"
                                min="0"
                                max="600"
                                step="15"
                                class="input-field py-1.5! text-xs"
                            />
                        </div>
                    </div>
                    <div
                        class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_auto] gap-2.5 items-end pt-1"
                    >
                        <div class="min-w-0">
                            <label
                                for="sim-unavail-date"
                                class="block text-[11px] text-fg-muted mb-1"
                                >Day to mark unavailable</label
                            >
                            <input
                                id="sim-unavail-date"
                                v-model="unavailableDate"
                                type="date"
                                aria-label="Mark date unavailable"
                                class="input-field py-1.5! text-xs"
                            />
                        </div>
                        <button
                            type="button"
                            class="btn-secondary w-full sm:w-auto justify-center whitespace-nowrap py-1.5! text-xs!"
                            @click="addUnavailableDate"
                        >
                            Mark day unavailable
                        </button>
                    </div>
                    <div
                        v-if="unavailableDates.length"
                        class="flex flex-wrap gap-1.5"
                    >
                        <button
                            v-for="d in unavailableDates"
                            :key="d"
                            type="button"
                            class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-[11px] font-mono tone-danger"
                            @click="
                                unavailableDates = unavailableDates.filter(
                                    (x) => x !== d,
                                );
                                runSimulation();
                            "
                        >
                            {{ d }} ×
                        </button>
                    </div>
                </div>
            </section>

            <!-- Comparison Output -->
            <section class="@min-[50rem]/workspace:col-span-7 space-y-4">
                <div class="panel overflow-hidden">
                    <div
                        class="px-5 py-4 border-b border-line flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
                    >
                        <h2
                            class="font-display text-base font-semibold text-fg"
                        >
                            Current schedule vs simulated
                        </h2>
                        <span
                            class="font-mono text-xs text-fg-muted whitespace-nowrap"
                            >{{ result.period_start }} →
                            {{ result.period_end }}</span
                        >
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-104 text-xs">
                            <thead>
                                <tr
                                    class="border-b border-line text-fg-muted text-left"
                                >
                                    <th
                                        class="px-4 sm:px-5 py-2.5 font-medium whitespace-nowrap"
                                    >
                                        Metric
                                    </th>
                                    <th
                                        class="px-3 py-2.5 font-medium text-right whitespace-nowrap"
                                    >
                                        Current
                                    </th>
                                    <th
                                        class="px-3 py-2.5 font-medium text-right whitespace-nowrap"
                                    >
                                        With changes
                                    </th>
                                    <th
                                        class="px-4 sm:px-5 py-2.5 font-medium text-right whitespace-nowrap"
                                    >
                                        Change
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <tr>
                                    <td
                                        class="px-4 sm:px-5 py-2.5 text-fg-secondary whitespace-nowrap"
                                    >
                                        Status
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right whitespace-nowrap"
                                    >
                                        <span
                                            class="inline-flex items-center whitespace-nowrap rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                            :class="
                                                classificationTone(
                                                    result.baseline
                                                        .classification,
                                                )
                                            "
                                            >{{
                                                forecastLabel(
                                                    result.baseline
                                                        .classification,
                                                )
                                            }}</span
                                        >
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right whitespace-nowrap"
                                    >
                                        <span
                                            class="inline-flex items-center whitespace-nowrap rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                            :class="
                                                classificationTone(
                                                    result.simulated
                                                        .classification,
                                                )
                                            "
                                            >{{
                                                forecastLabel(
                                                    result.simulated
                                                        .classification,
                                                )
                                            }}</span
                                        >
                                    </td>
                                    <td
                                        class="px-4 sm:px-5 py-2.5 text-right font-mono text-fg-muted whitespace-nowrap"
                                    >
                                        —
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-5 py-2.5 text-fg-secondary">
                                        Required study time
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.baseline
                                                    .total_required_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono font-semibold text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.simulated
                                                    .total_required_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-2.5 text-right font-mono font-semibold"
                                        :class="
                                            deltaClass(
                                                result.delta.required_minutes,
                                            )
                                        "
                                    >
                                        {{
                                            fmtDelta(
                                                result.delta.required_minutes,
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-5 py-2.5 text-fg-secondary">
                                        Time available to study
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.baseline
                                                    .usable_capacity_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono font-semibold text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.simulated
                                                    .usable_capacity_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-2.5 text-right font-mono font-semibold"
                                        :class="
                                            deltaClass(
                                                result.delta
                                                    .usable_capacity_minutes,
                                                true,
                                            )
                                        "
                                    >
                                        {{
                                            fmtDelta(
                                                result.delta
                                                    .usable_capacity_minutes,
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-5 py-2.5 text-fg-secondary">
                                        Share of study time needed
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            result.baseline
                                                .utilization_percent === null
                                                ? "—"
                                                : `${result.baseline.utilization_percent}%`
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono font-semibold text-fg"
                                    >
                                        {{
                                            result.simulated
                                                .utilization_percent === null
                                                ? "—"
                                                : `${result.simulated.utilization_percent}%`
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-2.5 text-right font-mono font-semibold"
                                        :class="
                                            deltaClass(
                                                result.delta
                                                    .utilization_percent,
                                            )
                                        "
                                    >
                                        {{
                                            fmtDelta(
                                                result.delta
                                                    .utilization_percent,
                                                true,
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-5 py-2.5 text-fg-secondary">
                                        Extra time needed
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.baseline
                                                    .capacity_shortfall_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono font-semibold text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.simulated
                                                    .capacity_shortfall_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-2.5 text-right font-mono font-semibold"
                                        :class="
                                            deltaClass(
                                                result.delta.shortfall_minutes,
                                            )
                                        "
                                    >
                                        {{
                                            fmtDelta(
                                                result.delta.shortfall_minutes,
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-5 py-2.5 text-fg-secondary">
                                        Time needed for flashcards
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.baseline
                                                    .review_workload_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            formatMinutes(
                                                result.simulated
                                                    .review_workload_minutes,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-2.5 text-right font-mono text-fg-muted"
                                    >
                                        {{
                                            fmtDelta(
                                                result.delta.review_minutes,
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-5 py-2.5 text-fg-secondary">
                                        Tasks without enough time
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono text-fg"
                                    >
                                        {{
                                            result.baseline.deadline_shortfalls
                                                .length
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-mono font-semibold text-fg"
                                    >
                                        {{
                                            result.simulated.deadline_shortfalls
                                                .length
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-2.5 text-right font-mono font-semibold"
                                        :class="
                                            deltaClass(
                                                result.delta
                                                    .shortfall_tasks_count,
                                            )
                                        "
                                    >
                                        {{
                                            result.delta.shortfall_tasks_count >
                                            0
                                                ? `+${result.delta.shortfall_tasks_count}`
                                                : result.delta
                                                      .shortfall_tasks_count
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Derived recommendations -->
                <div class="panel p-5 space-y-2.5">
                    <h3 class="font-display text-sm font-semibold text-fg">
                        Derived observations
                    </h3>
                    <ul
                        class="space-y-1.5 text-xs text-fg-secondary list-disc pl-4"
                    >
                        <li
                            v-for="(note, idx) in result.recommendations"
                            :key="idx"
                        >
                            {{ note }}
                        </li>
                    </ul>
                </div>

                <!-- Tasks without enough time detail -->
                <div
                    v-if="result.simulated.deadline_shortfalls.length"
                    class="rounded-lg tone-danger px-4 py-3 text-xs space-y-1.5"
                >
                    <div class="font-semibold flex items-center gap-1.5">
                        <AlertCircle class="w-3.5 h-3.5" aria-hidden="true" />
                        Tasks that may not fit ({{
                            result.simulated.deadline_shortfalls.length
                        }})
                    </div>
                    <ul class="space-y-0.5 pl-5 list-disc">
                        <li
                            v-for="sf in result.simulated.deadline_shortfalls"
                            :key="sf.id"
                        >
                            <span class="font-medium">{{ sf.title }}</span>
                            <span
                                v-if="sf.is_hypothetical"
                                class="ml-1 font-mono text-[10px]"
                                >(possible task)</span
                            >
                            — due {{ sf.due_date || "unscheduled" }},
                            {{ formatMinutes(sf.shortfall_minutes) }} short
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
</template>
