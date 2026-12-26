<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    Layers,
    Plus,
    Play,
    Archive,
    RotateCcw,
    Pencil,
    Copy,
    Trash2,
    Search,
    Eye,
    AlertCircle,
    BookOpen,
    RotateCw,
} from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import ModalDialog from '@/components/ModalDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import TopicSelector from '@/components/TopicSelector.vue';

const route = useRoute();
const router = useRouter();
const app = useAppStore();

const tab = ref(route.query.tab === 'cards' ? 'cards' : route.query.tab === 'retention' ? 'retention' : 'decks');
const loading = ref(true);
const cardsLoaded = ref(false);
const analyticsLoaded = ref(false);
const auxLoaded = ref(false);

const decks = ref([]);
const cards = ref([]);
const queueSummary = ref(null);
const analytics = ref(null);
const subjects = ref([]);
const reviewers = ref([]);
const allTopics = ref([]);

const showArchivedDecks = ref(false);
const showArchivedCards = ref(false);
const deckFilterSubject = ref('');
const deckSearch = ref('');
const cardFilterDeck = ref('');
const cardFilterTopic = ref('');
const cardFilterState = ref('');
const cardSearch = ref('');

// Deck modal
const deckModalOpen = ref(false);
const editingDeckId = ref(null);
const savingDeck = ref(false);
const deckError = ref('');
const deckForm = ref({ subject_id: '', name: '', description: '', topic_ids: [] });

// Card modal
const cardModalOpen = ref(false);
const editingCardId = ref(null);
const savingCard = ref(false);
const cardError = ref('');
const cardPreviewSide = ref('edit');
const previewFlipped = ref(false);
const cardForm = ref({
    deck_id: '',
    reviewer_id: '',
    front: '',
    back: '',
    hint: '',
    topic: '',
    notes: '',
    topic_ids: [],
});

const deleteDeckTarget = ref(null);
const deleteCardTarget = ref(null);
const deleting = ref(false);

const compatibleReviewers = computed(() => {
    const deck = decks.value.find((d) => Number(d.id) === Number(cardForm.value.deck_id));
    if (!deck) return reviewers.value;
    return reviewers.value.filter((r) => Number(r.subject_id) === Number(deck.subject_id));
});

const deckTopics = computed(() =>
    allTopics.value.filter((t) => Number(t.subject_id) === Number(deckForm.value.subject_id)),
);

const cardTopics = computed(() => {
    const deck = decks.value.find((d) => Number(d.id) === Number(cardForm.value.deck_id));
    if (!deck) return [];
    return allTopics.value.filter((t) => Number(t.subject_id) === Number(deck.subject_id));
});

const stateTone = (state) => {
    if (state === 'relearning') return 'tone-danger';
    if (state === 'learning') return 'tone-warn';
    if (state === 'review') return 'tone-safe';
    return 'tone-info';
};

async function fetchDecks() {
    const { data } = await api.get('/flashcard-decks', {
        params: {
            archived: showArchivedDecks.value ? 1 : 0,
            subject_id: deckFilterSubject.value || undefined,
            search: deckSearch.value || undefined,
        },
    });
    decks.value = data.data;
}

const cardPage = ref(1);
const cardMeta = ref({ current_page: 1, last_page: 1, total: 0 });
const loadingMoreCards = ref(false);

async function fetchCards(append = false) {
    const isAppend = append === true;
    const nextPage = isAppend ? cardPage.value + 1 : 1;
    if (isAppend) loadingMoreCards.value = true;
    try {
        const { data } = await api.get('/flashcards', {
            params: {
                archived: showArchivedCards.value ? 1 : 0,
                deck_id: cardFilterDeck.value || undefined,
                topic_id: cardFilterTopic.value || undefined,
                state: cardFilterState.value || undefined,
                search: cardSearch.value || undefined,
                per_page: 40,
                page: nextPage,
            },
        });
        cards.value = isAppend ? [...cards.value, ...data.data] : data.data;
        cardPage.value = data.meta?.current_page ?? nextPage;
        cardMeta.value = data.meta || { current_page: nextPage, last_page: nextPage, total: cards.value.length };
    } finally {
        loadingMoreCards.value = false;
    }
}

async function ensureAuxiliaryData() {
    if (auxLoaded.value) return;
    const cachedAux = app.getCached('flashcards_aux');
    if (cachedAux) {
        reviewers.value = cachedAux.reviewers;
        allTopics.value = cachedAux.topics;
        auxLoaded.value = true;
        return;
    }
    const [revRes, topRes] = await Promise.all([api.get('/reviewers'), api.get('/topics')]);
    reviewers.value = revRes.data.data;
    allTopics.value = topRes.data.data || [];
    auxLoaded.value = true;
    app.setCached('flashcards_aux', { reviewers: reviewers.value, topics: allTopics.value });
}

