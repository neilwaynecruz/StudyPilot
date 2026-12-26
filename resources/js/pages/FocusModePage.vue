<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Play, Pause, RotateCcw, CheckCircle2, Circle, Save, Wind, Footprints, Trees } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { useAuthStore } from '@/stores/auth';
import { todayIso } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import BotanicalHorizon from '@/components/BotanicalHorizon.vue';

const route = useRoute();
const router = useRouter();
const app = useAppStore();
const auth = useAuthStore();

// Scope persisted timer state to the signed-in user so accounts never leak state
function newFocusSessionId() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

const storageKey = computed(() => `studypilot_focus_timer_v1_${auth.user?.id || 'guest'}`);

const subjects = ref([]);
const tasks = ref([]);
const reviewers = ref([]);

const initialMinutes = Math.min(180, Math.max(1, Math.trunc(Number(route.query.minutes) || 25)));
const phase = ref('focus'); // focus | break | long_break | stopwatch
const durations = ref({
    focus: initialMinutes,
    break: 5,
    long_break: 15,
});

const remainingSeconds = ref(durations.value.focus * 60);
const focusElapsedSeconds = ref(0);
const phaseElapsedSeconds = ref(0);
const running = ref(false);
let startedAtMs = null;
let accumulatedPhaseSeconds = 0;
let accumulatedFocusSeconds = 0;
let intervalId = null;
let completionNotified = false;
let focusSessionId = null;

const selectedType = ref(route.query.reviewer_id ? 'reviewer' : 'task');
const selectedTaskId = ref(route.query.task_id ? Number(route.query.task_id) : '');
const selectedReviewerId = ref(route.query.reviewer_id ? Number(route.query.reviewer_id) : '');
const linkedStudyBlockId = ref(route.query.study_block_id ? Number(route.query.study_block_id) : null);
const isRecoveryBlock = computed(() => route.query.recovery === '1');
const notes = ref('');
const focusRating = ref(4);
const saving = ref(false);
const loadingItems = ref(true);

const activeTask = computed(() => tasks.value.find((t) => Number(t.id) === Number(selectedTaskId.value)) || null);
const activeReviewer = computed(() => reviewers.value.find((r) => Number(r.id) === Number(selectedReviewerId.value)) || null);

const isBreak = computed(() => phase.value === 'break' || phase.value === 'long_break');

const SCENE_STORAGE_KEY = 'studypilot_focus_scene_v1';
const sceneOptions = [
    { id: 'breeze', label: 'Breeze', icon: Wind },
    { id: 'walk', label: 'Walk', icon: Footprints },
    { id: 'still', label: 'Still', icon: Trees },
];

function loadSavedScene() {
    try {
        const saved = localStorage.getItem(SCENE_STORAGE_KEY);
        if (saved && ['breeze', 'walk', 'still'].includes(saved)) return saved;
    } catch {
        // storage unavailable
    }
    return 'breeze';
}

const scene = ref(loadSavedScene());

function selectScene(next) {
    scene.value = next;
    try {
        localStorage.setItem(SCENE_STORAGE_KEY, next);
    } catch {
        // storage unavailable
    }
}

const targetSeconds = computed(() => {
    if (phase.value === 'stopwatch') return 0;
    return Math.max(1, Number(durations.value[phase.value]) || 25) * 60;
});

const phaseProgress = computed(() => {
    if (phase.value === 'stopwatch') return -1;
    if (targetSeconds.value <= 0) return 0;
    return Math.min(1, Math.max(0, phaseElapsedSeconds.value / targetSeconds.value));
});

const phaseCompleted = computed(
    () => phase.value !== 'stopwatch' && remainingSeconds.value === 0 && phaseElapsedSeconds.value > 0,
);

const displayTime = computed(() => {
    const secs = phase.value === 'stopwatch' ? phaseElapsedSeconds.value : remainingSeconds.value;
    const m = Math.floor(secs / 60);
    const s = secs % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});

const resolvedSubjectId = computed(() => {
    if (selectedType.value === 'task' && activeTask.value) return activeTask.value.subject_id;
    if (selectedType.value === 'reviewer' && activeReviewer.value) return activeReviewer.value.subject_id;
    return subjects.value[0]?.id || '';
});

