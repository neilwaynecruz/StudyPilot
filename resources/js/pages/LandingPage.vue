<script setup>
import { computed } from 'vue';
import { ArrowRight, Sun, Moon, Monitor, Play } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import BotanicalHorizon from '@/components/BotanicalHorizon.vue';
import { useAuthStore } from '@/stores/auth';
import { useTheme } from '@/composables/useTheme';

const auth = useAuthStore();
const { preference, cycleTheme } = useTheme();

const themeIcon = computed(() => {
    if (preference.value === 'light') return Sun;
    if (preference.value === 'dark') return Moon;
    return Monitor;
});

const previewTasks = [
    { title: 'VLSM Subnetting Lab Worksheet', subject: 'IT 304', color: '#B9382C', due: '2d overdue', risk: 'Overdue', tone: 'tone-danger', score: '120 pts' },
    { title: 'Finish Database ERD & Schema', subject: 'IT 301', color: '#176A58', due: 'Due tomorrow', risk: 'Critical', tone: 'tone-danger', score: '110 pts' },
    { title: 'Networking Midterm Quiz Prep', subject: 'IT 304', color: '#B9382C', due: 'In 2d', risk: 'Needs Attention', tone: 'tone-warn', score: '90 pts' },
    { title: 'REST API Authentication Module', subject: 'IT 307', color: '#2563EB', due: 'In 3d', risk: 'Needs Attention', tone: 'tone-warn', score: '60 pts' },
];

const previewBars = [
    { day: 'M', h: 55 },
    { day: 'T', h: 72 },
    { day: 'W', h: 38 },
    { day: 'T', h: 18 },
    { day: 'F', h: 48 },
    { day: 'S', h: 24 },
    { day: 'S', h: 12 },
];

const capabilities = [
    {
        title: 'Rule-based priority ranking',
        detail: 'Scores every active task using deadline urgency, difficulty, priority, and progress so you know what to tackle first without guessing.',
    },
    {
        title: 'Subject health & weak topics',
        detail: 'Flags slipping courses from overdue load, study hours, and self-reported reviewer confidence before exam week closes in.',
    },
    {
        title: 'Calm, distraction-free focus',
        detail: 'Run timestamp-accurate Pomodoro or stopwatch sessions tied directly to a task or reviewer, then review balanced weekly hours.',
    },
];
</script>

