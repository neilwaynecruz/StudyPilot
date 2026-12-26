<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Play, Pause, RotateCcw, CheckCircle2, Circle, Save, Wind, Footprints, Trees, BookOpen, Coffee, Clock3, NotebookPen } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { useAuthStore } from '@/stores/auth';
import { todayIso } from '@/lib/format';
import StatusBadge from '@/components/StatusBadge.vue';
import FocusLandscape from '@/components/FocusLandscape.vue';
import FocusCompanion from '@/components/FocusCompanion.vue';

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

const studyItem = computed(() => selectedType.value === 'task' ? activeTask.value : activeReviewer.value);
const durationModes = [
    { id: 'focus', label: 'Focus', max: 180 },
    { id: 'break', label: 'Break', max: 60 },
    { id: 'long_break', label: 'Long break', max: 90 },
];
const timerModes = [...durationModes, { id: 'stopwatch', label: 'Stopwatch' }];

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
    <div class="focus-page @container mx-auto max-w-5xl space-y-5">
        <header :class="{ compact: !linkedStudyBlockId }">
            <h1 class="page-title text-fg">Focus mode</h1>
            <p class="text-sm text-fg-secondary mt-0.5">
                <span class="intro">Time a study session for a task or reviewer.</span>
                <span v-if="linkedStudyBlockId && isRecoveryBlock" class="ml-1 font-medium text-accent">Recovery block — saving this session updates your recovery plan progress.</span>
                <span v-else-if="linkedStudyBlockId" class="ml-1 font-medium text-accent">Saving this session also marks the planned study time complete.</span>
            </p>
        </header>

        <section class="panel overflow-hidden rounded-[1.35rem]!" aria-label="Study timer">
            <div class="focus-scene relative isolate overflow-hidden text-center">
                <FocusLandscape :scene="scene" />

                <div role="group" aria-label="Timer mode" class="switches modes">
                    <button
                        v-for="mode in timerModes"
                        :key="mode.id"
                        type="button"
                        :aria-pressed="phase === mode.id"
                        @click="switchPhase(mode.id)"
                    >
                        {{ mode.label }}
                    </button>
                </div>
                <div role="group" aria-label="Focus scene animation" class="switches scenes">
                    <button
                        v-for="opt in sceneOptions"
                        :key="opt.id"
                        type="button"
                        :aria-pressed="scene === opt.id"
                        @click="selectScene(opt.id)"
                    >
                        <component :is="opt.icon" class="size-4" aria-hidden="true" />
                        {{ opt.label }}
                    </button>
                </div>

                <FocusCompanion
                    :scene="scene"
                    :running="running"
                    :is-break="isBreak"
                    :completed="phaseCompleted"
                />

                <div class="timer-face flex w-full flex-col items-center">
                    <div class="context inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-xs font-medium @lg:text-sm">
                        <CheckCircle2 v-if="phaseCompleted" class="size-4 shrink-0" aria-hidden="true" />
                        <Coffee v-else-if="isBreak" class="size-4 shrink-0" aria-hidden="true" />
                        <BookOpen v-else class="size-4 shrink-0" aria-hidden="true" />
                        <span v-if="phaseCompleted">{{ isBreak ? 'Break complete' : 'Focus complete' }}</span>
                        <span v-else-if="isBreak">Break time won’t be logged</span>
                        <span v-else-if="studyItem" class="truncate">
                            <strong v-if="studyItem.subject?.code" class="text-accent">{{ studyItem.subject.code }} · </strong>
                            {{ selectedType === 'task' ? studyItem.title : studyItem.topic }}
                        </span>
                        <span v-else>Choose a task or reviewer below</span>
                    </div>

                    <div
                        role="timer"
                        :aria-label="phase === 'stopwatch' ? 'Time elapsed' : 'Time remaining'"
                        class="digits select-none font-bold tabular-nums"
                        :class="{ extended: displayTime.length > 5 }"
                    >
                        <span class="sr-only">{{ displayTime }}</span>
                        <span v-for="(digit, index) in displayTime" :key="index" aria-hidden="true" :class="{ numeral: digit !== ':' }">{{ digit }}</span>
                    </div>

                    <div class="trail" :class="{ invisible: phase === 'stopwatch' }" aria-hidden="true">
                        <div class="distance" :style="{ width: Math.max(0, phaseProgress) * 100 + '%' }" />
                    </div>

                    <div class="flex items-center justify-center gap-3">
                        <button type="button" class="transport primary" @click="running ? pauseTimer() : startTimer()">
                            <Pause v-if="running" class="size-4" fill="currentColor" aria-hidden="true" />
                            <Play v-else class="size-4" fill="currentColor" aria-hidden="true" />
                            {{ running ? 'Pause' : 'Start' }}
                        </button>
                        <button type="button" class="transport reset" @click="resetTimer">
                            <RotateCcw class="size-4" aria-hidden="true" />
                            Reset
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex flex-col items-center justify-between gap-3 p-3 @sm:p-4 @2xl:flex-row @2xl:px-6">
                <div class="flex items-center gap-2 text-sm text-fg-secondary">
                    <Clock3 class="size-4 text-accent" aria-hidden="true" />
                    Logged
                    <strong class="font-semibold tabular-nums text-fg">{{ Math.floor(focusElapsedSeconds / 60) }}m {{ focusElapsedSeconds % 60 }}s</strong>
                </div>
                <div class="grid w-full grid-cols-3 gap-2 @2xl:flex @2xl:w-auto @2xl:gap-5">
                    <label
                        v-for="mode in durationModes"
                        :key="mode.id"
                        class="flex min-w-0 flex-col items-center gap-1.5 text-xs font-medium text-fg-secondary @lg:flex-row @lg:justify-center @lg:gap-2 @3xl:text-sm"
                    >
                        {{ mode.label }}
                        <span class="relative w-full max-w-22 @lg:w-20">
                            <input
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :max="mode.max"
                                :value="durations[mode.id]"
                                @change="updateDuration(mode.id, $event)"
                                class="minutes h-11 w-full rounded-xl border border-line-strong bg-canvas pl-1 pr-7 text-center text-base font-semibold tabular-nums text-fg"
                            />
                            <span class="pointer-events-none absolute inset-y-0 right-2 flex items-center text-xs">min</span>
                        </span>
                    </label>
                </div>
            </div>
        </section>

        <!-- Context & Session Save -->
        <div class="fluid-grid [--grid-min:20rem]">
            <section class="panel p-4 @sm:p-5 space-y-4">
                <h2 class="flex items-center gap-2 font-semibold"><BookOpen class="size-5 text-accent" aria-hidden="true" />Study material</h2>
                <div class="flex rounded-lg bg-subtle p-1 text-xs font-medium">
                    <button
                        type="button"
                        :aria-pressed="selectedType === 'task'"
                        @click="selectedType = 'task'"
                        class="min-h-10 flex-1 rounded-md text-sm transition"
                        :class="selectedType === 'task' ? 'bg-surface text-fg shadow-xs font-semibold' : 'text-fg-secondary'"
                    >
                        Task
                    </button>
                    <button
                        type="button"
                        :aria-pressed="selectedType === 'reviewer'"
                        @click="selectedType = 'reviewer'"
                        class="min-h-10 flex-1 rounded-md text-sm transition"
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
                            <button type="button" @click="toggleSubtask(st)" :aria-pressed="st.is_completed" class="flex min-h-10 items-center gap-2.5 text-left text-sm w-full wrap-anywhere">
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
                    <div v-if="activeReviewer" class="mt-3 rounded-lg bg-canvas border border-line p-3 text-xs text-fg-secondary whitespace-pre-line wrap-anywhere max-h-44 overflow-y-auto">
                        {{ activeReviewer.content || 'No notes yet.' }}
                    </div>
                </div>
            </section>

            <section class="panel p-4 @sm:p-5 flex flex-col gap-4">
                <h2 class="flex items-center gap-2 font-semibold"><NotebookPen class="size-5 text-accent" aria-hidden="true" />Session details</h2>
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

