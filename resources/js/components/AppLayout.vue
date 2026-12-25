<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    LayoutDashboard,
    BookOpen,
    CheckSquare,
    FileText,
    Layers,
    GraduationCap,
    Clock,
    ListOrdered,
    LifeBuoy,
    SlidersHorizontal,
    ClipboardCheck,
    CalendarDays,
    BarChart3,
    Compass,
    Timer,
    Settings,
    Bell,
    LogOut,
    Menu,
    X,
    CheckCheck,
    AlertTriangle,
    Trophy,
    CalendarClock,
    Lightbulb,
    Sun,
    Moon,
    Monitor,
} from 'lucide-vue-next';
import BrandLogo from './BrandLogo.vue';
import MilestoneBadge from './MilestoneBadge.vue';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import { formatTimeAgo } from '@/lib/format';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const app = useAppStore();
const { preference, cycleTheme } = useTheme();

const notifOpen = ref(false);
const notifRef = ref(null);

const themeIcon = computed(() => {
    if (preference.value === 'light') return Sun;
    if (preference.value === 'dark') return Moon;
    return Monitor;
});

const themeLabel = computed(() => {
    if (preference.value === 'light') return 'Theme: Light (click to switch)';
    if (preference.value === 'dark') return 'Theme: Dark (click to switch)';
    return 'Theme: System (click to switch)';
});

const navGroups = [
    {
        label: 'Overview',
        items: [
            { name: 'Dashboard', to: '/dashboard', icon: LayoutDashboard },
            { name: 'Milestones', to: '/milestones', icon: Trophy },
        ],
    },
    {
        label: 'Academic',
        items: [
            { name: 'Subjects', to: '/subjects', icon: BookOpen },
            { name: 'Tasks', to: '/tasks', icon: CheckSquare },
            { name: 'Calendar', to: '/timeline', icon: CalendarDays },
        ],
    },
    {
        label: 'Study',
        items: [
            { name: 'Reviewers', to: '/reviewers', icon: FileText },
            { name: 'Flashcards', to: '/flashcards', icon: Layers },
            { name: 'Study Sessions', to: '/study-sessions', icon: Clock },
            { name: 'Focus Mode', to: '/focus', icon: Timer },
        ],
    },
    {
        label: 'Planning',
        items: [
            { name: 'Study Plan', to: '/study-plan', icon: ListOrdered },
            { name: 'Recovery', to: '/recovery', icon: LifeBuoy },
            { name: 'Exam Prep', to: '/exam-prep', icon: GraduationCap },
            { name: 'What if?', to: '/scenarios', icon: SlidersHorizontal },
        ],
    },
    {
        label: 'Insights',
        items: [
            { name: 'Learning Intelligence', to: '/learning-intelligence', icon: Compass },
            { name: 'Analytics', to: '/analytics', icon: BarChart3 },
            { name: 'Weekly Review', to: '/weekly-review', icon: ClipboardCheck },
        ],
    },
    {
        label: 'Account',
        items: [
            { name: 'Settings', to: '/settings', icon: Settings },
        ],
    },
];

function isActive(path) {
    return route.path === path || route.path.startsWith(path + '/');
}

function notifIcon(type) {
    switch (type) {
        case 'overdue_warning':
        case 'subject_risk':
            return AlertTriangle;
        case 'deadline_reminder':
            return CalendarClock;
        case 'achievement':
            return Trophy;
        default:
            return Lightbulb;
    }
}

function notifTone(type) {
    switch (type) {
        case 'overdue_warning':
        case 'subject_risk':
            return 'tone-danger';
        case 'deadline_reminder':
            return 'tone-warn';
        case 'achievement':
            return 'tone-safe';
        default:
            return 'tone-neutral';
    }
}

async function handleNotifClick(notif) {
    if (!notif.is_read) {
        await app.markNotificationRead(notif.id);
    }
    notifOpen.value = false;
    if (notif.action_url) {
        router.push(notif.action_url);
    }
}

async function handleLogout() {
    await auth.logout();
    app.toast('Signed out.');
    router.push('/login');
}

function handleClickOutside(event) {
    if (notifOpen.value && notifRef.value && !notifRef.value.contains(event.target)) {
        notifOpen.value = false;
    }
}

function handleKeydown(event) {
    if (event.key === 'Escape') {
        notifOpen.value = false;
        app.sidebarOpen = false;
    }
}