async function ensureAnalytics(force = false) {
    if (!force && analyticsLoaded.value) return;
    const cached = !force ? app.getCached('flashcards_analytics') : null;
    if (cached) {
        analytics.value = cached;
        analyticsLoaded.value = true;
    }
    const { data } = await api.get('/reviews/analytics');
    analytics.value = data;
    analyticsLoaded.value = true;
    app.setCached('flashcards_analytics', data);
}

async function switchTab(nextTab) {
    tab.value = nextTab;
    if (nextTab === 'cards') {
        await Promise.all([
            cardsLoaded.value ? Promise.resolve() : fetchCards().then(() => { cardsLoaded.value = true; }),
            ensureAuxiliaryData(),
        ]).catch(() => {});
    } else if (nextTab === 'retention') {
        await ensureAnalytics().catch(() => {});
    }
}

async function fetchAll(force = false, silent = false) {
    const cachedHome = !force ? app.getCached('flashcards_home') : null;
    if (cachedHome) {
        subjects.value = cachedHome.subjects;
        decks.value = cachedHome.decks;
        queueSummary.value = cachedHome.queueSummary;
        loading.value = false;
    } else if (!silent || decks.value.length === 0) {
        loading.value = true;
    }

    try {
        const [subData, qRes] = await Promise.all([
            app.fetchSubjects(),
            api.get('/reviews/queue'),
            fetchDecks(),
        ]);
        subjects.value = subData;
        queueSummary.value = qRes.data;
        app.setCached('flashcards_home', {
            subjects: subjects.value,
            decks: decks.value,
            queueSummary: queueSummary.value,
        });

        // Refresh active secondary tab in background if user is currently on it
        if (tab.value === 'cards') {
            await Promise.all([fetchCards().then(() => { cardsLoaded.value = true; }), ensureAuxiliaryData()]);
        } else if (tab.value === 'retention') {
            await ensureAnalytics(force);
        } else if (force) {
            cardsLoaded.value = false;
            analyticsLoaded.value = false;
            app.invalidateCache('flashcards_analytics');
        }
    } catch {
        if (!cachedHome) app.toast('Failed to load flashcards workspace.', 'error');
    } finally {
        loading.value = false;
    }
}

async function openCreateDeck() {
    editingDeckId.value = null;
    deckError.value = '';
    deckForm.value = { subject_id: subjects.value[0]?.id || '', name: '', description: '', topic_ids: [] };
    deckModalOpen.value = true;
    void ensureAuxiliaryData().catch(() => {});
}

async function openEditDeck(deck) {
    editingDeckId.value = deck.id;
    deckError.value = '';
    deckForm.value = {
        subject_id: deck.subject_id,
        name: deck.name,
        description: deck.description || '',
        topic_ids: (deck.topics || []).map((t) => t.id),
    };
    deckModalOpen.value = true;
    void ensureAuxiliaryData().catch(() => {});
}

async function saveDeck() {
    savingDeck.value = true;
    deckError.value = '';
    try {
        if (editingDeckId.value) {
            await api.put(`/flashcard-decks/${editingDeckId.value}`, deckForm.value);
            app.toast('Deck updated.');
        } else {
            await api.post('/flashcard-decks', deckForm.value);
            app.toast('Deck created.');
        }
        deckModalOpen.value = false;
        await Promise.all([fetchDecks(), api.get('/reviews/queue').then((r) => (queueSummary.value = r.data))]);
    } catch (e) {
        deckError.value = extractErrorMessage(e, 'Could not save deck.');
    } finally {
        savingDeck.value = false;
    }
}

async function toggleArchiveDeck(deck) {
    try {
        const url = deck.is_archived ? `/flashcard-decks/${deck.id}/restore` : `/flashcard-decks/${deck.id}/archive`;
        const { data } = await api.post(url);
        app.toast(data.message);
        await fetchAll();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not update deck.'), 'error');
    }
}

async function confirmDeleteDeck() {
    if (!deleteDeckTarget.value) return;
    deleting.value = true;
    try {
        await api.delete(`/flashcard-decks/${deleteDeckTarget.value.id}`);
        app.toast('Deck deleted.');
        deleteDeckTarget.value = null;
        await fetchAll();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not delete deck.'), 'error');
    } finally {
        deleting.value = false;
    }
}

