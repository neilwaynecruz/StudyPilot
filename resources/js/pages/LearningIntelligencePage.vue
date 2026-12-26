<script setup>
import { ref, computed, onMounted } from "vue";
import { Line } from "vue-chartjs";
import {
    Chart as ChartJS,
    Title,
    Tooltip,
    Legend,
    LineElement,
    PointElement,
    CategoryScale,
    LinearScale,
    Filler,
} from "chart.js";
import {
    Compass,
    Play,
    ArrowRight,
    Check,
    X,
    AlertCircle,
    TrendingUp,
    FolderTree,
    LayoutGrid,
    Info,
    RefreshCw,
} from "lucide-vue-next";
import api, { extractErrorMessage } from "@/lib/api";
import { useAppStore } from "@/stores/app";
import { useSyncRefresh } from "@/composables/useLiveSync";
import { useTheme } from "@/composables/useTheme";
import { chartThemeColors, formatShortDate, formatTimeAgo } from "@/lib/format";
import MasteryArcGauge from "@/components/MasteryArcGauge.vue";
import MasteryBadge from "@/components/MasteryBadge.vue";
import TopicTree from "@/components/TopicTree.vue";
import TopicDetailDrawer from "@/components/TopicDetailDrawer.vue";
import EmptyState from "@/components/EmptyState.vue";
import LoadingSkeleton from "@/components/LoadingSkeleton.vue";

ChartJS.register(
    Title,
    Tooltip,
    Legend,
    LineElement,
    PointElement,
    CategoryScale,
    LinearScale,
    Filler,
);

const app = useAppStore();
const { isDark } = useTheme();

const loading = ref(true);
const loadError = ref(false);
const data = ref(null);
const subjectFilter = ref("");
const mapView = ref("tree"); // tree | chips
const selectedTopic = ref(null);
const loadingTopic = ref(false);
const actingKey = ref("");

const palette = computed(() => chartThemeColors(isDark.value));

const trendChartData = computed(() => {
    const items = data.value?.mastery_trend || [];
    const c = palette.value;
    return {
        labels: items.map((d) => d.label),
        datasets: [
            {
                label: "Average measured mastery (%)",
                data: items.map((d) => d.average_score),
                borderColor: c.accent,
                backgroundColor: c.accentSoft,
                fill: true,
                tension: 0.32,
                pointBackgroundColor: c.accent,
                pointRadius: 3.5,
            },
        ],
    };
});

const trendChartOpts = computed(() => {
    const c = palette.value;
    return {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: c.tooltipBg,
                titleColor: c.tooltipFg,
                bodyColor: c.tooltipFg,
                padding: 10,
                cornerRadius: 8,
            },
        },
        scales: {
            y: {
                min: 0,
                max: 100,
                grid: { color: c.grid },
                ticks: {
                    color: c.tick,
                    font: { size: 11 },
                    callback: (v) => `${v}%`,
                },
                border: { display: false },
            },
            x: {
                grid: { display: false },
                ticks: { color: c.tick, font: { size: 11 } },
                border: { display: false },
            },
        },
    };
});

const subjectsWithTopics = computed(() =>
    (data.value?.subjects || []).filter((s) => s.total_topics > 0),
);

function gapTone(classification) {
    if (classification === "repeated_difficulty") return "tone-danger";
    if (classification === "needs_attention") return "tone-orange";
    if (classification === "review_recommended") return "tone-warn";
    if (classification === "improving" || classification === "performing_well")
        return "tone-safe";
    return "tone-neutral";
}

function chipTone(mastery) {
    const status = mastery?.status;
    if (status === "strong_retention") return "tone-safe";
    if (status === "proficient") return "tone-info";
    if (status === "developing") return "tone-warn";
    if (status === "needs_attention") return "tone-danger";
    return "tone-neutral";
}

async function fetchData(silent = false) {
    const cacheKey = `learning_intel_${subjectFilter.value || "all"}`;
    const cached = app.getCached(cacheKey);
    if (cached) {
        data.value = cached;
        loading.value = false;
    } else if (!silent || !data.value) {
        loading.value = true;
    }
    loadError.value = false;
    try {
        const res = await api.get("/learning-intelligence", {
            params: subjectFilter.value
                ? { subject_id: subjectFilter.value }
                : {},
        });
        data.value = res.data.data;
        app.setCached(cacheKey, data.value);
    } catch {
        if (!cached) {
            loadError.value = true;
            app.toast("Could not load learning intelligence.", "error");
        }
    } finally {
        loading.value = false;
    }
}