onMounted(() => {
    if (route.name !== 'dashboard' && !app.notificationsLoaded) {
        app.fetchNotifications().catch(() => {});
    }
    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div class="min-h-screen flex bg-transparent text-fg">
        <a href="#main-content" class="skip-link">Skip to content</a>
        <aside
            v-if="app.celebration && !['focus', 'flashcards-practice'].includes(route.name)"
            class="milestone-celebration fixed bottom-4 inset-x-4 sm:left-auto z-[65] sm:w-96 panel p-4 shadow-lg"
            aria-label="Milestone celebration"
        >
            <div class="flex gap-3">
                <MilestoneBadge :item="app.celebration[0]" />
                <div class="min-w-0 flex-1" role="status">
                    <p class="text-xs font-semibold text-accent">
                        {{ app.celebration.length === 1 ? 'Milestone unlocked' : app.celebration.length + ' milestones unlocked' }}
                    </p>
                    <p class="text-sm font-bold">{{ app.celebration[0].title }}</p>
                    <p class="text-xs text-fg-secondary">{{ app.celebration[0].description }}</p>
                </div>
                <button type="button" class="self-start rounded-md p-2" aria-label="Dismiss milestone celebration" @click="app.celebration = null">
                    <X class="size-4" aria-hidden="true" />
                </button>
            </div>
            <router-link to="/milestones" class="ml-12 mt-2 inline-block text-sm font-medium text-accent hover:underline" @click="app.celebration = null">
                View milestones
            </router-link>
        </aside>

        <!-- Mobile backdrop -->
        <Transition
            enter-active-class="transition-opacity duration-150"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-120"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="app.sidebarOpen"
                class="fixed inset-0 z-40 bg-overlay backdrop-blur-[2px] lg:hidden"
                @click="app.sidebarOpen = false"
            />
        </Transition>

        <!-- Sidebar (always visible on lg+, clean overlay drawer on mobile) -->
        <aside
            class="fixed lg:sticky top-0 left-0 z-50 h-screen w-62 bg-sidebar backdrop-blur-md border-r border-line flex-col shrink-0 lg:flex"
            :class="app.sidebarOpen ? 'flex' : 'hidden lg:flex'"
        >
            <div class="h-14 px-4 flex items-center justify-between border-b border-line">
                <router-link to="/dashboard" @click="app.sidebarOpen = false" class="rounded-sm">
                    <BrandLogo :size="26" />
                </router-link>
                <button
                    type="button"
                    class="lg:hidden p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle"
                    @click="app.sidebarOpen = false"
                    aria-label="Close navigation menu"
                >
                    <X class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>

            <nav aria-label="Main navigation" class="flex-1 overflow-y-auto px-2.5 py-4 space-y-5">
                <div v-for="group in navGroups" :key="group.label">
                    <div class="px-2.5 mb-1 text-[11px] font-medium text-fg-muted">
                        {{ group.label }}
                    </div>
                    <ul class="space-y-0.5">
                        <li v-for="item in group.items" :key="item.to">
                            <router-link
                                :to="item.to"
                                :aria-current="isActive(item.to) ? 'page' : undefined"
                                @click="app.sidebarOpen = false"
                                class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13.5px] transition-all"
                                :class="isActive(item.to)
                                    ? 'bg-surface text-accent font-semibold shadow-xs border border-line'
                                    : 'text-fg-secondary hover:bg-surface/65 hover:text-fg font-medium border border-transparent'"
                            >
                                <component
                                    :is="item.icon"
                                    class="w-[17px] h-[17px] shrink-0"
                                    :class="isActive(item.to) ? 'text-accent' : 'text-fg-muted'"
                                    aria-hidden="true"
                                />
                                <span>{{ item.name }}</span>
                            </router-link>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Account strip -->
            <div class="p-3 border-t border-line">
                <div class="flex items-center gap-2.5 p-1.5 rounded-lg">
                    <router-link to="/settings" @click="app.sidebarOpen = false" class="flex items-center gap-2.5 min-w-0 flex-1 rounded-lg hover:opacity-90 transition">
                        <img
                            v-if="auth.user?.avatar_url"
                            :src="auth.user.avatar_url"
                            :alt="`${auth.user?.name || 'Student'} profile photo`"
                            class="w-8 h-8 rounded-full object-cover ring-1 ring-line shrink-0 bg-subtle"
                        />
                        <div
                            v-else
                            class="w-8 h-8 rounded-full bg-fg text-canvas font-display font-semibold text-[11px] flex items-center justify-center shrink-0"
                        >
                            {{ auth.initials }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-[13px] font-semibold text-fg truncate leading-tight">{{ auth.user?.name }}</div>
                            <div class="text-[11px] text-fg-muted truncate leading-tight mt-0.5">{{ auth.user?.semester || 'Student' }}</div>
                        </div>
                    </router-link>
                    <button
                        type="button"
                        @click="handleLogout"
                        class="p-1.5 rounded-lg text-fg-muted hover:text-red-500 hover:bg-subtle transition"
                        title="Sign out"
                        aria-label="Sign out"
                    >
                        <LogOut class="w-4 h-4" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </aside>

        <!-- Content column -->
        <div class="flex-1 min-w-0 flex flex-col">
            <header class="sticky top-0 z-30 h-14 bg-sidebar/80 backdrop-blur-md border-b border-line px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <button
                        type="button"
                        class="lg:hidden p-2 rounded-lg border border-line bg-surface text-fg"
                        @click="app.sidebarOpen = true"
                        aria-label="Open navigation menu"
                    >
                        <Menu class="w-4 h-4" aria-hidden="true" />
                    </button>
                    <span class="hidden sm:inline-block text-xs text-fg-muted truncate">
                        {{ auth.user?.semester || 'Current semester' }}
                    </span>
                </div>

                <div class="flex items-center gap-1.5">
                    <router-link
                        to="/focus"
                        class="hidden sm:inline-flex items-center gap-1.5 rounded-lg border border-line bg-surface hover:bg-subtle px-2.5 py-1.5 text-xs font-medium text-fg transition"
                    >
                        <Timer class="w-3.5 h-3.5 text-accent" aria-hidden="true" />
                        Focus
                    </router-link>

                    <!-- Theme switcher -->
                    <button
                        type="button"
                        @click="cycleTheme"
                        class="p-2 rounded-lg border border-line bg-surface text-fg-secondary hover:text-fg hover:bg-subtle transition"
                        :title="themeLabel"
                        :aria-label="themeLabel"
                    >
                        <component :is="themeIcon" class="w-4 h-4" aria-hidden="true" />
                    </button>

                    <!-- Notifications -->
                    <div ref="notifRef" class="relative">
                        <button
                            type="button"
                            @click="notifOpen = !notifOpen; if (notifOpen) app.fetchNotifications()"
                            class="relative p-2 rounded-lg border border-line bg-surface text-fg-secondary hover:text-fg hover:bg-subtle transition"
                            :aria-expanded="notifOpen"
                            aria-label="Notifications"
                        >
                            <Bell class="w-4 h-4" aria-hidden="true" />
                            <span
                                v-if="app.unreadCount > 0"
                                class="absolute -top-1 -right-1 min-w-[17px] h-[17px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center ring-2 ring-canvas"
                            >
                                {{ app.unreadCount > 9 ? '9+' : app.unreadCount }}
                            </span>
                        </button>

                        <Transition
                            enter-active-class="transition duration-120 ease-out"
                            enter-from-class="opacity-0 translate-y-1"
                            enter-to-class="opacity-100 translate-y-0"
                            leave-active-class="transition duration-100 ease-in"
                            leave-from-class="opacity-100"
                            leave-to-class="opacity-0"
                        >
                            <div
                                v-if="notifOpen"
                                class="absolute right-0 mt-2 w-85 max-w-[90vw] rounded-[12px] bg-surface border border-line overflow-hidden z-50"
                                style="box-shadow: var(--shadow-dialog)"
                            >
                                <div class="px-4 py-3 border-b border-line flex items-center justify-between">
                                    <div>
                                        <div class="font-display font-semibold text-sm text-fg">Notifications</div>
                                        <div class="text-[11px] text-fg-muted">{{ app.unreadCount }} unread</div>
                                    </div>
                                    <button
                                        v-if="app.unreadCount > 0"
                                        type="button"
                                        @click="app.markAllNotificationsRead()"
                                        class="inline-flex items-center gap-1 text-[11px] font-semibold text-accent hover:underline"
                                    >
                                        <CheckCheck class="w-3.5 h-3.5" aria-hidden="true" />
                                        Mark all read
                                    </button>
                                </div>
                                <div class="max-h-96 overflow-y-auto divide-y divide-line">
                                    <div v-if="app.notifications.length === 0" class="px-4 py-10 text-center text-xs text-fg-muted">
                                        No alerts right now.
                                    </div>
                                    <button
                                        v-for="n in app.notifications"
                                        :key="n.id"
                                        type="button"
                                        @click="handleNotifClick(n)"
                                        class="w-full text-left px-4 py-3 hover:bg-subtle/60 transition flex items-start gap-3"
                                        :class="{ 'bg-accent-soft/45': !n.is_read }"
                                    >
                                        <div class="w-7 h-7 rounded-md flex items-center justify-center shrink-0 mt-0.5" :class="notifTone(n.type)">
                                            <component :is="notifIcon(n.type)" class="w-3.5 h-3.5" aria-hidden="true" />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="text-xs font-semibold text-fg leading-snug">{{ n.title }}</div>
                                                <span v-if="!n.is_read" class="w-1.5 h-1.5 rounded-full bg-accent shrink-0 mt-1.5" aria-label="Unread" />
                                            </div>
                                            <p class="text-[11px] text-fg-secondary mt-0.5 leading-relaxed">{{ n.message }}</p>
                                            <span class="text-[10px] text-fg-muted mt-1 block">{{ formatTimeAgo(n.created_at) }}</span>
                                        </div>
                                    </button>
                                </div>
                            </div>
                        </Transition>
                    </div>
                </div>
            </header>

            <main id="main-content" class="flex-1 w-full min-w-0 mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-7" :class="route.name === 'settings' ? '' : 'max-w-320'">
                <router-view />
            </main>
        </div>
    </div>
</template>