function openCreateCard(prefillDeckId = '', prefillReviewer = null) {
    editingCardId.value = null;
    cardError.value = '';
    cardPreviewSide.value = 'edit';
    previewFlipped.value = false;
    const matchingDeck = prefillReviewer
        ? decks.value.find((d) => Number(d.subject_id) === Number(prefillReviewer.subject_id))
        : null;
    cardForm.value = {
        deck_id: prefillDeckId || matchingDeck?.id || decks.value[0]?.id || '',
        reviewer_id: prefillReviewer?.id || '',
        front: '',
        back: '',
        hint: '',
        topic: prefillReviewer?.topic || '',
        notes: prefillReviewer ? `Source reviewer: ${prefillReviewer.title}` : '',
        topic_ids: (prefillReviewer?.topics || []).map((t) => t.id),
    };
    cardModalOpen.value = true;
    void ensureAuxiliaryData().catch(() => {});
}

function openEditCard(card) {
    editingCardId.value = card.id;
    cardError.value = '';
    cardPreviewSide.value = 'edit';
    previewFlipped.value = false;
    cardForm.value = {
        deck_id: card.deck_id,
        reviewer_id: card.reviewer_id || '',
        front: card.front,
        back: card.back,
        hint: card.hint || '',
        topic: card.topic || '',
        notes: card.notes || '',
        topic_ids: (card.topics || []).map((t) => t.id),
    };
    cardModalOpen.value = true;
    void ensureAuxiliaryData().catch(() => {});
}

async function saveCard() {
    savingCard.value = true;
    cardError.value = '';
    try {
        const payload = {
            ...cardForm.value,
            reviewer_id: cardForm.value.reviewer_id || null,
        };
        if (editingCardId.value) {
            await api.put(`/flashcards/${editingCardId.value}`, payload);
            app.toast('Flashcard updated.');
        } else {
            await api.post('/flashcards', payload);
            app.toast('Flashcard added.');
        }
        cardModalOpen.value = false;
        await fetchAll();
    } catch (e) {
        cardError.value = extractErrorMessage(e, 'Could not save flashcard.');
    } finally {
        savingCard.value = false;
    }
}

async function duplicateCard(card) {
    try {
        await api.post(`/flashcards/${card.id}/duplicate`);
        app.toast('Card duplicated.');
        await fetchAll();
    } catch {
        app.toast('Could not duplicate card.', 'error');
    }
}

async function toggleArchiveCard(card) {
    try {
        const url = card.is_archived ? `/flashcards/${card.id}/restore` : `/flashcards/${card.id}/archive`;
        const { data } = await api.post(url);
        app.toast(data.message);
        await fetchAll();
    } catch {
        app.toast('Could not update card.', 'error');
    }
}

async function confirmDeleteCard() {
    if (!deleteCardTarget.value) return;
    deleting.value = true;
    try {
        await api.delete(`/flashcards/${deleteCardTarget.value.id}`);
        app.toast('Flashcard deleted.');
        deleteCardTarget.value = null;
        await fetchAll();
    } catch {
        app.toast('Could not delete flashcard.', 'error');
    } finally {
        deleting.value = false;
    }
}

function startPractice(deckId = null, mode = 'scheduled') {
    const query = { mode };
    if (deckId) query.deck_id = String(deckId);
    router.push({ path: '/flashcards/practice', query });
}

onMounted(async () => {
    await fetchAll();
    if (route.query.create_from_reviewer) {
        await ensureAuxiliaryData().catch(() => {});
        const rev = reviewers.value.find((r) => Number(r.id) === Number(route.query.create_from_reviewer));
        if (rev) {
            await switchTab('cards');
            openCreateCard('', rev);
        }
    }
});