<style scoped>
.focus-scene {
    display: grid;
    grid-template-areas: 'modes' 'character' 'scenes' 'timer';
    grid-template-columns: minmax(0, 1fr);
    justify-items: center;
    align-items: center;
    padding: 1rem .5rem 1.5rem;
    background:
        radial-gradient(ellipse at 50% 31%, var(--botanical-sun), transparent 58%),
        linear-gradient(150deg, var(--botanical-sky-a), var(--botanical-sky-b));
}

.switches, .context, .reset {
    border: 1px solid var(--border-line);
    background: var(--bg-surface-translucent);
    box-shadow: var(--shadow-subtle);
}

.switches {
    display: flex;
    border-radius: 2rem;
    padding: 3px;
    font-size: clamp(.75rem, 3.5cqw, .875rem);
    font-weight: 500;
}

.switches button, .transport {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: .4rem;
    border-radius: 2rem;
    transition: background-color 160ms, color 160ms, translate 160ms;
}

.switches button {
    min-height: 2.75rem;
    padding-inline: clamp(.375rem, 2.2cqw, .875rem);
    color: var(--text-secondary);
}

.switches button[aria-pressed="false"]:hover, .reset:hover {
    background-color: var(--bg-muted);
}

.modes {
    grid-area: modes;
}

