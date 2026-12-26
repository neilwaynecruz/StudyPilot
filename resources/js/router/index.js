import { shallowRef } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const LandingPage = () => import('@/pages/LandingPage.vue');
const LoginPage = () => import('@/pages/LoginPage.vue');
const RegisterPage = () => import('@/pages/RegisterPage.vue');
const ForgotPasswordPage = () => import('@/pages/ForgotPasswordPage.vue');
const ResetPasswordPage = () => import('@/pages/ResetPasswordPage.vue');
const VerifyEmailPage = () => import('@/pages/VerifyEmailPage.vue');
const AppLayout = () => import('@/components/AppLayout.vue');
const DashboardPage = () => import('@/pages/DashboardPage.vue');
const SubjectsPage = () => import('@/pages/SubjectsPage.vue');
const SubjectDetailPage = () => import('@/pages/SubjectDetailPage.vue');
const TasksPage = () => import('@/pages/TasksPage.vue');
const TaskDetailPage = () => import('@/pages/TaskDetailPage.vue');
const ReviewersPage = () => import('@/pages/ReviewersPage.vue');
const FlashcardsPage = () => import('@/pages/FlashcardsPage.vue');
const FlashcardPracticePage = () => import('@/pages/FlashcardPracticePage.vue');
const ExamPrepPage = () => import('@/pages/ExamPrepPage.vue');
const StudySessionsPage = () => import('@/pages/StudySessionsPage.vue');
const StudyPlanPage = () => import('@/pages/StudyPlanPage.vue');
const RecoveryAssistantPage = () => import('@/pages/RecoveryAssistantPage.vue');
const ScenarioSimulatorPage = () => import('@/pages/ScenarioSimulatorPage.vue');
const TimelinePage = () => import('@/pages/TimelinePage.vue');
const AnalyticsPage = () => import('@/pages/AnalyticsPage.vue');
const LearningIntelligencePage = () => import('@/pages/LearningIntelligencePage.vue');
const MilestonesPage = () => import('@/pages/MilestonesPage.vue');
const WeeklyReviewPage = () => import('@/pages/WeeklyReviewPage.vue');
const FocusModePage = () => import('@/pages/FocusModePage.vue');
const SettingsPage = () => import('@/pages/SettingsPage.vue');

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
const chunkLoadError = /failed to fetch dynamically imported module|importing a module script failed|error loading dynamically imported module|unable to preload css/i;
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