useSyncRefresh(['learning', 'subjects', 'reviewers'], () => fetchAll(true, true));
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div class="min-w-0">
                <h1 class="page-title text-fg">Flashcards</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Organize flashcards, review cards when they’re due, and see how well you remember what you studied.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                <button type="button" class="btn-secondary py-2! text-xs! whitespace-nowrap" :disabled="subjects.length === 0" @click="openCreateDeck">
                    <Plus class="w-3.5 h-3.5" aria-hidden="true" /> New deck
                </button>
                <button type="button" class="btn-secondary py-2! text-xs! whitespace-nowrap" :disabled="decks.length === 0" @click="openCreateCard()">
                    <Plus class="w-3.5 h-3.5" aria-hidden="true" /> New card
                </button>
                <button type="button" class="btn-primary py-2! text-xs! whitespace-nowrap" @click="startPractice(null, 'scheduled')">
                    <Play class="w-3.5 h-3.5" aria-hidden="true" /> Start daily review
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <div role="tablist" aria-label="Flashcard workspace views" class="flex flex-wrap items-center gap-1 border-b border-line">
            <button
                v-for="item in [
                    { id: 'decks', label: 'Decks & Queue' },
                    { id: 'cards', label: 'Cards' },
                    { id: 'retention', label: 'Retention' },
                ]"
                :key="item.id"
                role="tab"
                type="button"
                :aria-selected="tab === item.id"
                class="px-3.5 py-2.5 text-sm font-medium border-b-2 transition-colors whitespace-nowrap"
                :class="tab === item.id ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'"
                @click="switchTab(item.id)"
            >
                {{ item.label }}
            </button>
        </div>

        <LoadingSkeleton v-if="loading" layout="list" label="Loading flashcard decks…" :rows="3" />

        <!-- TAB 1: DECKS & DAILY QUEUE -->
        <div v-else-if="tab === 'decks'" class="space-y-5">
            <section v-if="queueSummary" class="panel p-5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="fluid-grid [--grid-min:7rem] flex-1 min-w-0">
                    <div>
                        <div class="text-xs text-fg-muted">Due today</div>
                        <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ queueSummary.counts.included_today }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Overdue</div>
                        <div class="font-display text-2xl font-bold mt-0.5" :class="queueSummary.counts.overdue > 0 ? 'text-[var(--tone-danger-fg)]' : 'text-fg'">
                            {{ queueSummary.counts.overdue }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">New quota left</div>
                        <div class="font-display text-2xl font-bold text-fg mt-0.5">
                            {{ queueSummary.limits.new_remaining_quota }}<span class="text-xs font-normal text-fg-muted"> / {{ queueSummary.limits.daily_new_cards_limit }}</span>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-fg-muted">Est. duration</div>
                        <div class="font-display text-2xl font-bold text-fg mt-0.5">
                            {{ queueSummary.counts.estimated_minutes }}m
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button type="button" class="btn-secondary py-2! text-xs!" @click="startPractice(null, 'free')">Free practice</button>
                    <button type="button" class="btn-primary py-2! text-xs!" :disabled="queueSummary.counts.included_today === 0" @click="startPractice(null, 'scheduled')">
                        <Play class="w-3.5 h-3.5" aria-hidden="true" /> Review queue
                    </button>
                </div>
            </section>

            <!-- Filters -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                    <div class="relative min-w-0 max-w-full">
                        <Search class="w-3.5 h-3.5 text-fg-muted absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <input v-model="deckSearch" @input="fetchDecks" type="search" placeholder="Search decks..." aria-label="Search decks" class="input-field pl-8! py-2! w-52! text-xs" />
                    </div>
                    <select v-model="deckFilterSubject" @change="fetchDecks" aria-label="Filter decks by subject" class="input-field w-auto! py-2! text-xs">
                        <option value="">All subjects</option>
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
                    </select>
                </div>
                <button type="button" class="btn-secondary py-2! text-xs!" @click="showArchivedDecks = !showArchivedDecks; fetchDecks()">
                    <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ showArchivedDecks ? 'View active' : 'View archived' }}
                </button>
            </div>

            <EmptyState
                v-if="decks.length === 0"
                :icon="showArchivedDecks ? Archive : Layers"
                :title="showArchivedDecks ? 'No archived decks' : 'No flashcard decks yet'"
                :description="showArchivedDecks ? 'Archived decks stay here with all cards and review history preserved.' : 'Create a deck for a subject to start practicing active recall.'"
            >
                <template v-if="!showArchivedDecks" #action>
                    <button type="button" class="btn-primary" :disabled="subjects.length === 0" @click="openCreateDeck">
                        <Plus class="w-4 h-4" aria-hidden="true" /> Create first deck
                    </button>
                </template>
            </EmptyState>

            <div v-else class="fluid-grid [--grid-min:23rem] pb-2">
                <article
                    v-for="d in decks"
                    :key="d.id"
                    class="fc-deck-card panel p-5 flex flex-col justify-between gap-4"
                >
                    <div class="min-w-0 flex items-start gap-3">
                        <span class="w-1.5 self-stretch min-h-10 rounded-full shrink-0" :style="{ backgroundColor: d.subject?.color || '#176A58' }" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-display font-semibold text-base text-fg leading-snug">{{ d.name }}</span>
                                <span v-if="d.subject" class="font-mono text-[11px] text-fg-muted">{{ d.subject.code }}</span>
                                <span v-if="d.is_archived" class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold tone-neutral">Archived</span>
                                <span
                                    v-for="t in d.topics || []"
                                    :key="`dt-${t.id}`"
                                    class="rounded-md px-1.5 py-0.5 text-[10.5px] font-medium tone-info"
                                >
                                    {{ t.name }}
                                </span>
                            </div>
                            <p v-if="d.description" class="text-xs text-fg-secondary mt-1 line-clamp-2">{{ d.description }}</p>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] font-mono text-fg-muted mt-2.5">
                                <span>{{ d.stats.total_cards }} cards</span>
                                <span>{{ d.stats.new_cards }} new</span>
                                <span :class="d.stats.due_cards > 0 ? 'text-accent font-semibold' : ''">{{ d.stats.due_cards }} due</span>
                                <span v-if="d.stats.overdue_cards > 0" class="text-[var(--tone-danger-fg)] font-semibold">{{ d.stats.overdue_cards }} overdue</span>
                                <span v-if="d.stats.relearning_cards > 0" class="text-[var(--tone-warn-fg)]">{{ d.stats.relearning_cards }} to practice again</span>
                            </div>
                            <!-- Subtle visual queue bar -->
                            <div v-if="d.stats.total_cards > 0" class="mt-2.5 h-1 w-full rounded-full bg-subtle overflow-hidden" aria-hidden="true">
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :style="{
                                        width: `${Math.min(100, Math.max(0, Math.round(((d.stats.total_cards - d.stats.due_cards - d.stats.new_cards) / d.stats.total_cards) * 100)))}%`,
                                        backgroundColor: d.subject?.color || 'var(--brand-accent)',
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-line/70">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <template v-if="!d.is_archived && !d.subject?.is_archived">
                                <button type="button" class="btn-primary py-1.5! px-3! text-xs!" @click="startPractice(d.id, 'scheduled')">
                                    <Play class="w-3 h-3" aria-hidden="true" /> Review
                                </button>
                                <button type="button" class="btn-secondary py-1.5! px-2.5! text-xs!" @click="startPractice(d.id, 'free')">Practice</button>
                                <button type="button" class="btn-secondary py-1.5! px-2.5! text-xs!" @click="cardFilterDeck = d.id; switchTab('cards'); fetchCards()">Cards</button>
                            </template>
                            <button v-else type="button" class="btn-secondary py-1.5! px-2.5! text-xs!" @click="toggleArchiveDeck(d)">
                                <RotateCcw class="w-3 h-3" aria-hidden="true" /> Restore
                            </button>
                        </div>
                        <div class="flex items-center gap-1">
                            <template v-if="!d.is_archived && !d.subject?.is_archived">
                                <button type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition" :aria-label="`Edit ${d.name}`" @click="openEditDeck(d)">
                                    <Pencil class="w-3.5 h-3.5" aria-hidden="true" />
                                </button>
                                <button type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle transition" :aria-label="`Archive ${d.name}`" @click="toggleArchiveDeck(d)">
                                    <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                                </button>
                            </template>
                            <button type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-[var(--tone-danger-fg)] hover:bg-subtle transition" :aria-label="`Delete ${d.name}`" @click="deleteDeckTarget = d">
                                <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </article>
            </div>
        </div>

        <!-- TAB 2: CARDS -->
        <div v-else-if="tab === 'cards'" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                    <div class="relative min-w-0 max-w-full">
                        <Search class="w-3.5 h-3.5 text-fg-muted absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <input v-model="cardSearch" @input="fetchCards" type="search" placeholder="Search question or topic..." aria-label="Search flashcards" class="input-field pl-8! py-2! w-56! text-xs" />
                    </div>
                    <select v-model="cardFilterDeck" @change="fetchCards" aria-label="Filter cards by deck" class="input-field w-auto! py-2! text-xs">
                        <option value="">All decks</option>
                        <option v-for="d in decks" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <select v-if="allTopics.length" v-model="cardFilterTopic" @change="fetchCards" aria-label="Filter cards by topic" class="input-field w-auto! py-2! text-xs">
                        <option value="">All topics</option>
                        <option v-for="t in allTopics" :key="t.id" :value="t.id">{{ t.subject?.code ? `${t.subject.code} · ` : '' }}{{ t.name }}</option>
                    </select>
                    <select v-model="cardFilterState" @change="fetchCards" aria-label="Filter cards by state" class="input-field w-auto! py-2! text-xs">
                        <option value="">All states</option>
                        <option value="new">New</option>
                        <option value="learning">Learning</option>
                        <option value="review">Review</option>
                        <option value="relearning">Practice again</option>
                    </select>
                </div>
                <button type="button" class="btn-secondary py-2! text-xs!" @click="showArchivedCards = !showArchivedCards; fetchCards()">
                    <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ showArchivedCards ? 'View active' : 'View archived' }}
                </button>
            </div>

            <EmptyState
                v-if="cards.length === 0"
                :icon="BookOpen"
                :title="showArchivedCards ? 'No archived flashcards' : 'No flashcards match'"
                :description="showArchivedCards ? 'Archived flashcards keep their review history here.' : 'Add cards manually or open a reviewer to create one from its topic.'"
            >
                <template v-if="!showArchivedCards && decks.length > 0" #action>
                    <button type="button" class="btn-primary" @click="openCreateCard(cardFilterDeck)">
                        <Plus class="w-4 h-4" aria-hidden="true" /> Add flashcard
                    </button>
                </template>
            </EmptyState>

            <div v-else class="panel divide-y divide-line">
                <article v-for="c in cards" :key="c.id" class="p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold capitalize" :class="stateTone(c.state)">{{ c.state }}</span>
                            <span class="font-mono text-[11px] text-fg-muted">{{ c.deck?.name }}</span>
                            <span v-if="c.topic" class="text-[11px] text-fg-muted">· {{ c.topic }}</span>
                            <span v-if="c.due_date" class="font-mono text-[10px] text-fg-muted">Due {{ c.due_date }}</span>
                            <span v-if="c.interval_days > 0" class="font-mono text-[10px] text-fg-muted">· {{ c.interval_days }}d</span>
                            <span
                                v-for="t in c.topics || []"
                                :key="`ct-${t.id}`"
                                class="rounded-md px-1.5 py-0.5 text-[10px] font-medium tone-info"
                            >
                                {{ t.name }}
                            </span>
                        </div>
                        <p class="text-sm font-medium text-fg whitespace-pre-line break-words">{{ c.front }}</p>
                        <p class="text-xs text-fg-secondary line-clamp-2 whitespace-pre-line break-words">{{ c.back }}</p>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button v-if="!c.is_archived" type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle" title="Edit" aria-label="Edit flashcard" @click="openEditCard(c)">
                            <Pencil class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button v-if="!c.is_archived" type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle" title="Duplicate" aria-label="Duplicate flashcard" @click="duplicateCard(c)">
                            <Copy class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle" :title="c.is_archived ? 'Restore' : 'Archive'" :aria-label="c.is_archived ? 'Restore flashcard' : 'Archive flashcard'" @click="toggleArchiveCard(c)">
                            <RotateCcw v-if="c.is_archived" class="w-3.5 h-3.5" aria-hidden="true" />
                            <Archive v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <button type="button" class="p-1.5 rounded-lg text-fg-muted hover:text-[var(--tone-danger-fg)] hover:bg-subtle" title="Delete" aria-label="Delete flashcard" @click="deleteCardTarget = c">
                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </article>
                <div v-if="cardMeta.current_page < cardMeta.last_page" class="px-4 py-3 bg-canvas/40 flex items-center justify-between gap-3">
                    <span class="text-xs text-fg-muted">Showing {{ cards.length }} of {{ cardMeta.total }} flashcards</span>
                    <button type="button" class="btn-secondary py-1.5! text-xs!" :disabled="loadingMoreCards" @click="fetchCards(true)">
                        {{ loadingMoreCards ? 'Loading...' : `Load more (${cardMeta.total - cards.length} remaining)` }}
                    </button>
                </div>
            </div>
        </div>

        <!-- TAB 3: RETENTION & WEAK RECALL TOPICS -->
        <div v-else-if="analytics" class="space-y-5">
            <section class="panel p-5 fluid-grid [--grid-min:8rem]">
                <div>
                    <div class="text-xs text-fg-muted">Self-rated recall (30d)</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ analytics.recall_success_label }}</div>
                    <div class="text-[11px] text-fg-muted mt-0.5">Scheduled reviews only</div>
                </div>
                <div>
                    <div class="text-xs text-fg-muted">Scheduled reviews</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ analytics.scheduled_reviews_30d }}</div>
                    <div class="text-[11px] text-fg-muted mt-0.5">+{{ analytics.free_practice_reviews_30d }} practice</div>
                </div>
                <div>
                    <div class="text-xs text-fg-muted">Active days (14d)</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ analytics.reviewed_days_last_14 }} / 14</div>
                </div>
                <div>
                    <div class="text-xs text-fg-muted">Due / overdue now</div>
                    <div class="font-display text-2xl font-bold text-fg mt-0.5">{{ analytics.due_now }} <span class="text-sm font-normal text-fg-muted">({{ analytics.overdue_count }} overdue)</span></div>
                </div>
                <p class="col-span-full text-xs text-fg-secondary border-t border-line pt-3">
                    Formula: <span class="font-mono">{{ analytics.recall_formula }}</span>. Self-rated recall reflects practice comfort, not graded exam accuracy.
                </p>
            </section>

            <div class="fluid-grid [--grid-min:20rem]">
                <section class="panel p-5 space-y-3">
                    <h2 class="font-display text-base font-semibold text-fg">Card states</h2>
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div v-for="(val, key) in analytics.states" :key="key" class="rounded-lg bg-subtle px-3.5 py-2.5 flex items-center justify-between">
                            <span class="capitalize text-fg-secondary">{{ key }}</span>
                            <span class="font-mono font-semibold text-fg">{{ val }}</span>
                        </div>
                    </div>
                </section>

                <section class="panel p-5 space-y-3">
                    <h2 class="font-display text-base font-semibold text-fg">Rating distribution (30d)</h2>
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div v-for="(val, key) in analytics.ratings_30d" :key="key" class="rounded-lg bg-subtle px-3.5 py-2.5 flex items-center justify-between">
                            <span class="capitalize text-fg-secondary">{{ key }}</span>
                            <span class="font-mono font-semibold text-fg">{{ val }}</span>
                        </div>
                    </div>
                </section>
            </div>

            <section class="panel p-5 space-y-3">
                <h2 class="font-display text-base font-semibold text-fg">Topics requiring additional practice</h2>
                <p v-if="!analytics.weak_recall_topics?.length" class="text-xs text-fg-muted">No topics are flagged for extra practice.</p>
                <div v-else class="divide-y divide-line">
                    <div v-for="wt in analytics.weak_recall_topics" :key="`${wt.subject_code}-${wt.topic}`" class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <AlertCircle class="w-3.5 h-3.5 text-[var(--tone-warn-fg)]" aria-hidden="true" />
                                <span class="text-sm font-medium text-fg">{{ wt.topic }}</span>
                                <span class="font-mono text-[11px] text-fg-muted">{{ wt.subject_code }}</span>
                            </div>
                            <p class="text-xs text-fg-secondary mt-0.5 pl-5">{{ wt.reasons.join(' ') }}</p>
                        </div>
                        <span class="text-[11px] font-mono text-fg-muted shrink-0 capitalize">{{ wt.source === 'both' ? 'Confidence + recall' : wt.source }}</span>
                    </div>
                </div>
            </section>
        </div>

        <!-- Deck Modal -->
        <ModalDialog :open="deckModalOpen" :title="editingDeckId ? 'Edit deck' : 'New flashcard deck'" @close="deckModalOpen = false">
            <form class="space-y-3.5" @submit.prevent="saveDeck">
                <p v-if="deckError" class="rounded-lg tone-danger px-3 py-2 text-xs">{{ deckError }}</p>
                <div>
                    <label class="label-text" for="deck-subject">Subject</label>
                    <select id="deck-subject" v-model="deckForm.subject_id" required class="input-field">
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="label-text" for="deck-name">Deck name</label>
                    <input id="deck-name" v-model="deckForm.name" required maxlength="120" class="input-field" placeholder="e.g., Subnetting & OSI Fundamentals" />
                </div>
                <div>
                    <label class="label-text" for="deck-desc">Description (optional)</label>
                    <textarea id="deck-desc" v-model="deckForm.description" rows="2" maxlength="1000" class="input-field" />
                </div>
                <TopicSelector
                    v-model="deckForm.topic_ids"
                    :topics="deckTopics"
                    label="Subject topics (optional)"
                    empty-text="Add topics inside Subject details to tag this deck."
                />
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn-secondary" @click="deckModalOpen = false">Cancel</button>
                    <button type="submit" class="btn-primary" :disabled="savingDeck">{{ savingDeck ? 'Saving...' : 'Save deck' }}</button>
                </div>
            </form>
        </ModalDialog>

        <!-- Card Modal -->
        <ModalDialog :open="cardModalOpen" :title="editingCardId ? 'Edit flashcard' : 'New flashcard'" max-width="max-w-xl" @close="cardModalOpen = false">
            <form class="space-y-3.5" @submit.prevent="saveCard">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-fg-secondary min-w-0">Write concise recall prompts in your own words.</p>
                    <button type="button" class="btn-secondary py-1! px-2.5! text-xs! shrink-0 whitespace-nowrap" @click="cardPreviewSide = cardPreviewSide === 'edit' ? 'preview' : 'edit'; previewFlipped = false">
                        <Eye class="w-3.5 h-3.5 shrink-0" aria-hidden="true" /> {{ cardPreviewSide === 'edit' ? 'Preview card' : 'Back to edit' }}
                    </button>
                </div>
                <p v-if="cardError" class="rounded-lg tone-danger px-3 py-2 text-xs">{{ cardError }}</p>

                <!-- Interactive 3D click-to-flip preview card -->
                <div v-if="cardPreviewSide === 'preview'" class="fc-deck-stage fc-animated py-1">
                    <div
                        class="fc-card-inner min-h-56! cursor-pointer"
                        :class="{ 'is-flipped': previewFlipped }"
                        @click="previewFlipped = !previewFlipped"
                    >
                        <div class="fc-face fc-face-front p-5 justify-between gap-4" :aria-hidden="previewFlipped">
                            <div class="flex items-center justify-between text-[11px] text-fg-muted">
                                <span class="font-medium">Question</span>
                                <span class="inline-flex items-center gap-1"><RotateCw class="w-3 h-3" aria-hidden="true" /> Click to flip</span>
                            </div>
                            <p class="font-display text-lg font-semibold text-fg whitespace-pre-line break-words my-auto">
                                {{ cardForm.front || 'Your question will appear here.' }}
                            </p>
                            <div v-if="cardForm.hint" class="text-xs text-fg-muted border-t border-line/70 pt-2">
                                Hint: {{ cardForm.hint }}
                            </div>
                            <div v-else class="text-[11px] text-fg-muted border-t border-line/70 pt-2">Front face</div>
                        </div>

                        <div class="fc-face fc-face-back p-5 justify-between gap-4" :aria-hidden="!previewFlipped">
                            <div class="flex items-center justify-between text-[11px] text-accent font-semibold">
                                <span>Answer</span>
                                <span class="inline-flex items-center gap-1 text-fg-muted font-normal"><RotateCcw class="w-3 h-3" aria-hidden="true" /> Click to flip back</span>
                            </div>
                            <p class="text-sm sm:text-base text-fg whitespace-pre-line break-words my-auto leading-relaxed">
                                {{ cardForm.back || 'Your answer will appear here.' }}
                            </p>
                            <div v-if="cardForm.notes" class="text-xs text-fg-secondary border-t border-line/70 pt-2 whitespace-pre-line">
                                {{ cardForm.notes }}
                            </div>
                            <div v-else class="text-[11px] text-fg-muted border-t border-line/70 pt-2">Back face</div>
                        </div>
                    </div>
                </div>

                <template v-else>
                    <div class="fluid-grid [--grid-min:11rem]">
                        <div>
                            <label class="label-text" for="card-deck">Deck</label>
                            <select id="card-deck" v-model="cardForm.deck_id" required class="input-field">
                                <option v-for="d in decks" :key="d.id" :value="d.id">{{ d.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="label-text" for="card-reviewer">Source reviewer (optional)</label>
                            <select id="card-reviewer" v-model="cardForm.reviewer_id" class="input-field">
                                <option value="">None</option>
                                <option v-for="r in compatibleReviewers" :key="r.id" :value="r.id">{{ r.topic }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="label-text" for="card-front">Question (front)</label>
                        <textarea id="card-front" v-model="cardForm.front" required rows="2" maxlength="2000" class="input-field" placeholder="What question should prompt your recall?" />
                    </div>
                    <div>
                        <label class="label-text" for="card-back">Answer (back)</label>
                        <textarea id="card-back" v-model="cardForm.back" required rows="3" maxlength="4000" class="input-field" placeholder="Write the answer you’ll check after you try to remember it." />
                    </div>
                    <div class="fluid-grid [--grid-min:11rem]">
                        <div>
                            <label class="label-text" for="card-hint">Hint (optional)</label>
                            <input id="card-hint" v-model="cardForm.hint" maxlength="500" class="input-field" />
                        </div>
                        <div>
                            <label class="label-text" for="card-topic">Topic (optional)</label>
                            <input id="card-topic" v-model="cardForm.topic" maxlength="160" class="input-field" />
                        </div>
                    </div>
                    <div>
                        <label class="label-text" for="card-notes">Notes (optional)</label>
                        <textarea id="card-notes" v-model="cardForm.notes" rows="2" maxlength="2000" class="input-field" />
                    </div>
                    <TopicSelector
                        v-model="cardForm.topic_ids"
                        :topics="cardTopics"
                        label="Subject topics (optional)"
                        empty-text="No structured topics for this deck's subject yet."
                    />
                </template>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="btn-secondary" @click="cardModalOpen = false">Cancel</button>
                    <button type="submit" class="btn-primary" :disabled="savingCard">{{ savingCard ? 'Saving...' : 'Save card' }}</button>
                </div>
            </form>
        </ModalDialog>

        <ConfirmDialog
            :open="!!deleteDeckTarget"
            title="Delete flashcard deck?"
            :message="`Deleting &quot;${deleteDeckTarget?.name}&quot; permanently deletes its cards and review history. Archive it instead if you want to keep learning history.`"
            confirm-text="Delete deck"
            :loading="deleting"
            @cancel="deleteDeckTarget = null"
            @confirm="confirmDeleteDeck"
        />

        <ConfirmDialog
            :open="!!deleteCardTarget"
            title="Delete flashcard?"
            message="Deleting this flashcard permanently removes its review history. Archive it instead to keep history intact."
            confirm-text="Delete card"
            :loading="deleting"
            @cancel="deleteCardTarget = null"
            @confirm="confirmDeleteCard"
        />
    </div>
</template>