.scenes {
    grid-area: scenes;
    font-size: .8125rem;
}

.modes [aria-pressed="true"], .primary {
    color: var(--brand-accent-fg);
    background-color: var(--brand-accent);
    font-weight: 600;
}

.scenes [aria-pressed="true"] {
    color: var(--brand-accent);
    background-color: var(--brand-accent-soft);
    font-weight: 600;
}

.timer-face {
    grid-area: timer;
    padding-top: 1.5rem;
}

.context {
    max-width: 95%;
    color: var(--text-secondary);
    line-height: 1.35;
}

.context svg {
    color: var(--brand-accent);
}

.digits {
    display: flex;
    justify-content: center;
    margin-top: 1rem;
    line-height: 1;
    font-size: min(23cqw, 6rem);
    color: var(--text-primary);
}

.numeral {
    width: .68em;
}

.extended {
    font-size: min(18cqw, 5rem);
}

.trail {
    width: min(68%, 15rem);
    height: 5px;
    margin: 1rem auto 1.625rem;
    background: color-mix(in srgb, var(--text-primary) 12%, transparent);
    border-radius: 1rem;
}

.distance {
    position: relative;
    height: 100%;
    background: var(--brand-accent);
    border-radius: inherit;
    transition: width 950ms linear;
}

.distance::after {
    content: '';
    position: absolute;
    right: -5px;
    top: -3px;
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: inherit;
    box-shadow: 0 0 0 4px var(--brand-accent-soft);
}

.transport {
    min-height: 3rem;
    font-size: .9375rem;
    gap: .5rem;
}

.primary {
    width: clamp(7rem, 36cqw, 9rem);
    box-shadow: inset 0 1px 1px #ffffff4d, 0 3px 0 color-mix(in srgb, var(--brand-accent) 65%, #10281d);
}

.primary:hover {
    background-color: var(--brand-accent-hover);
}

.transport:active {
    translate: 0 2px;
}

.reset {
    width: clamp(6rem, 29cqw, 7rem);
    font-weight: 500;
}

.minutes {
    appearance: textfield;
}

.minutes::-webkit-inner-spin-button, .minutes::-webkit-outer-spin-button {
    appearance: none;
    margin: 0;
}

@container (width < 17.5rem) {
    .modes {
        display: grid;
        grid-template-columns: 1fr 1fr;
        border-radius: 1.5rem;
    }
}

@container (width >= 33rem) {
    .focus-scene {
        grid-template-areas: 'modes scenes' 'timer character';
        grid-template-columns: 53% 47%;
        padding: 2.75cqw 2cqw 2cqw;
        row-gap: 1.25rem;
        background:
            radial-gradient(ellipse 36% 62% at 75% 55%, var(--botanical-sun), transparent),
            linear-gradient(140deg, var(--botanical-sky-a), var(--botanical-sky-b));
    }

    .timer-face {
        padding-block: 2cqw 3cqw;
    }

    .context {
        max-width: 84%;
    }

    .digits {
        font-size: min(11cqw, 7rem);
    }

    .extended {
        font-size: min(9cqw, 5.75rem);
    }

    .primary { width: min(23cqw, 9rem); }
    .reset { width: min(19cqw, 7rem); }
}

@container (33rem <= width < 45rem) {
    .switches button {
        font-size: .75rem;
        padding-inline: 1cqw;
    }
}

@media (height < 44rem) and (width < 64rem) {
    .intro {
        display: none;
    }

    .focus-page header {
        margin-bottom: .5rem;
    }
}

@media (height < 38rem) {
    .compact {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }
}

@media (height < 44rem) and (width < 64rem) {
    .focus-scene {
        padding-block: .5rem 1rem;
        row-gap: 0;
    }

    .timer-face {
        padding-top: .75rem;
        padding-bottom: 0;
    }

    .digits {
        margin-top: .375rem;
        font-size: min(20cqw, 11svh);
    }

    .trail {
        margin-block: .75rem 1rem;
    }

    @container (width >= 33rem) {
        .digits {
            font-size: min(10cqw, 15svh);
        }
    }
}
</style>
