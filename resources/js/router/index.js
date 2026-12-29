import { shallowRef } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const chunkLoadError = /failed to fetch dynamically imported module|importing a module script failed|error loading dynamically imported module|unable to preload css/i;
const chunkRetryDelays = [500, 1500];
const onlineWaitTimeout = 10000;

function waitForRetry(delay) {
    return new Promise((resolve) => {
        if (navigator.onLine) {
            setTimeout(resolve, delay);
            return;
        }
        const done = () => {
            clearTimeout(timer);
            window.removeEventListener('online', done);
            resolve();
        };
        const timer = setTimeout(done, onlineWaitTimeout);
        window.addEventListener('online', done);
    });
}

function lazyRoute(loader) {
    return async () => {
        for (let attempt = 0; ; attempt++) {
            try {
                return await loader();
            } catch (err) {
                if (attempt >= chunkRetryDelays.length || !chunkLoadError.test(err?.message ?? '')) {
                    throw err;
                }
                await waitForRetry(chunkRetryDelays[attempt]);
            }
        }
    };
}

const LandingPage = lazyRoute(() => import('@/pages/LandingPage.vue'));
const LoginPage = lazyRoute(() => import('@/pages/LoginPage.vue'));
const RegisterPage = lazyRoute(() => import('@/pages/RegisterPage.vue'));
const ForgotPasswordPage = lazyRoute(() => import('@/pages/ForgotPasswordPage.vue'));
const ResetPasswordPage = lazyRoute(() => import('@/pages/ResetPasswordPage.vue'));
const VerifyEmailPage = lazyRoute(() => import('@/pages/VerifyEmailPage.vue'));
const AppLayout = lazyRoute(() => import('@/components/AppLayout.vue'));
const DashboardPage = lazyRoute(() => import('@/pages/DashboardPage.vue'));
const SubjectsPage = lazyRoute(() => import('@/pages/SubjectsPage.vue'));
const SubjectDetailPage = lazyRoute(() => import('@/pages/SubjectDetailPage.vue'));
const TasksPage = lazyRoute(() => import('@/pages/TasksPage.vue'));
const TaskDetailPage = lazyRoute(() => import('@/pages/TaskDetailPage.vue'));
const ReviewersPage = lazyRoute(() => import('@/pages/ReviewersPage.vue'));
const FlashcardsPage = lazyRoute(() => import('@/pages/FlashcardsPage.vue'));
const FlashcardPracticePage = lazyRoute(() => import('@/pages/FlashcardPracticePage.vue'));
const ExamPrepPage = lazyRoute(() => import('@/pages/ExamPrepPage.vue'));
const StudySessionsPage = lazyRoute(() => import('@/pages/StudySessionsPage.vue'));
const StudyPlanPage = lazyRoute(() => import('@/pages/StudyPlanPage.vue'));
const RecoveryAssistantPage = lazyRoute(() => import('@/pages/RecoveryAssistantPage.vue'));
const ScenarioSimulatorPage = lazyRoute(() => import('@/pages/ScenarioSimulatorPage.vue'));
const TimelinePage = lazyRoute(() => import('@/pages/TimelinePage.vue'));
const AnalyticsPage = lazyRoute(() => import('@/pages/AnalyticsPage.vue'));
const LearningIntelligencePage = lazyRoute(() => import('@/pages/LearningIntelligencePage.vue'));
const MilestonesPage = lazyRoute(() => import('@/pages/MilestonesPage.vue'));
const WeeklyReviewPage = lazyRoute(() => import('@/pages/WeeklyReviewPage.vue'));
const FocusModePage = lazyRoute(() => import('@/pages/FocusModePage.vue'));
const SettingsPage = lazyRoute(() => import('@/pages/SettingsPage.vue'));

