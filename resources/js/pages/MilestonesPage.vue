<script setup>
import { computed, onMounted, ref } from 'vue';
import { ArrowRight, Check } from 'lucide-vue-next';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import MilestoneBadge from '@/components/MilestoneBadge.vue';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatDate, formatMinutes } from '@/lib/format';

const app = useAppStore();
const category = ref('all');
const status = ref('all');
const loading = ref(true);
const failed = ref(false);
const items = computed(() => app.milestones?.achievements ?? []);
const categories = computed(() => [...new Map(items.value.map(item => [item.category, item.category_title]))]);
const earned = computed(() => items.value.filter(item => item.unlocked));
const recent = computed(() => [...earned.value].sort((a, b) => b.achieved_at.localeCompare(a.achieved_at)).slice(0, 3));
const next = computed(() => {
    const candidates = items.value.filter(item => !item.unlocked && item.progress > 0)
        .sort((a, b) => b.progress / b.target - a.progress / a.target);
    return candidates.filter((item, index) => candidates.findIndex(candidate => candidate.family === item.family) === index).slice(0, 3);
});
const visible = computed(() => items.value.filter(item =>
    (category.value === 'all' || item.category === category.value)
    && (status.value === 'all' || (status.value === 'earned' ? item.unlocked : !item.unlocked))
));

function progressLabel(item) {
    if (['study_minutes', 'best_week_minutes'].includes(item.family)) {
        return formatMinutes(item.progress) + ' of ' + formatMinutes(item.target);
    }
    return item.progress + ' of ' + item.target;
}

async function load(silent = false) {
    if (!silent || !app.milestones) {
        loading.value = true;
    }
    failed.value = false;
    try {
        await app.fetchMilestones();
    } catch {
        if (!silent) failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(() => load(false));
useSyncRefresh(['reflections', 'tasks', 'sessions', 'learning', 'planner'], () => load(true));
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="page-title text-fg">Milestones</h1>
                <p class="mt-2 text-sm text-fg-secondary">See what you’ve built through everyday study, planning, and practice.</p>
            </div>
            <div v-if="items.length" class="tone-warn rounded-lg border px-4 py-2 text-sm">
                <strong>{{ earned.length }} of {{ items.length }}</strong> unlocked
            </div>
        </header>

        <LoadingSkeleton v-if="loading && !items.length" layout="list" label="Getting your milestones ready…" />
        <div v-else-if="failed" class="panel p-5">
            <p role="alert" class="text-fg-secondary">Your milestones couldn’t load.</p>
            <button class="btn-secondary mt-3" type="button" @click="load">Try again</button>
        </div>
        <template v-else>
            <div v-if="recent.length || next.length" class="fluid-grid [--grid-min:21rem]">
                <section v-if="recent.length" class="panel p-4 sm:p-5">
                    <h2 class="font-display text-lg font-semibold">Recently unlocked</h2>
                    <ul class="mt-3 space-y-2">
                        <li v-for="item in recent" :key="item.slug" class="flex items-center gap-3 text-sm">
                            <MilestoneBadge :item="item" />
                            <div class="min-w-0">
                                <p class="font-semibold">{{ item.title }}</p>
                                <p class="text-xs text-fg-secondary">{{ formatDate(item.achieved_at) }}</p>
                            </div>
                        </li>
                    </ul>
                </section>
                <section v-if="next.length" class="panel p-4 sm:p-5">
                    <h2 class="font-display text-lg font-semibold">Within reach</h2>
                    <ul class="mt-3 space-y-2">
                        <li v-for="item in next" :key="item.slug" class="flex items-center gap-3 text-sm">
                            <MilestoneBadge :item="item" />
                            <div class="min-w-0">
                                <router-link :to="item.action_url" class="font-semibold hover:underline">{{ item.title }}</router-link>
                                <p class="text-xs text-fg-secondary">{{ progressLabel(item) }}</p>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>

            <section class="panel divide-y divide-line">
                <header class="flex flex-wrap items-end justify-between gap-3 p-4 sm:p-5">
                    <h2 class="font-display text-lg font-semibold">All milestones</h2>
                    <div class="flex flex-wrap gap-2">
                        <label class="text-xs text-fg-secondary">
                            Category
                            <select v-model="category" class="input-field mt-1">
                                <option value="all">All categories</option>
                                <option v-for="[key,title] in categories" :key="key" :value="key">{{ title }}</option>
                            </select>
                        </label>
                        <label class="text-xs text-fg-secondary">
                            Status
                            <select v-model="status" class="input-field mt-1">
                                <option value="all">All statuses</option>
                                <option value="earned">Unlocked</option>
                                <option value="locked">Still ahead</option>
                            </select>
                        </label>
                    </div>
                </header>
                <p v-if="!visible.length" class="p-5 text-sm text-fg-secondary">No milestones match those filters.</p>
                <details v-for="item in visible" :key="item.slug" class="group">
                    <summary class="flex min-h-16 cursor-pointer list-none flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                        <MilestoneBadge :item="item" />
                        <span class="min-w-0 flex-1">
                            <strong class="block text-sm">{{ item.title }}</strong>
                            <span class="block text-xs text-fg-secondary">{{ item.category_title }}</span>
                        </span>
                        <span class="flex items-center gap-1 text-xs font-medium" :class="item.unlocked ? 'text-accent' : 'text-fg-secondary'">
                            <Check v-if="item.unlocked" class="size-3.5" aria-hidden="true" />
                            {{ item.unlocked ? 'Unlocked' : item.progress ? progressLabel(item) : 'Locked' }}
                        </span>
                        <ArrowRight class="size-3.5 text-fg-muted group-open:rotate-90" aria-hidden="true" />
                    </summary>
                    <div class="space-y-2 pb-4 pl-16 pr-4 text-sm text-fg-secondary sm:pl-[4.5rem]">
                        <p>{{ item.description }}</p>
                        <p v-if="item.unlocked">Unlocked {{ formatDate(item.achieved_at) }}</p>
                        <template v-else>
                            <progress class="student-progress max-w-52" :value="item.progress" :max="item.target" :aria-label="item.title + ' progress'" />
                            <p>{{ progressLabel(item) }}</p>
                            <router-link v-if="item.action_url !== '/milestones'" :to="item.action_url" class="inline-flex items-center gap-1 font-medium text-accent hover:underline">
                                Take the next step <ArrowRight class="size-3.5" aria-hidden="true" />
                            </router-link>
                        </template>
                    </div>
                </details>
            </section>
        </template>
    </div>
</template>