function persistTimer() {
    try {
        localStorage.setItem(storageKey.value, JSON.stringify({
            phase: phase.value,
            durations: durations.value,
            accumulatedPhaseSeconds,
            accumulatedFocusSeconds,
            startedAtMs: running.value ? startedAtMs : null,
            running: running.value,
            selectedType: selectedType.value,
            selectedTaskId: selectedTaskId.value,
            selectedReviewerId: selectedReviewerId.value,
            notes: notes.value,
            linkedStudyBlockId: linkedStudyBlockId.value,
            focusSessionId,
            focusRating: focusRating.value,
        }));
    } catch {
        // storage unavailable
    }
}

function livePhaseSeconds() {
    if (!running.value || !startedAtMs) return 0;
    const elapsed = Math.max(0, Math.floor((Date.now() - startedAtMs) / 1000));
    return phase.value === 'stopwatch'
        ? elapsed
        : Math.min(elapsed, Math.max(0, targetSeconds.value - accumulatedPhaseSeconds));
}

function syncFromClock() {
    const live = livePhaseSeconds();
    phaseElapsedSeconds.value = accumulatedPhaseSeconds + live;
    // Break time is intentionally excluded from logged study seconds
    focusElapsedSeconds.value = isBreak.value ? accumulatedFocusSeconds : accumulatedFocusSeconds + live;

    if (phase.value !== 'stopwatch') {
        const left = Math.max(0, targetSeconds.value - phaseElapsedSeconds.value);
        remainingSeconds.value = left;
        if (left === 0 && running.value) {
            pauseTimer();
            if (!completionNotified) {
                completionNotified = true;
                app.toast(isBreak.value ? 'Break complete. Ready to focus again.' : 'Focus block complete. Save your session below.');
            }
        }
    }
}

function switchPhase(next) {
    pauseTimer();
    phase.value = next;
    accumulatedPhaseSeconds = 0;
    phaseElapsedSeconds.value = 0;
    completionNotified = false;
    if (next !== 'stopwatch') {
        remainingSeconds.value = Math.max(1, Number(durations.value[next]) || 25) * 60;
    }
    persistTimer();
}

/**
 * @param {'focus' | 'break' | 'long_break'} key
 * @param {Event} event
 */
function updateDuration(key, event) {
    if (!(event.currentTarget instanceof HTMLInputElement)) return;
    const clean = Math.min(180, Math.max(1, Math.trunc(Number(event.currentTarget.value) || 1)));
    durations.value[key] = clean;
    if (phase.value === key && !running.value) {
        accumulatedPhaseSeconds = 0;
        phaseElapsedSeconds.value = 0;
        remainingSeconds.value = clean * 60;
    }
    persistTimer();
}

function startTimer() {
    if (running.value) return;
    if (phase.value !== 'stopwatch' && remainingSeconds.value === 0) {
        accumulatedPhaseSeconds = 0;
        remainingSeconds.value = targetSeconds.value;
    }
    completionNotified = false;
    focusSessionId ??= newFocusSessionId();
    running.value = true;
    startedAtMs = Date.now();
    persistTimer();
    intervalId = setInterval(syncFromClock, 500);
}

function pauseTimer() {
    if (running.value && startedAtMs) {
        const delta = livePhaseSeconds();
        accumulatedPhaseSeconds += delta;
        if (!isBreak.value) {
            accumulatedFocusSeconds += delta;
        }
    }
    startedAtMs = null;
    running.value = false;
    if (intervalId) {
        clearInterval(intervalId);
        intervalId = null;
    }
    syncFromClock();
    persistTimer();
}

function resetTimer() {
    if (intervalId) {
        clearInterval(intervalId);
        intervalId = null;
    }
    running.value = false;
    startedAtMs = null;
    accumulatedPhaseSeconds = 0;
    phaseElapsedSeconds.value = 0;
    if (!isBreak.value) {
        accumulatedFocusSeconds = 0;
        focusElapsedSeconds.value = 0;
        focusSessionId = null;
    }
    remainingSeconds.value = phase.value === 'stopwatch' ? 0 : targetSeconds.value;
    completionNotified = false;
    persistTimer();
}

async function toggleSubtask(st) {
    if (!activeTask.value) return;
    try {
        const { data } = await api.patch(`/tasks/${activeTask.value.id}/subtasks/${st.id}`, {
            is_completed: !st.is_completed,
        });
        st.is_completed = data.data.is_completed;
        void app.fetchMilestones(true).catch(() => {});
    } catch {
        app.toast('Could not update subtask.', 'error');
    }
}

