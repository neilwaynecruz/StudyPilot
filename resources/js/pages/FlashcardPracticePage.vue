<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft, Lightbulb, CheckCircle2, RotateCcw, Clock } from 'lucide-vue-next';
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
const session = ref(null);
const queue = ref([]);
const currentIndex = ref(0);
const showHint = ref(false);
const revealed = ref(false);
const feedback = ref('');
const errorMessage = ref('');
const completedSummary = ref(null);
const startedAtMs = ref(Date.now());
const elapsedSeconds = ref(0);
const ratingsCount = ref({ again: 0, hard: 0, good: 0, easy: 0 });
const pendingIdemKey = ref('');
let tickHandle = null;

const currentCard = computed(() => queue.value[currentIndex.value] || null);
const remainingCount = computed(() => Math.max(0, queue.value.length - currentIndex.value));

function generateIdemKey() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    return `rev-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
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
        queue: queue.value,
        currentIndex: currentIndex.value,
        startedAtMs: startedAtMs.value,
        ratingsCount: ratingsCount.value,
    }));
}

async function initSession() {
    loading.value = true;
    errorMessage.value = '';
    try {
        // Attempt recovery from active session in localStorage when matching query parameters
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
                if (data?.data?.status === 'active' && Array.isArray(saved.queue) && saved.currentIndex <= saved.queue.length) {
                    session.value = data.data;
                    mode.value = data.data.mode;
                    queue.value = saved.queue;
                    currentIndex.value = saved.currentIndex;
                    startedAtMs.value = saved.startedAtMs || Date.now();
                    ratingsCount.value = saved.ratingsCount || { again: 0, hard: 0, good: 0, easy: 0 };
                    pendingIdemKey.value = saved.pendingIdemKey || generateIdemKey();
                    if (currentIndex.value === queue.value.length) await finishSession(queue.value.length === 0);
                    loading.value = false;
                    return;
                }
            } catch {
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
        startedAtMs.value = Date.now();
        pendingIdemKey.value = generateIdemKey();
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

async function submitRating(rating) {
    if (!revealed.value || !currentCard.value || !session.value || submitting.value) return;
    submitting.value = true;
    errorMessage.value = '';
    feedback.value = '';
    const card = currentCard.value;
    persistRecovery();

    try {
        const { data } = await api.post(`/reviews/sessions/${session.value.id}/submit`, {
            flashcard_id: card.id,
            rating,
            idempotency_key: pendingIdemKey.value,
            expected_version: card.version,
        });

        const recordedRating = data.review?.rating ?? rating;
        ratingsCount.value[recordedRating] = (ratingsCount.value[recordedRating] || 0) + 1;
        feedback.value = data.summary;
        revealed.value = false;
        showHint.value = false;
        currentIndex.value += 1;
        pendingIdemKey.value = generateIdemKey();
        persistRecovery();

        if (currentIndex.value >= queue.value.length) {
            await finishSession(false);
        }
    } catch (e) {
        const status = e.response?.status;
        if (status === 409) {
            errorMessage.value = 'This card changed in another tab. Return to your flashcards and open a fresh review.';
            localStorage.removeItem(storageKey.value);
        } else {
            errorMessage.value = extractErrorMessage(e, 'Could not save review rating. Try again.');
        }
    } finally {
        submitting.value = false;
    }
}

async function finishSession(skipLog = false) {
    if (!session.value) return;
    try {
        const duration = Math.max(0, Math.round((Date.now() - startedAtMs.value) / 1000));
        const { data } = await api.post(`/reviews/sessions/${session.value.id}/complete`, {
            duration_seconds: duration,
            study_block_id: studyBlockId,
            skip_study_session: skipLog,
        });
        completedSummary.value = data.data;
        localStorage.removeItem(storageKey.value);
        if (!skipLog) void app.fetchMilestones().catch(() => {});
    } catch (e) {
        errorMessage.value = extractErrorMessage(e, 'Could not complete session.');
    }
}

function handleKeydown(e) {
    const tag = e.target?.tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'A'].includes(tag) || e.target?.isContentEditable) return;
    if (!currentCard.value || completedSummary.value || loading.value) return;

    if (e.code === 'Space') {
        e.preventDefault();
        if (!revealed.value) revealed.value = true;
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
    window.removeEventListener('keydown', handleKeydown);
});

function formatTimer(sec) {
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}
</script>

<template>
    <div class="max-w-2xl mx-auto space-y-5">
        <div class="flex items-center justify-between gap-3">
            <router-link to="/flashcards" class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-secondary hover:text-fg">
                <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" /> Back to flashcards
            </router-link>
            <div class="flex items-center gap-3 text-xs font-mono text-fg-muted">
                <span class="capitalize">{{ mode }} mode</span>
                <span class="inline-flex items-center gap-1"><Clock class="w-3.5 h-3.5" aria-hidden="true" /> {{ formatTimer(elapsedSeconds) }}</span>
                <span v-if="!completedSummary">{{ remainingCount }} left</span>
            </div>
        </div>

        <h1 class="sr-only">Flashcard practice</h1>

        <LoadingSkeleton v-if="loading" :rows="2" />

        <!-- Completed summary -->
        <section v-else-if="completedSummary" class="panel p-6 sm:p-8 space-y-5 text-center">
            <CheckCircle2 class="w-10 h-10 text-accent mx-auto" aria-hidden="true" />
            <div>
                <h2 class="font-display text-2xl font-bold text-fg">
                    {{ completedSummary.cards_reviewed > 0 ? 'Session complete' : 'No cards due right now' }}
                </h2>
                <p class="text-sm text-fg-secondary mt-1">
                    {{ mode === 'scheduled'
                        ? 'Scheduled intervals have been updated using interval-v1.'
                        : 'Practice ratings were logged without changing your scheduled review dates.' }}
                </p>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs pt-2">
                <div class="rounded-lg bg-subtle p-3">
                    <div class="text-fg-muted">Again</div>
                    <div class="font-display text-lg font-bold text-fg mt-0.5">{{ completedSummary.rating_breakdown?.again ?? 0 }}</div>
                </div>
                <div class="rounded-lg bg-subtle p-3">
                    <div class="text-fg-muted">Hard</div>
                    <div class="font-display text-lg font-bold text-fg mt-0.5">{{ completedSummary.rating_breakdown?.hard ?? 0 }}</div>
                </div>
                <div class="rounded-lg bg-subtle p-3">
                    <div class="text-fg-muted">Good</div>
                    <div class="font-display text-lg font-bold text-fg mt-0.5">{{ completedSummary.rating_breakdown?.good ?? 0 }}</div>
                </div>
                <div class="rounded-lg bg-subtle p-3">
                    <div class="text-fg-muted">Easy</div>
                    <div class="font-display text-lg font-bold text-fg mt-0.5">{{ completedSummary.rating_breakdown?.easy ?? 0 }}</div>
                </div>
            </div>

            <div class="flex flex-wrap justify-center gap-2 pt-2">
                <button type="button" class="btn-secondary" @click="router.push('/flashcards')">Back to decks</button>
                <button type="button" class="btn-primary" @click="router.push('/analytics')">View analytics</button>
            </div>
        </section>

        <!-- Active Recall Card -->
        <template v-else-if="currentCard">
            <div v-if="mode !== 'scheduled'" class="rounded-lg tone-info px-4 py-2 text-xs">
                {{ mode === 'exam' ? 'Exam review' : 'Free practice' }} mode — ratings are logged for reference without modifying scheduled spaced repetition intervals.
            </div>
            <div v-if="feedback" class="rounded-lg tone-safe px-4 py-2 text-xs" role="status">{{ feedback }}</div>
            <div v-if="errorMessage" class="rounded-lg tone-danger px-4 py-2.5 text-xs flex items-center justify-between gap-2" role="alert">
                <span>{{ errorMessage }}</span>
                <button type="button" class="underline font-semibold shrink-0" @click="initSession">Reload</button>
            </div>

            <section class="panel p-6 sm:p-8 space-y-6">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-fg-muted">
                    <span class="font-mono">{{ currentCard.deck?.subject?.code }} · {{ currentCard.deck?.name }}</span>
                    <span class="capitalize font-mono">{{ currentCard.state }}</span>
                </div>

                <div class="space-y-4">
                    <p class="text-lg sm:text-xl font-display font-semibold text-fg leading-snug whitespace-pre-line break-words">
                        {{ currentCard.front }}
                    </p>
                    <p v-if="currentCard.reason" class="text-xs text-fg-muted">{{ currentCard.reason }}</p>

                    <button
                        v-if="currentCard.hint && !revealed"
                        type="button"
                        class="inline-flex items-center gap-1.5 text-xs font-medium text-accent hover:underline"
                        @click="showHint = !showHint"
                    >
                        <Lightbulb class="w-3.5 h-3.5" aria-hidden="true" /> {{ showHint ? 'Hide hint' : 'Show hint (H)' }}
                    </button>
                    <p v-if="showHint && currentCard.hint" class="rounded-lg bg-subtle px-4 py-2.5 text-xs text-fg-secondary">
                        {{ currentCard.hint }}
                    </p>
                </div>

                <div v-if="revealed" class="border-t border-line pt-5 space-y-3">
                    <div class="text-xs font-medium text-fg-muted">Answer</div>
                    <p class="text-base text-fg leading-relaxed whitespace-pre-line break-words">{{ currentCard.back }}</p>
                    <p v-if="currentCard.notes" class="text-xs text-fg-secondary whitespace-pre-line">{{ currentCard.notes }}</p>
                </div>

                <div class="pt-2">
                    <button v-if="!revealed" type="button" class="btn-primary w-full justify-center !py-3 text-sm" @click="revealed = true">
                        Show answer (Space)
                    </button>

                    <div v-else class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <button type="button" :disabled="submitting" class="rounded-lg px-3 py-3 text-xs font-semibold tone-danger hover:opacity-90 transition" @click="submitRating('again')">
                            <span class="block text-sm">Again</span>
                            <span class="block font-mono opacity-80 mt-0.5">1 · 1m</span>
                        </button>
                        <button type="button" :disabled="submitting" class="rounded-lg px-3 py-3 text-xs font-semibold tone-warn hover:opacity-90 transition" @click="submitRating('hard')">
                            <span class="block text-sm">Hard</span>
                            <span class="block font-mono opacity-80 mt-0.5">2</span>
                        </button>
                        <button type="button" :disabled="submitting" class="rounded-lg px-3 py-3 text-xs font-semibold tone-safe hover:opacity-90 transition" @click="submitRating('good')">
                            <span class="block text-sm">Good</span>
                            <span class="block font-mono opacity-80 mt-0.5">3</span>
                        </button>
                        <button type="button" :disabled="submitting" class="rounded-lg px-3 py-3 text-xs font-semibold tone-info hover:opacity-90 transition" @click="submitRating('easy')">
                            <span class="block text-sm">Easy</span>
                            <span class="block font-mono opacity-80 mt-0.5">4</span>
                        </button>
                    </div>
                </div>
            </section>

            <div class="flex items-center justify-between text-xs text-fg-muted">
                <span>Card {{ currentIndex + 1 }} of {{ queue.length }}</span>
                <button type="button" class="inline-flex items-center gap-1 hover:text-fg" @click="finishSession(false)">
                    <RotateCcw class="w-3 h-3" aria-hidden="true" /> End session & save
                </button>
            </div>
        </template>
    </div>
</template>
