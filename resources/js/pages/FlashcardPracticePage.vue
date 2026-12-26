<script setup>
import { ref, shallowRef, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft, Lightbulb, RotateCcw, RotateCw, Clock, Flame, Sparkles } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useAuthStore } from '@/stores/auth';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const route = useRoute();
const router = useRouter();
const app = useAppStore();
const auth = useAuthStore();

const mode = ref(['scheduled', 'free', 'exam'].includes(route.query.mode) ? route.query.mode : 'scheduled');
const deckId = route.query.deck_id ? Number(route.query.deck_id) : null;
const examPrepId = route.query.exam_preparation_id ? Number(route.query.exam_preparation_id) : null;
const studyBlockId = route.query.study_block_id ? Number(route.query.study_block_id) : null;
const topicId = route.query.topic_id ? Number(route.query.topic_id) : null;

const storageKey = computed(() => `studypilot_recall_${auth.user?.id || 'guest'}`);

const loading = ref(true);
const submitting = ref(false);
const finishing = ref(false);
const session = ref(null);
const queue = shallowRef([]);
const currentIndex = ref(0);
const showHint = ref(false);
const revealed = ref(false);
const feedback = ref('');
const feedbackTone = ref('safe'); // safe | warn | danger | info
const errorMessage = ref('');
const completedSummary = ref(null);
const startedAtMs = ref(Date.now());
const elapsedSeconds = ref(0);
const ratingHistory = ref([]); // ordered rating string per completed card
const recallStreak = ref(0);
const pendingIdemKey = ref('');
const pendingRating = ref(null);

// Card exit & touch-swipe animation state
const exitingRating = ref(null); // null | again | hard | good | easy
const swipeX = ref(0);
const swiping = ref(false);
let pointerStart = null;
let pointerAxis = null;
let suppressNextClick = false;
let feedbackTimer = null;
let tickHandle = null;

const currentCard = computed(() => queue.value[currentIndex.value] || null);
const remainingCount = computed(() => Math.max(0, queue.value.length - currentIndex.value));
const progressPercent = computed(() => {
    if (!queue.value.length) return 0;
    return Math.min(100, Math.round((currentIndex.value / queue.value.length) * 100));
});

const cardAccentColor = computed(() => currentCard.value?.deck?.subject?.color || 'var(--brand-accent)');

const stateToneClass = computed(() => {
    const s = currentCard.value?.state;
    if (s === 'relearning') return 'tone-danger';
    if (s === 'learning') return 'tone-warn';
    if (s === 'review') return 'tone-safe';
    return 'tone-info';
});

const stateLabel = computed(() => {
    const s = currentCard.value?.state;
    if (s === 'relearning') return 'Practice again';
    return s || 'new';
});

const swipeStyle = computed(() => {
    if (!swiping.value || swipeX.value === 0) return undefined;
    const rot = Math.max(-9, Math.min(9, swipeX.value * 0.045));
    return {
        transform: `translateX(${swipeX.value}px) rotate(${rot.toFixed(2)}deg)`,
        transition: 'none',
    };
});

const swipeBadge = computed(() => {
    if (!swiping.value || Math.abs(swipeX.value) < 36) return null;
    return swipeX.value > 0
        ? { label: 'Good', cls: 'tone-safe' }
        : { label: 'Again', cls: 'tone-danger' };
});

const summaryAccuracy = computed(() => {
    const b = completedSummary.value?.rating_breakdown;
    if (!b) return null;
    const total = (b.again || 0) + (b.hard || 0) + (b.good || 0) + (b.easy || 0);
    if (total === 0) return null;
    const solid = (b.good || 0) + (b.easy || 0);
    return {
        total,
        percent: Math.round((solid / total) * 100),
        againPct: Math.round(((b.again || 0) / total) * 100),
        hardPct: Math.round(((b.hard || 0) / total) * 100),
        goodPct: Math.round(((b.good || 0) / total) * 100),
        easyPct: Math.round(((b.easy || 0) / total) * 100),
    };
});