async function finishAndSave() {
    if (saving.value || loadingItems.value) return;
    pauseTimer();
    const subjectId = resolvedSubjectId.value;
    if (!subjectId) {
        app.toast('Add a subject before saving a session.', 'error');
        return;
    }
    if (focusElapsedSeconds.value < 60) {
        app.toast('Focus for at least one minute before saving.', 'error');
        return;
    }
    const mins = Math.min(720, Math.floor(focusElapsedSeconds.value / 60));
    focusSessionId ??= newFocusSessionId();
    persistTimer();
    saving.value = true;
    try {
        await api.post('/study-sessions', {
            subject_id: subjectId,
            task_id: selectedType.value === 'task' && activeTask.value ? activeTask.value.id : null,
            reviewer_id: selectedType.value === 'reviewer' && activeReviewer.value ? activeReviewer.value.id : null,
            study_block_id: linkedStudyBlockId.value || null,
            focus_session_id: focusSessionId,
            duration_minutes: mins,
            session_date: todayIso(),
            focus_rating: focusRating.value,
            notes: notes.value || null,
        });
        app.toast(`Saved ${mins}-minute study session.`);
        notes.value = '';
        accumulatedFocusSeconds = 0;
        focusElapsedSeconds.value = 0;
        focusSessionId = null;
        linkedStudyBlockId.value = null;
        resetTimer();
        router.push('/study-sessions');
        void app.fetchMilestones().catch(() => {});
    } catch (error) {
        app.toast(extractErrorMessage(error, 'We couldn’t confirm the save. You can retry this session safely.'), 'error');
    } finally {
        saving.value = false;
    }
}

function restoreTimer() {
    try {
        const raw = localStorage.getItem(storageKey.value);
        if (!raw) return false;
        const saved = JSON.parse(raw);
        if (!saved) return false;
        const incomingFocusQuery = route.query.task_id || route.query.reviewer_id || route.query.study_block_id;
        const conflicts = [
            [route.query.task_id, saved.selectedTaskId],
            [route.query.reviewer_id, saved.selectedReviewerId],
            [route.query.study_block_id, saved.linkedStudyBlockId],
        ].some(([requested, previous]) => requested && Number(requested) !== Number(previous));
        if (incomingFocusQuery && conflicts) return false;
        phase.value = saved.phase || 'focus';
        if (saved.durations) durations.value = { ...durations.value, ...saved.durations };
        accumulatedPhaseSeconds = Number(saved.accumulatedPhaseSeconds) || 0;
        accumulatedFocusSeconds = Number(saved.accumulatedFocusSeconds) || 0;
        selectedType.value = saved.selectedType || selectedType.value;
        if (saved.selectedTaskId) selectedTaskId.value = saved.selectedTaskId;
        if (saved.selectedReviewerId) selectedReviewerId.value = saved.selectedReviewerId;
        notes.value = saved.notes || '';
        linkedStudyBlockId.value = saved.linkedStudyBlockId ?? linkedStudyBlockId.value;
        focusSessionId = saved.focusSessionId ?? null;
        focusRating.value = saved.focusRating ?? 4;
        if (saved.running && saved.startedAtMs) {
            startedAtMs = Number(saved.startedAtMs);
            running.value = true;
            syncFromClock();
            if (running.value && !intervalId) intervalId = setInterval(syncFromClock, 500);
        } else {
            syncFromClock();
        }
        return true;
    } catch {
        return false;
    }
}

async function loadFocusOptions(silent = false) {
    try {
        const [subData, tRes, rRes] = await Promise.all([
            app.fetchSubjects(),
            api.get('/tasks'),
            api.get('/reviewers'),
        ]);
        subjects.value = subData;
        tasks.value = tRes.data.data.filter((t) => t.status !== 'Completed');
        reviewers.value = rRes.data.data;

        if (!selectedTaskId.value && selectedType.value === 'task' && tasks.value.length) {
            selectedTaskId.value = tasks.value[0].id;
        }
        if (!selectedReviewerId.value && selectedType.value === 'reviewer' && reviewers.value.length) {
            selectedReviewerId.value = reviewers.value[0].id;
        }
    } catch {
        if (!silent) {
            app.toast('Your study items couldn’t load. Reload before saving a session.', 'error');
        }
    } finally {
        loadingItems.value = false;
    }
}