<template>
    <div class="min-h-dvh bg-transparent text-fg flex flex-col">
        <header class="sticky top-0 z-30 bg-sidebar/85 backdrop-blur-md border-b border-line @container/landing-header">
            <div class="page-width min-h-14 py-1 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                <BrandLogo class="landing-brand shrink-0" />
                <nav aria-label="Landing navigation" class="hidden @min-[44rem]/landing-header:flex items-center gap-6 text-sm text-fg-secondary">
                    <a href="#preview" class="hover:text-fg transition">Preview</a>
                    <a href="#how-it-works" class="hover:text-fg transition">How it works</a>
                </nav>
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        @click="cycleTheme"
                        class="p-2 rounded-lg border border-line bg-surface text-fg-secondary hover:text-fg hover:bg-subtle transition"
                        :aria-label="`Theme: ${preference} (click to switch)`"
                        :title="`Theme: ${preference}`"
                    >
                        <component :is="themeIcon" class="w-4 h-4" aria-hidden="true" />
                    </button>
                    <template v-if="auth.isAuthenticated">
                        <router-link to="/dashboard" class="btn-primary py-1.5!">
                            Open workspace
                            <ArrowRight class="w-4 h-4" aria-hidden="true" />
                        </router-link>
                    </template>
                    <template v-else>
                        <router-link to="/login" class="btn-ghost">Sign in</router-link>
                        <router-link to="/register" class="btn-primary py-1.5!">Get started</router-link>
                    </template>
                </div>
            </div>
        </header>

        <main class="flex-1 @container/landing">
            <!-- Botanical Academic Hero -->
            <section class="relative overflow-hidden border-b border-line">
                <BotanicalHorizon variant="hero" class="opacity-55" />
                <div class="relative z-10 page-width py-[clamp(2rem,6vi,5rem)] grid grid-cols-1 @min-[56rem]/landing:grid-cols-2 gap-[clamp(1.5rem,4vi,3rem)] items-center">
                    <div class="min-w-0 space-y-5">
                        <h1 class="font-display text-[clamp(1.875rem,1.25rem_+_2vi,3rem)] font-bold leading-[1.08] tracking-tight text-fg max-w-xl text-balance">
                            Plan smarter, study calmly, stay ahead of deadlines.
                        </h1>
                        <p class="text-[clamp(0.9375rem,0.89rem_+_0.22vi,1rem)] text-fg-secondary leading-relaxed reading-width">
                            StudyPilot brings subjects, adaptive scheduling, active recall flashcards, exam preparation, and weekly reflection into one calm academic workspace.
                        </p>
                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <router-link :to="auth.isAuthenticated ? '/dashboard' : '/register'" class="btn-primary px-5! py-2.5!">
                                {{ auth.isAuthenticated ? 'Go to Dashboard' : 'Create free account' }}
                                <ArrowRight class="w-4 h-4" aria-hidden="true" />
                            </router-link>
                            <router-link to="/login" class="btn-secondary px-4! py-2.5! bg-surface/90 backdrop-blur-sm">
                                Try isolated demo
                            </router-link>
                        </div>
                        <p class="text-xs text-fg-muted">
                            Transparent, rule-based academic analysis — every suggestion explains why it matters.
                        </p>
                    </div>

                    <!-- Authentic layered workspace preview -->
                    <div id="preview" class="min-w-0">
                        <div class="panel-glass overflow-hidden">
                            <div class="px-4 py-4 border-b border-line flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <div class="text-xs text-fg-muted">Sample workspace view</div>
                                    <div class="font-display text-xl font-bold text-fg mt-0.5">8 tasks left this week</div>
                                </div>
                                <div class="flex items-end gap-1.5 min-h-12" aria-hidden="true">
                                    <div v-for="(b, idx) in previewBars" :key="idx" class="flex flex-col items-center gap-1">
                                        <div
                                            class="w-3 rounded-t-[3px]"
                                            :style="{ height: `${b.h * 0.42}px`, backgroundColor: idx === 1 ? 'var(--brand-accent)' : 'var(--chart-bar)' }"
                                        />
                                    </div>
                                </div>
                            </div>

                            <ul class="divide-y divide-line">
                                <li
                                    v-for="task in previewTasks"
                                    :key="task.title"
                                    class="px-4 py-3 flex items-center justify-between gap-2"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="w-4 h-4 rounded-full border-[1.75px] shrink-0" :style="{ borderColor: task.color }" aria-hidden="true" />
                                        <div class="min-w-0">
                                            <div class="text-[13px] font-medium text-fg truncate">{{ task.title }}</div>
                                            <div class="text-[11px] text-fg-muted flex flex-wrap items-center gap-x-2 mt-0.5">
                                                <span class="font-mono">{{ task.subject }}</span>
                                                <span>{{ task.due }}</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <span class="hidden sm:inline-block rounded-md px-2 py-0.5 text-[10.5px] font-medium" :class="task.tone">
                                            {{ task.risk }}
                                        </span>
                                        <span class="font-mono text-[11px] font-medium text-fg-secondary w-14 text-right">{{ task.score }}</span>
                                        <Play class="w-3 h-3 text-fg-muted hidden sm:block" aria-hidden="true" />
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Capabilities (clean 3-column typographic layout, no boxy icons/cards) -->
            <section id="how-it-works" class="page-width py-[clamp(2.5rem,6vi,5rem)]">
                <div class="max-w-xl mb-10">
                    <h2 class="page-title text-fg">
                        Built to answer one question at a time.
                    </h2>
                    <p class="text-sm sm:text-[15px] text-fg-secondary mt-2 leading-relaxed">
                        See what’s due soon, how you spend your study time, and which topics need more practice.
                    </p>
                </div>

                <div class="fluid-grid [--grid-min:15rem] pt-6 border-t border-line">
                    <div v-for="cap in capabilities" :key="cap.title">
                        <h3 class="font-display font-semibold text-base text-fg">{{ cap.title }}</h3>
                        <p class="text-sm text-fg-secondary mt-2 leading-relaxed reading-width">{{ cap.detail }}</p>
                    </div>
                </div>

                <!-- Scoring transparency table -->
                <div class="mt-[clamp(2rem,5vi,3.5rem)] pt-8 border-t border-line grid grid-cols-1 @min-[54rem]/landing:grid-cols-12 gap-[var(--section-gap)] items-start">
                    <div class="@min-[54rem]/landing:col-span-5">
                        <h2 class="font-display text-xl sm:text-2xl font-bold text-fg">How StudyPilot suggests what to do first</h2>
                        <p class="text-sm text-fg-secondary mt-2 leading-relaxed">
                            Each task suggestion shows why it is ranked where it is. Scores run up to 130 points. Higher scores mean a task may need attention sooner.
                        </p>
                    </div>
                    <div class="@min-[54rem]/landing:col-span-7 panel min-w-0">
                        <table class="w-full text-sm">
                            <tbody class="divide-y divide-line">
                                <tr class="px-4">
                                    <td class="py-2.5 px-4 text-fg-secondary">Deadline urgency</td>
                                    <td class="py-2.5 px-4 text-right font-mono text-xs text-fg">+60 overdue · +50 today · +40 tomorrow · +30 ≤3d · +15 ≤7d</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 px-4 text-fg-secondary">Task priority</td>
                                    <td class="py-2.5 px-4 text-right font-mono text-xs text-fg">+20 High · +10 Medium</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 px-4 text-fg-secondary">Task difficulty</td>
                                    <td class="py-2.5 px-4 text-right font-mono text-xs text-fg">+20 Hard · +10 Moderate</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 px-4 text-fg-secondary">Progress remaining</td>
                                    <td class="py-2.5 px-4 text-right font-mono text-xs text-fg">+20 under 30% · +10 for 30–60%</td>
                                </tr>
                                <tr>
                                    <td class="py-2.5 px-4 text-fg-secondary">Subject difficulty</td>
                                    <td class="py-2.5 px-4 text-right font-mono text-xs text-fg">+10 Hard subject</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-line py-7">
            <div class="page-width flex flex-wrap items-center justify-between gap-4 text-xs text-fg-muted">
                <BrandLogo :size="26" />
                <div>StudyPilot · Laravel 13, Vue 3, Tailwind CSS v4, Chart.js & MySQL</div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
/* The mark leaves room for the two sign-in actions when the header gets narrow. */
@container landing-header (max-width: 23rem) {
    .landing-brand :deep(.brand-wordmark) {
        display: none;
    }
}
</style>