const routes = [
    { path: '/', name: 'landing', component: LandingPage, meta: { public: true } },
    { path: '/login', name: 'login', component: LoginPage, meta: { guestOnly: true } },
    { path: '/register', name: 'register', component: RegisterPage, meta: { guestOnly: true } },
    { path: '/forgot-password', name: 'forgot-password', component: ForgotPasswordPage, meta: { public: true } },
    { path: '/reset-password', name: 'reset-password', component: ResetPasswordPage, meta: { public: true } },
    { path: '/verify-email', name: 'verify-email', component: VerifyEmailPage, meta: { public: true } },
    {
        path: '/',
        component: AppLayout,
        meta: { requiresAuth: true },
        children: [
            { path: 'dashboard', name: 'dashboard', component: DashboardPage },
            { path: 'subjects', name: 'subjects', component: SubjectsPage },
            { path: 'subjects/:id', name: 'subject-detail', component: SubjectDetailPage },
            { path: 'tasks', name: 'tasks', component: TasksPage },
            { path: 'tasks/:id', name: 'task-detail', component: TaskDetailPage },
            { path: 'reviewers', name: 'reviewers', component: ReviewersPage },
            { path: 'flashcards', name: 'flashcards', component: FlashcardsPage },
            { path: 'flashcards/practice', name: 'flashcards-practice', component: FlashcardPracticePage },
            { path: 'exam-prep', name: 'exam-prep', component: ExamPrepPage },
            { path: 'study-sessions', name: 'study-sessions', component: StudySessionsPage },
            { path: 'study-plan', name: 'study-plan', component: StudyPlanPage },
            { path: 'recovery', name: 'recovery', component: RecoveryAssistantPage },
            { path: 'scenarios', name: 'scenarios', component: ScenarioSimulatorPage },
            { path: 'timeline', name: 'timeline', component: TimelinePage },
            { path: 'analytics', name: 'analytics', component: AnalyticsPage },
            { path: 'learning-intelligence', name: 'learning-intelligence', component: LearningIntelligencePage },
            { path: 'milestones', name: 'milestones', component: MilestonesPage },
            { path: 'weekly-review', name: 'weekly-review', component: WeeklyReviewPage },
            { path: 'focus', name: 'focus', component: FocusModePage },
            { path: 'settings', name: 'settings', component: SettingsPage },
        ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior(to, from, saved) {
        if (saved) return saved;
        if (to.hash) return { el: to.hash };
        return { top: 0 };
    },
});

export const navigationLoading = shallowRef(false);
export const navigationError = shallowRef('');
const chunkReloadKey = 'sp_chunk_reload';
let pendingRoute;
let showProgress;

function finishNavigation(to) {
    if (to !== pendingRoute) return;
    clearTimeout(showProgress);
    navigationLoading.value = false;
    pendingRoute = undefined;
}

router.beforeEach(async (to) => {
    pendingRoute = to;
    navigationError.value = '';
    clearTimeout(showProgress);
    if (!navigationLoading.value) {
        showProgress = setTimeout(() => { navigationLoading.value = true; }, 160);
    }
    const auth = useAuthStore();
    if (!auth.initialized && auth.token) {
        await auth.fetchUser();
    } else if (!auth.initialized) {
        auth.initialized = true;
    }

    if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }

    if (to.meta.guestOnly && auth.isAuthenticated) {
        return { name: 'dashboard' };
    }

    return true;
});

router.onError((err, to) => {
    if (to !== pendingRoute) return;
    finishNavigation(to);
    // Only retry app paths, even when a malformed link triggered the failed import.
    if (!/^\/(?![\\/])/.test(to.fullPath)) {
        navigationError.value = '/';
        return;
    }
    if (navigator.onLine && chunkLoadError.test(err?.message ?? '')) {
        try {
            if (!sessionStorage.getItem(chunkReloadKey)) {
                sessionStorage.setItem(chunkReloadKey, '1');
                window.location.assign(to.fullPath);
                return;
            }
        } catch {
            // A reload is only safe when the attempt can be remembered.
        }
    }
    if (!navigator.onLine && chunkLoadError.test(err?.message ?? '')) {
        window.addEventListener('online', () => {
            if (navigationError.value === to.fullPath) {
                router.push(to.fullPath);
            }
        }, { once: true });
    }
    navigationError.value = to.fullPath;
});

router.afterEach((to, from, failure) => {
    finishNavigation(to);
    if (!failure) {
        try {
            sessionStorage.removeItem(chunkReloadKey);
        } catch {
            // Navigation also works with browser storage disabled.
        }
    }
});

export default router;