onMounted(async () => {
    // Restore synchronously before network requests so reload immediately shows saved state
    restoreTimer();
    await loadFocusOptions(false);
});

useSyncRefresh(['sessions', 'planner', 'tasks', 'subjects', 'reviewers'], () => loadFocusOptions(true));

onBeforeUnmount(() => {
    if (intervalId) {
        clearInterval(intervalId);
        intervalId = null;
    }
});
</script>

<template>
    <div class="max-w-4xl mx-auto space-y-6">
        <div class="flex items-baseline justify-between gap-4">
            <div>
                <h1 class="page-title text-fg">Focus mode</h1>
                <p class="text-sm text-fg-secondary mt-0.5">
                    Time a study session and link it to a task or study note.
                    <span v-if="linkedStudyBlockId && isRecoveryBlock" class="ml-1 font-medium text-accent">Recovery block — saving this session updates your recovery plan progress.</span>
                    <span v-else-if="linkedStudyBlockId" class="ml-1 font-medium text-accent">Saving this session also marks the planned study time complete.</span>
                </p>
            </div>
        </div>

        <!-- Signature serene botanical timer stage -->
        <section
            class="botanical-hero px-5 pt-6 pb-36 sm:px-8 sm:pt-8 sm:pb-44 flex flex-col items-center text-center"
            :class="{ 'is-break-stage': isBreak }"
        >
            <BotanicalHorizon
                variant="focus"
                :scene="scene"
                :running="running"
                :is-break="isBreak"
                :completed="phaseCompleted"
                :progress="phaseProgress"
            />

            <!-- Symmetrical top bar: Timer modes left, Scene ambience right -->
            <div class="relative z-10 w-full flex flex-col md:flex-row items-center justify-between gap-3">
                <div role="tablist" aria-label="Timer mode" class="inline-flex flex-wrap justify-center gap-1 rounded-full border border-line/90 bg-surface/88 backdrop-blur-md p-1 shadow-xs">
                    <button
                        v-for="tab in [
                            { id: 'focus', label: 'Focus' },
                            { id: 'break', label: 'Break' },
                            { id: 'long_break', label: 'Long break' },
                            { id: 'stopwatch', label: 'Stopwatch' },
                        ]"
                        :key="tab.id"
                        type="button"
                        role="tab"
                        :aria-selected="phase === tab.id"
                        @click="switchPhase(tab.id)"
                        class="px-3.5 py-1.5 rounded-full text-xs sm:text-[13px] font-medium transition"
                        :class="phase === tab.id
                            ? 'bg-accent text-accent-fg font-semibold shadow-xs'
                            : 'text-fg-secondary hover:text-fg'"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div
                    role="radiogroup"
                    aria-label="Focus scene animation"
                    class="inline-flex items-center gap-0.5 rounded-full border border-line/90 bg-surface/85 backdrop-blur-md p-1 shadow-xs"
                >
                    <button
                        v-for="opt in sceneOptions"
                        :key="opt.id"
                        type="button"
                        role="radio"
                        :aria-checked="scene === opt.id"
                        @click="selectScene(opt.id)"
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium transition"
                        :class="scene === opt.id
                            ? 'bg-accent-soft text-accent font-semibold'
                            : 'text-fg-muted hover:text-fg'"
                    >
                        <component :is="opt.icon" class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>{{ opt.label }}</span>
                    </button>
                </div>
            </div>

            <!-- Active focus context pill with live session pulse -->
            <div class="relative z-10 mt-7 sm:mt-9 inline-flex items-center gap-2 text-xs text-fg-secondary font-medium max-w-md bg-surface/82 backdrop-blur-md border border-line/80 rounded-full px-4 py-1.5 shadow-xs">
                <span
                    class="w-2 h-2 rounded-full shrink-0 transition-colors"
                    :class="running
                        ? (isBreak ? 'bg-(--accent-apricot) animate-pulse' : 'bg-accent animate-pulse')
                        : 'bg-fg-muted/45'"
                    aria-hidden="true"
                />
                <span class="truncate">
                    <template v-if="isBreak">Take a short breather — break time is not added to study hours.</template>
                    <template v-else-if="selectedType === 'task' && activeTask">
                        <span class="font-mono font-semibold text-accent">{{ activeTask.subject?.code }}</span> · {{ activeTask.title }}
                    </template>
                    <template v-else-if="selectedType === 'reviewer' && activeReviewer">
                        <span class="font-mono font-semibold text-accent">{{ activeReviewer.subject?.code }}</span> · {{ activeReviewer.topic }}
                    </template>
                    <template v-else>Select a task or reviewer below</template>
                </span>
            </div>

            <!-- Centerpiece countdown + whisper-thin session progress bar -->
            <div class="relative z-10 my-6 sm:my-7 flex flex-col items-center">
                <div class="font-mono font-bold text-6xl sm:text-[88px] leading-none tracking-tight text-fg tabular-nums select-none">
                    {{ displayTime }}
                </div>
                <div
                    v-if="phase !== 'stopwatch'"
                    class="mt-4 w-44 sm:w-52 h-1 rounded-full bg-fg/10 overflow-hidden"
                    aria-hidden="true"
                >
                    <div
                        class="h-full rounded-full transition-all duration-700 ease-linear"
                        :class="isBreak ? 'bg-(--accent-apricot)' : 'bg-accent'"
                        :style="{ width: `${Math.round(phaseProgress * 100)}%` }"
                    />
                </div>
            </div>

            <!-- Primary transport buttons -->
            <div class="relative z-10 flex items-center justify-center gap-3">
                <button
                    type="button"
                    @click="running ? pauseTimer() : startTimer()"
                    class="inline-flex items-center justify-center gap-2 rounded-full bg-accent hover:bg-accent-hover text-accent-fg font-semibold min-w-34 px-8 py-3 text-sm shadow-sm transition"
                >
                    <Pause v-if="running" class="w-4 h-4" aria-hidden="true" />
                    <Play v-else class="w-4 h-4" aria-hidden="true" />
                    {{ running ? 'Pause' : 'Start' }}
                </button>
                <button
                    type="button"
                    @click="resetTimer"
                    class="inline-flex items-center justify-center gap-2 rounded-full border border-line-strong bg-surface/92 backdrop-blur-md hover:bg-surface text-fg font-medium px-6 py-3 text-sm transition"
                >
                    <RotateCcw class="w-4 h-4" aria-hidden="true" />
                    Reset
                </button>
            </div>

            <!-- Unified frosted glass duration & logged-time control bar (aligned cleanly above diorama) -->
            <div class="relative z-10 mt-8 inline-flex flex-wrap items-center justify-center gap-x-5 gap-y-2.5 rounded-2xl border border-line/85 bg-surface/80 backdrop-blur-md px-5 py-3 shadow-xs">
                <label class="inline-flex items-center gap-2 text-xs text-fg-secondary">
                    <span class="font-medium">Focus</span>
                    <input
                        type="number"
                        min="1"
                        max="180"
                        :value="durations.focus"
                        @change="updateDuration('focus', $event)"
                        class="w-13 text-center font-mono text-xs font-semibold rounded-lg border border-line-strong bg-canvas/90 py-1 text-fg"
                    />
                    <span class="text-[11px] text-fg-muted">m</span>
                </label>

                <label class="inline-flex items-center gap-2 text-xs text-fg-secondary">
                    <span class="font-medium">Break</span>
                    <input
                        type="number"
                        min="1"
                        max="60"
                        :value="durations.break"
                        @change="updateDuration('break', $event)"
                        class="w-13 text-center font-mono text-xs font-semibold rounded-lg border border-line-strong bg-canvas/90 py-1 text-fg"
                    />
                    <span class="text-[11px] text-fg-muted">m</span>
                </label>

                <label class="inline-flex items-center gap-2 text-xs text-fg-secondary">
                    <span class="font-medium">Long</span>
                    <input
                        type="number"
                        min="1"
                        max="90"
                        :value="durations.long_break"
                        @change="updateDuration('long_break', $event)"
                        class="w-13 text-center font-mono text-xs font-semibold rounded-lg border border-line-strong bg-canvas/90 py-1 text-fg"
                    />
                    <span class="text-[11px] text-fg-muted">m</span>
                </label>

                <span class="hidden sm:inline-block w-px h-4 bg-line-strong" aria-hidden="true" />

                <span class="font-mono text-[11px] text-fg-secondary">
                    Logged <strong class="text-fg">{{ Math.floor(focusElapsedSeconds / 60) }}m {{ focusElapsedSeconds % 60 }}s</strong>
                </span>
            </div>
        </section>

        <!-- Context & Session Save -->
        <div class="fluid-grid [--grid-min:20rem]">
            <section class="panel p-5 space-y-4">
                <div class="flex rounded-lg bg-subtle p-1 text-xs font-medium">
                    <button
                        type="button"
                        @click="selectedType = 'task'"
                        class="flex-1 py-1.5 rounded-md transition"
                        :class="selectedType === 'task' ? 'bg-surface text-fg shadow-xs font-semibold' : 'text-fg-secondary'"
                    >
                        Task
                    </button>
                    <button
                        type="button"
                        @click="selectedType = 'reviewer'"
                        class="flex-1 py-1.5 rounded-md transition"
                        :class="selectedType === 'reviewer' ? 'bg-surface text-fg shadow-xs font-semibold' : 'text-fg-secondary'"
                    >
                        Reviewer
                    </button>
                </div>

                <div v-if="selectedType === 'task'">
                    <label for="focus-task" class="block text-xs font-medium text-fg-secondary mb-1.5">Active task</label>
                    <select id="focus-task" v-model="selectedTaskId" class="input-field">
                        <option value="">Choose a task</option>
                        <option v-for="t in tasks" :key="t.id" :value="t.id">{{ t.subject?.code }} — {{ t.title }}</option>
                    </select>
                    <div v-if="activeTask" class="mt-3 flex flex-wrap items-center gap-2">
                        <StatusBadge :label="activeTask.risk_label" />
                        <span class="text-xs text-fg-muted">{{ activeTask.progress }}% complete</span>
                    </div>

                    <ul v-if="activeTask?.subtasks?.length" class="mt-4 pt-3 border-t border-line space-y-2">
                        <li v-for="st in activeTask.subtasks" :key="st.id">
                            <button type="button" @click="toggleSubtask(st)" class="flex items-start gap-2.5 text-left text-xs w-full">
                                <CheckCircle2 v-if="st.is_completed" class="w-4 h-4 text-accent shrink-0 mt-0.5" aria-hidden="true" />
                                <Circle v-else class="w-4 h-4 text-fg-muted shrink-0 mt-0.5" aria-hidden="true" />
                                <span :class="st.is_completed ? 'line-through text-fg-muted' : 'text-fg'">{{ st.title }}</span>
                            </button>
                        </li>
                    </ul>
                </div>

                <div v-else>
                    <label for="focus-reviewer" class="block text-xs font-medium text-fg-secondary mb-1.5">Reviewer topic</label>
                    <select id="focus-reviewer" v-model="selectedReviewerId" class="input-field">
                        <option value="">Choose a reviewer</option>
                        <option v-for="r in reviewers" :key="r.id" :value="r.id">{{ r.subject?.code }} — {{ r.topic }}</option>
                    </select>
                    <div v-if="activeReviewer" class="mt-3 rounded-lg bg-canvas border border-line p-3 text-xs text-fg-secondary whitespace-pre-line max-h-44 overflow-y-auto">
                        {{ activeReviewer.content || 'No notes yet.' }}
                    </div>
                </div>
            </section>

            <section class="panel p-5 flex flex-col justify-between gap-4">
                <div class="space-y-3">
                    <div>
                        <label for="focus-notes" class="block text-xs font-medium text-fg-secondary mb-1.5">Session notes</label>
                        <textarea id="focus-notes" v-model="notes" rows="3" placeholder="What did you cover or finish?" class="input-field" />
                    </div>
                    <div>
                        <label for="focus-rating" class="block text-xs font-medium text-fg-secondary mb-1.5">Focus rating</label>
                        <select id="focus-rating" v-model.number="focusRating" class="input-field">
                            <option :value="5">5 — Deep focus</option>
                            <option :value="4">4 — Good</option>
                            <option :value="3">3 — Moderate</option>
                            <option :value="2">2 — Distracted</option>
                            <option :value="1">1 — Rough</option>
                        </select>
                    </div>
                </div>
                <button type="button" :disabled="saving || loadingItems" @click="finishAndSave" class="btn-primary w-full py-2.5!">
                    <Save class="w-4 h-4" aria-hidden="true" />
                    {{ saving ? 'Saving…' : 'Save study session' }}
                </button>
            </section>
        </div>
    </div>
</template>