function segmentColor(index) {
    const r = ratingHistory.value[index];
    if (r === 'again') return 'bg-[var(--accent-coral)]';
    if (r === 'hard') return 'bg-[var(--accent-gold)]';
    if (r === 'good') return 'bg-accent';
    if (r === 'easy') return 'bg-[var(--tone-info-fg)]';
    if (index === currentIndex.value) return 'bg-accent/35';
    return 'bg-line';
}

function generateIdemKey() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    return `rev-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function showEphemeralFeedback(text, rating) {
    feedback.value = text;
    feedbackTone.value = rating === 'again' ? 'danger' : rating === 'hard' ? 'warn' : rating === 'easy' ? 'info' : 'safe';
    if (feedbackTimer) clearTimeout(feedbackTimer);
    feedbackTimer = window.setTimeout(() => {
        feedback.value = '';
    }, 3200);
}

function persistRecovery() {
    if (!session.value || completedSummary.value) {
        localStorage.removeItem(storageKey.value);
        return;
    }
    localStorage.setItem(storageKey.value, JSON.stringify({
        session_id: session.value.id,
        mode: mode.value,
        deckId,
        examPrepId,
        studyBlockId,
        topicId,
        pendingIdemKey: pendingIdemKey.value,
        pendingRating: pendingRating.value,
        queue: queue.value,
        currentIndex: currentIndex.value,
        startedAtMs: startedAtMs.value,
        ratingHistory: ratingHistory.value,
        recallStreak: recallStreak.value,
    }));
}

async function initSession() {
    loading.value = true;
    errorMessage.value = '';
    try {
        const savedRaw = localStorage.getItem(storageKey.value);
        if (savedRaw) {
            try {
                const saved = JSON.parse(savedRaw);
                const matches = saved.mode === mode.value
                    && (saved.deckId ?? null) === (deckId ?? null)
                    && (saved.examPrepId ?? null) === (examPrepId ?? null)
                    && (saved.studyBlockId ?? null) === (studyBlockId ?? null)
                    && (saved.topicId ?? null) === (topicId ?? null);
                const data = matches ? (await api.get('/reviews/sessions/' + saved.session_id)).data : null;
                if (data?.data?.status === 'completed') {
                    completedSummary.value = data.data;
                    localStorage.removeItem(storageKey.value);
                    return;
                }
                if (data?.data?.status === 'active' && Array.isArray(saved.queue) && saved.currentIndex <= saved.queue.length) {
                    session.value = data.data;
                    mode.value = data.data.mode;
                    queue.value = saved.queue;
                    currentIndex.value = saved.currentIndex;
                    startedAtMs.value = saved.startedAtMs || Date.now();
                    ratingHistory.value = Array.isArray(saved.ratingHistory) ? saved.ratingHistory : [];
                    recallStreak.value = Number(saved.recallStreak) || 0;
                    pendingIdemKey.value = saved.pendingIdemKey || generateIdemKey();
                    pendingRating.value = saved.pendingRating ?? null;
                    revealed.value = Boolean(pendingRating.value);
                    if (currentIndex.value === queue.value.length) await finishSession(queue.value.length === 0);
                    loading.value = false;
                    return;
                }
            } catch (error) {
                if (!(error instanceof SyntaxError) && error.response?.status !== 404) throw error;
                localStorage.removeItem(storageKey.value);
            }
        }

        const { data } = await api.post('/reviews/sessions', {
            mode: mode.value,
            deck_id: deckId,
            exam_preparation_id: examPrepId,
            study_block_id: studyBlockId,
            topic_id: topicId,
        });
        session.value = data.session;
        queue.value = data.queue.cards || [];
        currentIndex.value = 0;
        ratingHistory.value = [];
        recallStreak.value = 0;
        startedAtMs.value = Date.now();
        pendingIdemKey.value = generateIdemKey();
        pendingRating.value = null;
        persistRecovery();

        if (queue.value.length === 0) {
            await finishSession(true);
        }
    } catch (e) {
        errorMessage.value = extractErrorMessage(e, 'Your review couldn’t start. Try again.');
    } finally {
        loading.value = false;
    }
}

function toggleFlip() {
    if (suppressNextClick || submitting.value || finishing.value) {
        suppressNextClick = false;
        return;
    }
    revealed.value = !revealed.value;
}

function isReducedMotion() {
    return document.documentElement.classList.contains('reduce-motion')
        || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
}

async function submitRating(rating) {
    if (!revealed.value || !currentCard.value || !session.value || submitting.value || finishing.value) return;
    if (pendingRating.value && pendingRating.value !== rating) return;

    errorMessage.value = '';
    const card = currentCard.value;
    const cardIndex = currentIndex.value;
    pendingRating.value = rating;
    pendingIdemKey.value ||= generateIdemKey();
    persistRecovery();
    submitting.value = true;

    try {
        const response = api.post(`/reviews/sessions/${session.value.id}/submit`, {
            flashcard_id: card.id,
            rating,
            idempotency_key: pendingIdemKey.value,
            expected_version: card.version,
        });
        if (!isReducedMotion()) {
            exitingRating.value = rating;
            const animation = new Promise((resolve) => window.setTimeout(resolve, 210));
            await Promise.allSettled([response, animation]);
        }
        const { data } = await response;
        const confirmedRating = data.review?.rating ?? rating;
        ratingHistory.value[cardIndex] = confirmedRating;
        recallStreak.value = ['good', 'easy'].includes(confirmedRating) ? recallStreak.value + 1 : 0;
        showEphemeralFeedback(data.summary, confirmedRating);
        app.invalidateCache('flashcards');
        revealed.value = false;
        showHint.value = false;
        currentIndex.value = cardIndex + 1;
        pendingIdemKey.value = generateIdemKey();
        pendingRating.value = null;
        persistRecovery();
    } catch (e) {
        errorMessage.value = e.response?.status === 409
            ? 'This card changed in another tab. Return to your flashcards and start a fresh review.'
            : extractErrorMessage(e, 'We couldn’t confirm your rating. Tap the same rating to retry.');
        if (e.response?.status === 409) {
            pendingRating.value = null;
            localStorage.removeItem(storageKey.value);
        }
        return;
    } finally {
        exitingRating.value = null;
        submitting.value = false;
    }

    if (!currentCard.value) await finishSession(false);
}

async function finishSession(skipLog = false) {
    if (!session.value || finishing.value || submitting.value || pendingRating.value) return;
    finishing.value = true;
    errorMessage.value = '';
    try {
        const duration = Math.min(28800, Math.max(0, Math.round((Date.now() - startedAtMs.value) / 1000)));
        const { data } = await api.post(`/reviews/sessions/${session.value.id}/complete`, {
            duration_seconds: duration,
            study_block_id: studyBlockId,
            skip_study_session: skipLog,
        });
        completedSummary.value = data.data;
        localStorage.removeItem(storageKey.value);
        app.invalidateCache('flashcards');
        app.invalidateCache('analytics');
        if (!skipLog) void app.fetchMilestones().catch(() => {});
    } catch (e) {
        errorMessage.value = extractErrorMessage(e, 'Could not complete session.');
    } finally {
        finishing.value = false;
    }
}

// Optional horizontal swipe after reveal (left = Again, right = Good), preserving vertical scroll
function onCardPointerDown(e) {
    if (!revealed.value || submitting.value || finishing.value || isReducedMotion()) return;
    if (e.target?.closest?.('button, a')) return;
    pointerStart = { x: e.clientX, y: e.clientY, id: e.pointerId };
    pointerAxis = null;
    swipeX.value = 0;
    swiping.value = false;
}

function onCardPointerMove(e) {
    if (!pointerStart) return;
    const dx = e.clientX - pointerStart.x;
    const dy = e.clientY - pointerStart.y;
    if (!pointerAxis) {
        if (Math.abs(dx) < 12 && Math.abs(dy) < 12) return;
        pointerAxis = Math.abs(dx) > Math.abs(dy) * 1.35 ? 'x' : 'y';
        if (pointerAxis === 'x') {
            swiping.value = true;
            e.currentTarget?.setPointerCapture?.(pointerStart.id);
        }
    }
    if (pointerAxis === 'x') {
        swipeX.value = Math.max(-160, Math.min(160, dx));
    }
}

function onCardPointerUp(e) {
    if (!pointerStart) return;
    const finalX = swipeX.value;
    const wasSwiping = swiping.value;
    if (wasSwiping) {
        e.currentTarget?.releasePointerCapture?.(pointerStart.id);
        suppressNextClick = Math.abs(finalX) > 12;
    }
    pointerStart = null;
    pointerAxis = null;
    swiping.value = false;
    swipeX.value = 0;

    if (wasSwiping && finalX >= 92) {
        submitRating('good');
    } else if (wasSwiping && finalX <= -92) {
        submitRating('again');
    }
}

function handleKeydown(e) {
    const tag = e.target?.tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'A'].includes(tag) || e.target?.isContentEditable) return;
    if (!currentCard.value || completedSummary.value || loading.value || submitting.value || finishing.value) return;

    if (e.code === 'Space') {
        e.preventDefault();
        revealed.value = !revealed.value;
    } else if (e.key.toLowerCase() === 'h' && currentCard.value.hint && !revealed.value) {
        showHint.value = !showHint.value;
    } else if (revealed.value) {
        const map = { '1': 'again', '2': 'hard', '3': 'good', '4': 'easy' };
        if (map[e.key]) submitRating(map[e.key]);
    }
}

onMounted(() => {
    initSession();
    tickHandle = window.setInterval(() => {
        elapsedSeconds.value = Math.max(0, Math.round((Date.now() - startedAtMs.value) / 1000));
    }, 1000);
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    if (tickHandle) clearInterval(tickHandle);
    if (feedbackTimer) clearTimeout(feedbackTimer);
    window.removeEventListener('keydown', handleKeydown);
});

function formatTimer(sec) {
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}
</script>

<template>
    <div class="max-w-2xl mx-auto space-y-5 fc-animated">
        <!-- Session top bar -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <router-link to="/flashcards" class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-secondary hover:text-fg transition">
                <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" /> Back to flashcards
            </router-link>
            <div class="flex items-center gap-2.5 text-xs font-mono text-fg-muted">
                <span class="rounded-full bg-subtle px-2.5 py-0.5 text-[11px] capitalize text-fg-secondary">{{ mode }}</span>
                <span class="inline-flex items-center gap-1"><Clock class="w-3.5 h-3.5" aria-hidden="true" /> {{ formatTimer(completedSummary?.duration_seconds ?? elapsedSeconds) }}</span>
                <span v-if="!completedSummary" class="font-semibold text-fg">{{ remainingCount }} left</span>
            </div>
        </div>

        <h1 class="sr-only">Flashcard practice</h1>

        <LoadingSkeleton v-if="loading" :rows="2" />

        <!-- Rewarding Session Complete Screen -->
        <section v-else-if="completedSummary" class="panel p-6 sm:p-9 space-y-6 text-center overflow-hidden">
            <div class="relative mx-auto w-24 h-24 flex items-center justify-center">
                <svg viewBox="0 0 96 96" fill="none" class="w-24 h-24" aria-hidden="true">
                    <!-- Rising celebration sparkles -->
                    <circle class="fc-spark" cx="20" cy="30" r="3" fill="var(--accent-gold)" />
                    <circle class="fc-spark fc-spark-2" cx="76" cy="26" r="3.4" fill="var(--accent-apricot)" />
                    <circle class="fc-spark fc-spark-3" cx="50" cy="14" r="2.8" fill="var(--accent-gold)" />
                    <circle class="fc-spark fc-spark-4" cx="80" cy="54" r="2.6" fill="var(--brand-accent)" />
                    <!-- Soft glow & animated mastery ring -->
                    <circle cx="48" cy="48" r="35" fill="var(--brand-accent-soft)" />
                    <circle
                        class="fc-check-ring"
                        cx="48"
                        cy="48"
                        r="34"
                        stroke="var(--brand-accent)"
                        stroke-width="3.2"
                        stroke-linecap="round"
                        transform="rotate(-90 48 48)"
                    />
                    <path
                        class="fc-check-mark"
                        d="M34 49 L44 59 L63 38"
                        stroke="var(--brand-accent)"
                        stroke-width="4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>

            <div class="space-y-1">
                <h2 class="font-display text-2xl sm:text-3xl font-bold text-fg">
                    {{ completedSummary.cards_reviewed > 0 ? 'Session complete' : 'No cards due right now' }}
                </h2>
                <p class="text-sm text-fg-secondary max-w-md mx-auto">
                    {{ mode === 'scheduled'
                        ? 'Your spaced-repetition intervals have been updated based on today’s recall.'
                        : 'Practice ratings were logged without changing your scheduled review dates.' }}
                </p>
            </div>

            <!-- Visual Recall Accuracy Bar -->
            <div v-if="summaryAccuracy" class="max-w-md mx-auto space-y-2 pt-1">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-fg-secondary font-medium">Solid recall (Good + Easy)</span>
                    <span class="font-mono font-semibold text-accent">{{ summaryAccuracy.percent }}%</span>
                </div>
                <div class="h-2.5 w-full rounded-full bg-subtle overflow-hidden flex gap-0.5" aria-hidden="true">
                    <div v-if="summaryAccuracy.againPct" class="h-full bg-[var(--accent-coral)] transition-all duration-500" :style="{ width: `${summaryAccuracy.againPct}%` }" />
                    <div v-if="summaryAccuracy.hardPct" class="h-full bg-[var(--accent-gold)] transition-all duration-500" :style="{ width: `${summaryAccuracy.hardPct}%` }" />
                    <div v-if="summaryAccuracy.goodPct" class="h-full bg-accent transition-all duration-500" :style="{ width: `${summaryAccuracy.goodPct}%` }" />
                    <div v-if="summaryAccuracy.easyPct" class="h-full bg-[var(--tone-info-fg)] transition-all duration-500" :style="{ width: `${summaryAccuracy.easyPct}%` }" />
                </div>
            </div>

            <div class="fluid-grid [--grid-min:6rem] text-xs pt-1">
                <div class="rounded-xl border border-line bg-canvas/60 p-3.5">
                    <div class="text-fg-muted">Again</div>
                    <div class="font-display text-xl font-bold text-[var(--tone-danger-fg)] mt-0.5">{{ completedSummary.rating_breakdown?.again ?? 0 }}</div>
                </div>
                <div class="rounded-xl border border-line bg-canvas/60 p-3.5">
                    <div class="text-fg-muted">Hard</div>
                    <div class="font-display text-xl font-bold text-[var(--tone-warn-fg)] mt-0.5">{{ completedSummary.rating_breakdown?.hard ?? 0 }}</div>
                </div>
                <div class="rounded-xl border border-line bg-canvas/60 p-3.5">
                    <div class="text-fg-muted">Good</div>
                    <div class="font-display text-xl font-bold text-accent mt-0.5">{{ completedSummary.rating_breakdown?.good ?? 0 }}</div>
                </div>
                <div class="rounded-xl border border-line bg-canvas/60 p-3.5">
                    <div class="text-fg-muted">Easy</div>
                    <div class="font-display text-xl font-bold text-[var(--tone-info-fg)] mt-0.5">{{ completedSummary.rating_breakdown?.easy ?? 0 }}</div>
                </div>
            </div>

            <div class="flex flex-wrap justify-center gap-2.5 pt-2">
                <button type="button" class="btn-secondary" @click="router.push('/flashcards')">Back to decks</button>
                <button type="button" class="btn-primary" @click="router.push('/analytics')">View analytics</button>
            </div>
        </section>

        <!-- Completing or retry state after final card (never leaves a blank screen on slow/failed save) -->
        <section v-else-if="!currentCard" class="panel p-6 sm:p-8 text-center space-y-4">
            <div v-if="finishing" role="status" class="space-y-2 py-4">
                <div class="font-display text-lg font-semibold text-fg">Saving session summary…</div>
                <p class="text-xs text-fg-secondary">Confirming your completed review session with the server.</p>
            </div>
            <template v-else>
                <div v-if="errorMessage" role="alert" class="rounded-xl tone-danger px-4 py-3 text-xs text-left">
                    {{ errorMessage }}
                </div>
                <div class="flex flex-wrap justify-center gap-2.5 pt-1">
                    <button v-if="session" type="button" class="btn-primary" @click="finishSession(queue.length === 0)">
                        Retry saving summary
                    </button>
                    <button v-else type="button" class="btn-primary" @click="initSession">
                        Try again
                    </button>
                    <button type="button" class="btn-secondary" @click="router.push('/flashcards')">
                        Back to decks
                    </button>
                </div>
            </template>
        </section>

        <template v-else>
            <div v-if="mode !== 'scheduled'" class="rounded-xl tone-info px-4 py-2 text-xs">
                {{ mode === 'exam' ? 'Exam review' : 'Free practice' }} mode — ratings are logged for reference without changing scheduled intervals.
            </div>

            <div v-if="errorMessage" class="rounded-xl tone-danger px-4 py-2.5 text-xs flex items-center justify-between gap-2" role="alert">
                <span>{{ errorMessage }}</span>
                <button type="button" class="underline font-semibold shrink-0" @click="pendingRating ? submitRating(pendingRating) : initSession()">
                    {{ pendingRating ? 'Retry rating' : 'Reload' }}
                </button>
            </div>

            <!-- Segmented progress rail + recall streak + non-shifting feedback slot -->
            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="font-mono text-fg-secondary">Card {{ currentIndex + 1 }} of {{ queue.length }}</span>
                    <div class="flex items-center gap-2 min-h-6">
                        <span
                            v-if="recallStreak >= 2"
                            :key="recallStreak"
                            class="fc-streak-pop inline-flex items-center gap-1 rounded-full tone-safe px-2.5 py-0.5 text-[11px] font-semibold"
                        >
                            <Flame class="w-3 h-3" aria-hidden="true" />
                            {{ recallStreak }} in a row
                        </span>
                        <Transition
                            enter-active-class="transition duration-200 ease-out"
                            enter-from-class="opacity-0 translate-y-1"
                            enter-to-class="opacity-100 translate-y-0"
                            leave-active-class="transition duration-180 ease-in"
                            leave-from-class="opacity-100"
                            leave-to-class="opacity-0"
                        >
                            <span
                                v-if="feedback || submitting"
                                role="status"
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-medium"
                                :class="`tone-${feedbackTone}`"
                            >
                                {{ submitting ? 'Saving your rating…' : feedback }}
                            </span>
                        </Transition>
                    </div>
                </div>

                <!-- Segmented progress rail (clean individual pips up to 28 cards, smooth bar above) -->
                <div v-if="queue.length <= 28" class="flex items-center gap-1" aria-hidden="true">
                    <span
                        v-for="(_, idx) in queue"
                        :key="`seg-${idx}`"
                        class="h-1.5 flex-1 rounded-full transition-colors duration-300"
                        :class="segmentColor(idx)"
                    />
                </div>
                <div v-else class="h-1.5 w-full rounded-full bg-line overflow-hidden" aria-hidden="true">
                    <div class="h-full bg-accent rounded-full transition-all duration-300" :style="{ width: `${progressPercent}%` }" />
                </div>
            </div>

            <!-- Physical Stacked Deck + 3D Flippable Index Card -->
            <div
                class="fc-deck-stage pb-5"
                :class="{ 'is-exiting': Boolean(exitingRating), 'is-moving': exitingRating || swiping }"
            >
                <!-- Peeking physical cards beneath active card -->
                <div v-if="remainingCount >= 3" class="fc-stack-layer fc-stack-2" aria-hidden="true" />
                <div v-if="remainingCount >= 2" class="fc-stack-layer fc-stack-1" aria-hidden="true" />

                <!-- Active card shell (handles entrance rise, rating exit, and touch swipe) -->
                <div
                    :key="`card-${currentCard.id}-${currentIndex}`"
                    class="fc-card-shell"
                    :class="[
                        exitingRating ? `fc-exit-${exitingRating}` : 'fc-card-enter',
                    ]"
                    :style="swipeStyle"
                    @pointerdown="onCardPointerDown"
                    @pointermove="onCardPointerMove"
                    @pointerup="onCardPointerUp"
                    @pointercancel="onCardPointerUp"
                >
                    <!-- Live swipe direction indicator -->
                    <div
                        v-if="swipeBadge"
                        class="pointer-events-none absolute top-4 right-4 z-20 rounded-full px-3 py-1 text-xs font-semibold shadow-sm"
                        :class="swipeBadge.cls"
                    >
                        {{ swipeBadge.label }}
                    </div>

                    <div
                        class="fc-card-inner cursor-pointer"
                        :class="{ 'is-flipped': revealed }"
                        @click="toggleFlip"
                    >
                        <!-- FRONT FACE: Question -->
                        <section class="fc-face fc-face-front" :aria-hidden="revealed">
                            <div class="h-1 w-full shrink-0" :style="{ backgroundColor: cardAccentColor }" />
                            <div class="p-6 sm:p-8 flex-1 flex flex-col justify-between gap-6">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span class="font-mono text-fg-muted truncate">
                                        {{ currentCard.deck?.subject?.code }} · {{ currentCard.deck?.name }}
                                    </span>
                                    <span class="rounded-md px-2 py-0.5 text-[10.5px] font-semibold capitalize shrink-0" :class="stateToneClass">
                                        {{ stateLabel }}
                                    </span>
                                </div>

                                <div class="space-y-4 my-auto py-2">
                                    <p class="text-xl sm:text-2xl font-display font-semibold text-fg leading-snug whitespace-pre-line break-words">
                                        {{ currentCard.front }}
                                    </p>
                                    <p v-if="currentCard.reason" class="text-xs text-fg-muted">{{ currentCard.reason }}</p>

                                    <div v-if="currentCard.hint" class="pt-1" @click.stop>
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1.5 text-xs font-medium text-accent hover:underline"
                                            @click="showHint = !showHint"
                                        >
                                            <Lightbulb class="w-3.5 h-3.5" aria-hidden="true" />
                                            {{ showHint ? 'Hide hint' : 'Show hint (H)' }}
                                        </button>
                                        <Transition
                                            enter-active-class="transition duration-180 ease-out"
                                            enter-from-class="opacity-0 -translate-y-1"
                                            enter-to-class="opacity-100 translate-y-0"
                                            leave-active-class="transition duration-120 ease-in"
                                            leave-from-class="opacity-100"
                                            leave-to-class="opacity-0"
                                        >
                                            <p v-if="showHint" class="mt-2 rounded-xl bg-subtle/90 border border-line px-4 py-2.5 text-xs text-fg-secondary">
                                                {{ currentCard.hint }}
                                            </p>
                                        </Transition>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between text-[11px] text-fg-muted pt-3 border-t border-line/70">
                                    <span>Question</span>
                                    <span class="inline-flex items-center gap-1.5">
                                        <RotateCw class="w-3 h-3" aria-hidden="true" />
                                        Click card or press <kbd class="rounded border border-line bg-canvas px-1.5 py-0.5 font-mono text-[10px]">Space</kbd> to flip
                                    </span>
                                </div>
                            </div>
                        </section>

                        <!-- BACK FACE: Answer -->
                        <section class="fc-face fc-face-back" :aria-hidden="!revealed">
                            <div class="h-1 w-full shrink-0" :style="{ backgroundColor: cardAccentColor }" />
                            <div class="p-6 sm:p-8 flex-1 flex flex-col justify-between gap-6">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-accent">
                                        <Sparkles class="w-3.5 h-3.5" aria-hidden="true" /> Answer
                                    </span>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 text-[11px] font-medium text-fg-muted hover:text-fg transition"
                                        @click.stop="revealed = false"
                                    >
                                        <RotateCcw class="w-3 h-3" aria-hidden="true" /> Flip to question
                                    </button>
                                </div>

                                <div class="space-y-4 my-auto py-2">
                                    <p class="text-base sm:text-lg text-fg leading-relaxed whitespace-pre-line break-words font-medium">
                                        {{ currentCard.back }}
                                    </p>
                                    <div v-if="currentCard.notes" class="rounded-xl bg-surface/80 border border-line px-4 py-3 text-xs text-fg-secondary whitespace-pre-line leading-relaxed">
                                        {{ currentCard.notes }}
                                    </div>
                                </div>

                                <div class="flex items-center justify-between text-[11px] text-fg-muted pt-3 border-t border-line/70">
                                    <span class="truncate">{{ currentCard.front }}</span>
                                    <span class="hidden sm:inline shrink-0 ml-3 font-mono">Keys 1–4 to rate</span>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            <!-- Action Dock: Flip CTA or 4 Tactile Rating Buttons -->
            <div class="pt-1">
                <button
                    v-if="!revealed"
                    type="button"
                    class="btn-primary w-full justify-center py-3! text-sm shadow-xs"
                    @click="revealed = true"
                >
                    <RotateCw class="w-4 h-4" aria-hidden="true" />
                    Show answer
                    <kbd class="ml-1 rounded bg-white/18 px-1.5 py-0.5 font-mono text-[11px] font-normal">Space</kbd>
                </button>

                <div v-else class="fluid-grid [--grid-min:6.5rem]">
                    <button
                        type="button"
                        :disabled="submitting || finishing || (pendingRating !== null && pendingRating !== 'again')"
                        class="group rounded-xl px-3 py-3 text-xs font-semibold tone-danger hover:-translate-y-0.5 active:translate-y-0 transition shadow-xs"
                        @click="submitRating('again')"
                    >
                        <span class="block text-sm">Again</span>
                        <span class="block font-mono opacity-80 mt-0.5">1 · 1m</span>
                    </button>
                    <button
                        type="button"
                        :disabled="submitting || finishing || (pendingRating !== null && pendingRating !== 'hard')"
                        class="group rounded-xl px-3 py-3 text-xs font-semibold tone-warn hover:-translate-y-0.5 active:translate-y-0 transition shadow-xs"
                        @click="submitRating('hard')"
                    >
                        <span class="block text-sm">Hard</span>
                        <span class="block font-mono opacity-80 mt-0.5">2</span>
                    </button>
                    <button
                        type="button"
                        :disabled="submitting || finishing || (pendingRating !== null && pendingRating !== 'good')"
                        class="group rounded-xl px-3 py-3 text-xs font-semibold tone-safe hover:-translate-y-0.5 active:translate-y-0 transition shadow-xs"
                        @click="submitRating('good')"
                    >
                        <span class="block text-sm">Good</span>
                        <span class="block font-mono opacity-80 mt-0.5">3</span>
                    </button>
                    <button
                        type="button"
                        :disabled="submitting || finishing || (pendingRating !== null && pendingRating !== 'easy')"
                        class="group rounded-xl px-3 py-3 text-xs font-semibold tone-info hover:-translate-y-0.5 active:translate-y-0 transition shadow-xs"
                        @click="submitRating('easy')"
                    >
                        <span class="block text-sm">Easy</span>
                        <span class="block font-mono opacity-80 mt-0.5">4</span>
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between text-xs text-fg-muted pt-1">
                <span class="sm:hidden">Swipe left for Again · right for Good</span>
                <span class="hidden sm:inline">Press <kbd class="rounded border border-line bg-surface px-1.5 py-0.5 font-mono text-[10px]">Space</kbd> to flip · <kbd class="rounded border border-line bg-surface px-1.5 py-0.5 font-mono text-[10px]">1–4</kbd> to rate</span>
                <button type="button" class="inline-flex items-center gap-1 hover:text-fg transition" :disabled="submitting || finishing || pendingRating !== null" @click="finishSession(false)">
                    <RotateCcw class="w-3 h-3" aria-hidden="true" /> End session & save
                </button>
            </div>
        </template>
    </div>
</template>