async function selectTopic(topicOrId) {
    const id =
        typeof topicOrId === "object"
            ? (topicOrId.topic_id ?? topicOrId.id)
            : topicOrId;
    if (!id) return;
    loadingTopic.value = true;
    try {
        const { data: res } = await api.get(`/topics/${id}`);
        selectedTopic.value = res.data;
    } catch {
        app.toast("Could not load topic breakdown.", "error");
    } finally {
        loadingTopic.value = false;
    }
}

async function recordRecState(rec, status) {
    if (!rec?.recommendation_key) return;
    actingKey.value = rec.recommendation_key;
    try {
        const { data: res } = await api.post("/recommendations/state", {
            recommendation_key: rec.recommendation_key,
            status,
        });
        if (status === "dismissed" || status === "completed") {
            app.toast(res.message);
            await fetchData();
        }
    } catch (e) {
        app.toast(
            extractErrorMessage(e, "Could not update suggestion."),
            "error",
        );
    } finally {
        actingKey.value = "";
    }
}

onMounted(() => fetchData(false));
useSyncRefresh(["learning", "subjects", "reviewers", "tasks"], () =>
    fetchData(true),
);
</script>

<template>
    <div class="space-y-6">
        <!-- Editorial Header -->
        <div
            class="flex flex-wrap items-end justify-between gap-(--section-gap)"
        >
            <div class="min-w-0">
                <h1 class="page-title text-fg">Learning Intelligence</h1>
                <p class="text-sm text-fg-secondary mt-1 max-w-2xl">
                    See which topics you truly retain, where recent practice
                    shows difficulty, and what to review next.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
                <select
                    v-if="data?.subjects_filter?.length"
                    v-model="subjectFilter"
                    aria-label="Filter learning intelligence by subject"
                    class="input-field w-auto! py-2! text-xs"
                    @change="
                        selectedTopic = null;
                        fetchData();
                    "
                >
                    <option value="">All active subjects</option>
                    <option
                        v-for="s in data.subjects_filter"
                        :key="s.id"
                        :value="String(s.id)"
                    >
                        {{ s.code }} — {{ s.name }}
                    </option>
                </select>
                <router-link
                    to="/flashcards/practice?mode=scheduled"
                    class="btn-primary py-2! text-xs!"
                >
                    <Play class="w-3.5 h-3.5" aria-hidden="true" /> Practice due
                    cards
                </router-link>
            </div>
        </div>

        <LoadingSkeleton
            v-if="loading"
            layout="dashboard"
            label="Analyzing topic mastery and recent practice…"
            :rows="3"
        />

        <section v-else-if="loadError" class="panel p-8 text-center space-y-3">
            <p class="font-display text-base font-semibold text-fg">
                We couldn’t load your learning overview.
            </p>
            <p class="text-xs text-fg-secondary">
                Check your connection and try again.
            </p>
            <button
                type="button"
                class="btn-secondary py-2! text-xs!"
                @click="fetchData"
            >
                <RefreshCw class="w-3.5 h-3.5" aria-hidden="true" /> Retry
            </button>
        </section>

        <EmptyState
            v-else-if="data && data.overview.total_topics === 0"
            :icon="Compass"
            title="Organize your first subject’s topics"
            description="Add topics inside any subject and link your flashcards or reviewers. Once you complete at least 3 reviews per topic, StudyPilot tracks retention and highlights topics that need more practice."
        >
            <template #action>
                <router-link to="/subjects" class="btn-primary">
                    Open Subjects
                    <ArrowRight class="w-4 h-4" aria-hidden="true" />
                </router-link>
            </template>
        </EmptyState>

        <template v-else-if="data">
            <!-- Asymmetric Hero: Priority Insight (8 cols) + Mastery Coverage Arc (4 cols) -->
            <div
                class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5"
            >
                <section
                    class="@min-[50rem]/workspace:col-span-8 panel p-6 flex flex-col justify-between gap-5 relative overflow-hidden"
                >
                    <div class="space-y-3">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="
                                    data.top_insight
                                        ? gapTone(
                                              data.top_insight.classification,
                                          )
                                        : 'tone-safe'
                                "
                            >
                                <AlertCircle
                                    v-if="data.top_insight"
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                                <TrendingUp
                                    v-else
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                                {{
                                    data.top_insight
                                        ? `Top priority · ${data.top_insight.classification_label}`
                                        : "All measured topics on track"
                                }}
                            </span>
                            <span
                                v-if="data.top_insight?.subject_code"
                                class="font-mono text-xs text-fg-muted"
                            >
                                {{ data.top_insight.subject_code }} ·
                                {{ data.top_insight.period }}
                            </span>
                        </div>

                        <template v-if="data.top_insight">
                            <div>
                                <h2
                                    class="font-display text-xl sm:text-2xl font-bold text-fg leading-snug"
                                >
                                    {{ data.top_insight.title }}
                                </h2>
                                <p
                                    class="text-sm text-fg-secondary mt-1.5 leading-relaxed max-w-2xl"
                                >
                                    {{ data.top_insight.identified }}
                                    {{ data.top_insight.why_it_matters }}
                                </p>
                            </div>

                            <div
                                class="rounded-xl bg-canvas/70 border border-line px-4 py-3 text-xs text-fg-secondary"
                            >
                                <span class="font-semibold text-fg"
                                    >Evidence:</span
                                >
                                {{ data.top_insight.evidence }}
                            </div>
                        </template>

                        <template
                            v-else-if="data.overview.measured_topics === 0"
                        >
                            <div>
                                <h2
                                    class="font-display text-xl sm:text-2xl font-bold text-fg leading-snug"
                                >
                                    Not enough practice yet to measure mastery
                                </h2>
                                <p
                                    class="text-sm text-fg-secondary mt-1.5 leading-relaxed max-w-2xl"
                                >
                                    You have
                                    {{ data.overview.total_topics }} topic{{
                                        data.overview.total_topics === 1
                                            ? ""
                                            : "s"
                                    }}
                                    organized. Complete at least 3 linked
                                    flashcard reviews (including 1 scheduled
                                    review across 2 cards or days) to unlock
                                    explainable mastery scores.
                                </p>
                            </div>
                        </template>

                        <template v-else>
                            <div>
                                <h2
                                    class="font-display text-xl sm:text-2xl font-bold text-fg leading-snug"
                                >
                                    Your practiced topics are holding steady
                                </h2>
                                <p
                                    class="text-sm text-fg-secondary mt-1.5 leading-relaxed max-w-2xl"
                                >
                                    {{ data.overview.proficient_or_strong }} of
                                    {{ data.overview.measured_topics }} measured
                                    topics are proficient or showing strong
                                    retention. Stay on top of your scheduled
                                    queue to keep recall fresh.
                                </p>
                            </div>
                        </template>
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-line"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <router-link
                                v-if="data.top_insight"
                                :to="data.top_insight.action_url"
                                class="btn-primary py-2! text-xs!"
                                @click="
                                    recordRecState(data.top_insight, 'accepted')
                                "
                            >
                                <Play class="w-3.5 h-3.5" aria-hidden="true" />
                                {{ data.top_insight.action_label }}
                            </router-link>
                            <button
                                v-if="data.top_insight?.topic_id"
                                type="button"
                                class="btn-secondary py-2! text-xs!"
                                @click="selectTopic(data.top_insight.topic_id)"
                            >
                                Inspect evidence
                            </button>
                            <router-link
                                v-else-if="!data.top_insight"
                                to="/flashcards/practice?mode=scheduled"
                                class="btn-primary py-2! text-xs!"
                            >
                                <Play class="w-3.5 h-3.5" aria-hidden="true" />
                                Start scheduled review
                            </router-link>
                        </div>

                        <div
                            v-if="data.top_insight"
                            class="flex items-center gap-1"
                        >
                            <button
                                type="button"
                                class="btn-ghost text-xs!"
                                :disabled="
                                    actingKey ===
                                    data.top_insight.recommendation_key
                                "
                                @click="
                                    recordRecState(
                                        data.top_insight,
                                        'completed',
                                    )
                                "
                            >
                                <Check class="w-3.5 h-3.5" aria-hidden="true" />
                                Done
                            </button>
                            <button
                                type="button"
                                class="btn-ghost text-xs!"
                                :disabled="
                                    actingKey ===
                                    data.top_insight.recommendation_key
                                "
                                @click="
                                    recordRecState(
                                        data.top_insight,
                                        'dismissed',
                                    )
                                "
                            >
                                <X class="w-3.5 h-3.5" aria-hidden="true" />
                                Hide
                            </button>
                        </div>
                    </div>
                </section>

                <section
                    class="@min-[50rem]/workspace:col-span-4 panel p-5 flex flex-col justify-between gap-4"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-sm font-semibold text-fg">
                            Retention coverage
                        </h2>
                        <span class="font-mono text-[11px] text-fg-muted">{{
                            data.algorithm_version
                        }}</span>
                    </div>

                    <MasteryArcGauge
                        :percent="data.overview.proficient_coverage_percent"
                        :measured-count="data.overview.measured_topics"
                        :proficient-count="data.overview.proficient_or_strong"
                        :total-topics="data.overview.total_topics"
                    />

                    <div
                        class="grid grid-cols-3 gap-2 pt-3 border-t border-line text-center"
                    >
                        <div>
                            <div
                                class="font-display text-base font-bold text-fg"
                            >
                                {{ data.overview.subjects_with_evidence }}
                            </div>
                            <div class="text-[10.5px] text-fg-muted">
                                Active subjects
                            </div>
                        </div>
                        <div>
                            <div
                                class="font-display text-base font-bold text-(--tone-safe-fg)"
                            >
                                {{ data.overview.topics_improving }}
                            </div>
                            <div class="text-[10.5px] text-fg-muted">
                                Improving
                            </div>
                        </div>
                        <div>
                            <div
                                class="font-display text-base font-bold text-fg-secondary"
                            >
                                {{ data.overview.topics_insufficient_data }}
                            </div>
                            <div class="text-[10.5px] text-fg-muted">
                                Unmeasured
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Quiet 4-Stat Strip -->
            <div class="panel px-5 py-4 fluid-grid [--grid-min:9rem]">
                <div class="sm:pr-4">
                    <div class="text-xs text-fg-muted">Measured topics</div>
                    <div class="font-display text-xl font-bold text-fg mt-0.5">
                        {{ data.overview.measured_topics }}
                        <span class="text-xs font-normal text-fg-muted"
                            >/ {{ data.overview.total_topics }}</span
                        >
                    </div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">Need more practice</div>
                    <div
                        class="font-display text-xl font-bold mt-0.5"
                        :class="
                            data.overview.topics_needing_attention > 0
                                ? 'text-(--tone-orange-fg)'
                                : 'text-fg'
                        "
                    >
                        {{ data.overview.topics_needing_attention }}
                    </div>
                </div>
                <div class="pt-3 sm:pt-0 sm:px-4">
                    <div class="text-xs text-fg-muted">
                        Confidence mismatches
                    </div>
                    <div
                        class="font-display text-xl font-bold mt-0.5"
                        :class="
                            data.confidence_divergences.length > 0
                                ? 'text-(--tone-warn-fg)'
                                : 'text-fg'
                        "
                    >
                        {{ data.confidence_divergences.length }}
                    </div>
                </div>
                <div class="pt-3 sm:pt-0 sm:pl-4">
                    <div class="text-xs text-fg-muted">
                        Proficient &amp; strong
                    </div>
                    <div
                        class="font-display text-xl font-bold text-accent mt-0.5"
                    >
                        {{ data.overview.proficient_or_strong }}
                    </div>
                </div>
            </div>

            <!-- Main Exploration Grid: Topic Mastery Map (7 cols) + Gaps or Selected Topic Detail (5 cols) -->
            <div
                class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5 items-start"
            >
                <section
                    class="@min-[50rem]/workspace:col-span-7 panel overflow-hidden"
                >
                    <div
                        class="px-5 py-4 border-b border-line flex flex-wrap items-center justify-between gap-3"
                    >
                        <div>
                            <h2
                                class="font-display text-base font-semibold text-fg"
                            >
                                Subject &amp; topic mastery
                            </h2>
                            <p class="text-xs text-fg-muted mt-0.5">
                                Select any topic to inspect how its score is
                                calculated.
                            </p>
                        </div>

                        <div
                            class="inline-flex rounded-lg border border-line bg-canvas/60 p-0.5"
                            role="group"
                            aria-label="Topic map view"
                        >
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition"
                                :class="
                                    mapView === 'tree'
                                        ? 'bg-surface text-fg shadow-xs'
                                        : 'text-fg-muted hover:text-fg'
                                "
                                :aria-pressed="mapView === 'tree'"
                                @click="mapView = 'tree'"
                            >
                                <FolderTree
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                                Hierarchy
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition"
                                :class="
                                    mapView === 'chips'
                                        ? 'bg-surface text-fg shadow-xs'
                                        : 'text-fg-muted hover:text-fg'
                                "
                                :aria-pressed="mapView === 'chips'"
                                @click="mapView = 'chips'"
                            >
                                <LayoutGrid
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                                At a glance
                            </button>
                        </div>
                    </div>

                    <div class="divide-y divide-line">
                        <div
                            v-for="sub in subjectsWithTopics"
                            :key="sub.id"
                            class="p-5 space-y-3"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span
                                        class="w-2.5 h-2.5 rounded-full shrink-0"
                                        :style="{ backgroundColor: sub.color }"
                                        aria-hidden="true"
                                    />
                                    <router-link
                                        :to="`/subjects/${sub.id}`"
                                        class="font-display font-semibold text-sm text-fg hover:text-accent transition truncate"
                                    >
                                        {{ sub.code }} — {{ sub.name }}
                                    </router-link>
                                </div>
                                <div
                                    class="flex items-center gap-2 text-xs text-fg-muted shrink-0"
                                >
                                    <span
                                        >{{ sub.measured_topics }}/{{
                                            sub.total_topics
                                        }}
                                        measured</span
                                    >
                                    <MasteryBadge
                                        v-if="sub.average_score !== null"
                                        :status="sub.average_status"
                                        :score="sub.average_score"
                                        compact
                                    />
                                </div>
                            </div>

                            <!-- Hierarchy View (connected vertical rails) -->
                            <TopicTree
                                v-if="mapView === 'tree'"
                                :nodes="sub.tree"
                                readonly
                                :selected-id="selectedTopic?.id ?? null"
                                @select="selectTopic"
                            >
                                <template #badge="{ node }">
                                    <MasteryBadge
                                        v-if="node.mastery"
                                        :mastery="node.mastery"
                                        compact
                                    />
                                </template>
                            </TopicTree>

                            <!-- Concept Chips View (inspired by Lumina grouped mastery pills) -->
                            <div v-else class="flex flex-wrap gap-2 pt-1">
                                <button
                                    v-for="t in sub.flat_topics"
                                    :key="t.id"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-medium transition hover:opacity-90"
                                    :class="[
                                        chipTone(t.mastery),
                                        selectedTopic?.id === t.id
                                            ? 'ring-2 ring-accent'
                                            : '',
                                    ]"
                                    @click="selectTopic(t)"
                                >
                                    <span>{{ t.name }}</span>
                                    <span
                                        v-if="
                                            t.mastery?.score !== null &&
                                            t.mastery?.score !== undefined
                                        "
                                        class="font-mono font-semibold opacity-85"
                                    >
                                        {{ t.mastery.score }}%
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Right Column: Contextual Topic Drawer OR Prioritized Knowledge Gaps -->
                <div
                    class="@min-[50rem]/workspace:col-span-5 space-y-5 lg:sticky lg:top-20"
                >
                    <LoadingSkeleton v-if="loadingTopic" :rows="2" />

                    <TopicDetailDrawer
                        v-else-if="selectedTopic"
                        :topic="selectedTopic"
                        @close="selectedTopic = null"
                    />

                    <section v-else class="panel overflow-hidden">
                        <div
                            class="px-5 py-4 border-b border-line flex items-center justify-between gap-2"
                        >
                            <div>
                                <h2
                                    class="font-display text-base font-semibold text-fg"
                                >
                                    Topics that need more practice
                                </h2>
                                <p class="text-xs text-fg-muted mt-0.5">
                                    Ranked by recent difficulty, overdue
                                    reviews, and upcoming exams.
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="data.gaps.length === 0"
                            class="px-5 py-8 text-center space-y-1.5"
                        >
                            <p class="text-sm font-medium text-fg">
                                No knowledge gaps flagged right now
                            </p>
                            <p class="text-xs text-fg-muted">
                                {{
                                    data.overview.topics_insufficient_data > 0
                                        ? `${data.overview.topics_insufficient_data} topic(s) simply need more practice before mastery can be measured.`
                                        : "All measured topics are performing well."
                                }}
                            </p>
                        </div>

                        <ul v-else class="divide-y divide-line">
                            <li
                                v-for="gap in data.gaps.slice(0, 6)"
                                :key="gap.topic_id"
                                class="p-4 space-y-2.5"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <button
                                        type="button"
                                        class="text-left min-w-0 flex-1 group"
                                        @click="selectTopic(gap.topic_id)"
                                    >
                                        <div
                                            class="flex flex-wrap items-center gap-1.5"
                                        >
                                            <span
                                                v-if="gap.subject"
                                                class="font-mono text-[11px] text-fg-muted"
                                                >{{ gap.subject.code }}</span
                                            >
                                            <span
                                                class="rounded-md px-1.5 py-0.5 text-[10.5px] font-medium"
                                                :class="
                                                    gapTone(gap.classification)
                                                "
                                            >
                                                {{ gap.classification_label }}
                                            </span>
                                        </div>
                                        <div
                                            class="font-display font-semibold text-sm text-fg group-hover:text-accent transition mt-0.5"
                                        >
                                            {{ gap.topic_name }}
                                        </div>
                                    </button>
                                    <span
                                        v-if="gap.mastery_score !== null"
                                        class="font-mono text-sm font-bold text-fg shrink-0"
                                    >
                                        {{ gap.mastery_score }}%
                                    </span>
                                </div>

                                <p
                                    class="text-xs text-fg-secondary leading-relaxed"
                                >
                                    {{ gap.identified }} {{ gap.evidence }}
                                </p>

                                <p
                                    v-if="
                                        gap.confidence?.divergence ===
                                        'overconfident'
                                    "
                                    class="rounded-lg tone-warn px-2.5 py-1.5 text-[11px]"
                                >
                                    {{ gap.confidence.divergence_message }}
                                </p>

                                <div
                                    class="flex items-center justify-between gap-2 pt-1"
                                >
                                    <router-link
                                        :to="gap.action_url"
                                        class="text-xs font-semibold text-accent hover:underline inline-flex items-center gap-1"
                                    >
                                        {{ gap.action_label }}
                                        <ArrowRight
                                            class="w-3 h-3"
                                            aria-hidden="true"
                                        />
                                    </router-link>
                                    <button
                                        type="button"
                                        class="text-[11px] text-fg-muted hover:text-fg"
                                        @click="selectTopic(gap.topic_id)"
                                    >
                                        Why?
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </section>

                    <!-- Unmeasured topics callout (distinct from weaknesses) -->
                    <section
                        v-if="data.insufficient_topics.length && !selectedTopic"
                        class="panel p-4 space-y-2"
                    >
                        <div class="text-xs font-semibold text-fg">
                            Not enough practice yet ({{
                                data.insufficient_topics.length
                            }})
                        </div>
                        <p class="text-[11px] text-fg-muted leading-relaxed">
                            These topics aren’t flagged as weak — they just need
                            at least 3 recorded reviews before StudyPilot shows
                            a mastery score.
                        </p>
                        <div class="flex flex-wrap gap-1.5 pt-1">
                            <button
                                v-for="t in data.insufficient_topics.slice(
                                    0,
                                    8,
                                )"
                                :key="t.topic_id"
                                type="button"
                                class="rounded-lg px-2.5 py-1 text-[11px] tone-neutral hover:opacity-85 transition"
                                @click="selectTopic(t.topic_id)"
                            >
                                {{ t.topic_name }}
                            </button>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Historical Mastery Trend + Recent Learning Evidence -->
            <div
                class="grid grid-cols-1 @min-[50rem]/workspace:grid-cols-12 gap-5"
            >
                <section
                    class="@min-[50rem]/workspace:col-span-7 panel p-5 space-y-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h2
                                class="font-display text-base font-semibold text-fg"
                            >
                                Mastery trend (last 30 days)
                            </h2>
                            <p class="text-xs text-fg-muted">
                                Daily average across measured topics with
                                recorded snapshots.
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="data.mastery_trend.length < 2"
                        class="py-10 text-center text-xs text-fg-muted"
                    >
                        Practice on multiple days to see how your topic mastery
                        changes over time.
                    </div>
                    <template v-else>
                        <div class="h-56 w-full overflow-hidden">
                            <Line
                                :data="trendChartData"
                                :options="trendChartOpts"
                            />
                        </div>
                        <details class="text-xs text-fg-muted">
                            <summary class="cursor-pointer hover:text-fg">
                                View accessible data table
                            </summary>
                            <div
                                class="mt-2 overflow-x-auto"
                                tabindex="0"
                                role="region"
                                aria-label="Review confidence by topic"
                            >
                                <table
                                    class="w-full text-left border-collapse text-xs"
                                >
                                    <thead>
                                        <tr
                                            class="border-b border-line text-fg-muted"
                                        >
                                            <th class="py-1.5 pr-4">Date</th>
                                            <th class="py-1.5 pr-4">
                                                Avg mastery
                                            </th>
                                            <th class="py-1.5">
                                                Topics measured
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="row in data.mastery_trend"
                                            :key="row.date"
                                            class="border-b border-line/60"
                                        >
                                            <td class="py-1.5 pr-4">
                                                {{ formatShortDate(row.date) }}
                                            </td>
                                            <td class="py-1.5 pr-4 font-mono">
                                                {{ row.average_score }}%
                                            </td>
                                            <td class="py-1.5 font-mono">
                                                {{ row.topics_measured }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </template>
                </section>

                <section
                    class="@min-[50rem]/workspace:col-span-5 panel overflow-hidden"
                >
                    <div class="px-5 py-4 border-b border-line">
                        <h2
                            class="font-display text-base font-semibold text-fg"
                        >
                            Recent learning evidence
                        </h2>
                        <p class="text-xs text-fg-muted mt-0.5">
                            Latest recorded recall ratings feeding topic
                            mastery.
                        </p>
                    </div>
                    <div
                        v-if="data.recent_evidence.length === 0"
                        class="px-5 py-10 text-center text-xs text-fg-muted"
                    >
                        No topic-linked practice recorded yet.
                    </div>
                    <ul v-else class="divide-y divide-line">
                        <li
                            v-for="ev in data.recent_evidence.slice(0, 8)"
                            :key="ev.id"
                            class="px-5 py-2.5 flex items-center justify-between gap-3 text-xs"
                        >
                            <div class="min-w-0">
                                <button
                                    type="button"
                                    class="font-medium text-fg hover:text-accent truncate block max-w-full text-left"
                                    @click="selectTopic(ev.topic_id)"
                                >
                                    {{ ev.topic_name }}
                                </button>
                                <div class="text-[11px] text-fg-muted">
                                    {{ ev.subject_code }} ·
                                    {{
                                        ev.is_scheduled
                                            ? "Scheduled recall"
                                            : "Practice"
                                    }}
                                    · {{ formatTimeAgo(ev.occurred_at) }}
                                </div>
                            </div>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-medium capitalize shrink-0"
                                :class="
                                    ev.is_positive
                                        ? 'tone-safe'
                                        : ev.rating === 'hard'
                                          ? 'tone-warn'
                                          : 'tone-danger'
                                "
                            >
                                {{ ev.rating }}
                            </span>
                        </li>
                    </ul>
                </section>
            </div>

            <p class="text-[11px] text-fg-muted flex items-start gap-1.5">
                <Info class="w-3.5 h-3.5 shrink-0 mt-0.5" aria-hidden="true" />
                <span>{{ data.disclaimer }}</span>
            </p>
        </template>
    </div>
</template>
