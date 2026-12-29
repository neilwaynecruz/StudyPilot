<script setup>
import { computed, ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { Save, KeyRound, Sun, Moon, Monitor, Plus, Trash2, Download, MailCheck, Mail, Camera } from 'lucide-vue-next';
import AvatarEditorModal from '@/components/AvatarEditorModal.vue';
import TwoFactorSection from '@/components/TwoFactorSection.vue';
import api, { extractErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { formatClockRange, formatDate, formatMinutes, todayIso } from '@/lib/format';

const auth = useAuthStore();
const app = useAppStore();
const router = useRouter();
const { preference, setTheme, reducedMotion, setReducedMotion } = useTheme();
const engagementOptions = [
    { key: 'milestone_celebrations', label: 'Milestone celebrations', detail: 'Show a short message when you earn a milestone.' },
    { key: 'study_reminders', label: 'Study reminders', detail: 'Show reminders for flashcards and topics that need practice.' },
    { key: 'weekly_progress_summaries', label: 'Weekly progress reminders', detail: 'Show a notification when there are completed tasks to review.' },
];

const progressSaving = ref(false);
async function saveEngagement(values) {
    if (progressSaving.value) return;
    progressSaving.value = true;
    try {
        await auth.updateEngagement(values);
    } catch {
        app.toast('We couldn’t save that preference. Try again.', 'error');
    } finally {
        progressSaving.value = false;
    }
}

const exporting = ref(false);
const deletePassword = ref('');
const deletingAccount = ref(false);
const deleteError = ref('');

async function exportAccountData() {
    exporting.value = true;
    try {
        const { data } = await api.get('/account/export');
        const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'studypilot-export.json';
        a.click();
        URL.revokeObjectURL(url);
        app.toast('Data export downloaded.');
    } catch {
        app.toast('Could not export account data.', 'error');
    } finally {
        exporting.value = false;
    }
}

async function deleteAccount() {
    deleteError.value = '';
    deletingAccount.value = true;
    try {
        await api.delete('/account', { data: { current_password: deletePassword.value } });
        auth.clearSession();
        app.toast('Account deleted.');
        router.push('/');
    } catch (e) {
        deleteError.value = extractErrorMessage(e, 'Could not delete account.');
    } finally {
        deletingAccount.value = false;
    }
}

const profile = ref({
    name: '',
    email: '',
    program: '',
    semester: '',
    weekly_study_goal_hours: 15,
});
const profileSaving = ref(false);
const emailPassword = ref('');
const changingEmail = computed(() => profile.value.email?.trim().toLowerCase() !== auth.user?.email?.toLowerCase());
const sessions = ref([]);
const sessionBusy = ref(false);
const sessionError = ref('');
const sessionTime = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short', hour12: true });

function keepCurrentSession() {
    sessions.value = sessions.value.filter(session => session.current);
}

async function loadSessions() {
    if (sessionBusy.value) return;
    sessionBusy.value = true;
    sessionError.value = '';
    try {
        const { data } = await api.get('/account/sessions');
        sessions.value = data.sessions;
    } catch (error) {
        sessionError.value = extractErrorMessage(error, 'Could not load your sessions.');
    } finally {
        sessionBusy.value = false;
    }
}

async function signOutSession(id) {
    if (sessionBusy.value) return;
    sessionBusy.value = true;
    sessionError.value = '';
    try {
        await api.delete(`/account/sessions/${id}`);
        sessions.value = sessions.value.filter(session => session.id !== id);
        app.toast('Session signed out.');
    } catch (error) {
        sessionError.value = extractErrorMessage(error, 'Could not confirm sign-out. Refresh the list to check.');
    } finally {
        sessionBusy.value = false;
    }
}
const profileError = ref('');
const resendingVerify = ref(false);
const avatarModalOpen = ref(false);
const removingAvatar = ref(false);

async function removeAvatar() {
    if (removingAvatar.value) return;
    removingAvatar.value = true;
    try {
        const { data } = await api.delete('/profile/avatar');
        auth.setUser(data.user);
        app.toast(data.message || 'Profile photo removed.');
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not remove profile photo.'), 'error');
    } finally {
        removingAvatar.value = false;
    }
}

async function resendVerification() {
    if (resendingVerify.value) return;
    resendingVerify.value = true;
    try {
        const { data } = await api.post('/email/verification-notification');
        app.toast(data.message || 'Verification link sent. Check your inbox.');
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not send verification email right now.'), 'error');
    } finally {
        resendingVerify.value = false;
    }
}

const pwd = ref({ current_password: '', password: '', password_confirmation: '' });
const pwdSaving = ref(false);
const pwdError = ref('');

// Availability & preferences
const windows = ref([]);
const exceptions = ref([]);
const weeklyGross = ref(0);
const prefs = ref({
    min_block_minutes: 20,
    preferred_block_minutes: 45,
    max_block_minutes: 90,
    break_minutes: 10,
    max_daily_study_minutes: 240,
    flexibility_reserve_percent: 15,
    daily_new_cards_limit: 20,
    daily_review_limit: 60,
    estimated_minutes_per_card: 1,
});
const prefsSaving = ref(false);
const availError = ref('');

const newWin = ref({ day_of_week: 1, start_time: '19:00', end_time: '21:00' });
const newEx = ref({ exception_date: todayIso(), start_time: '19:00', end_time: '21:00', exception_type: 'unavailable', description: '' });

const dayNames = [
    { value: 1, label: 'Monday' },
    { value: 2, label: 'Tuesday' },
    { value: 3, label: 'Wednesday' },
    { value: 4, label: 'Thursday' },
    { value: 5, label: 'Friday' },
    { value: 6, label: 'Saturday' },
    { value: 7, label: 'Sunday' },
];

const themeOptions = [
    { id: 'light', label: 'Light', desc: 'Warm linen paper for daytime study', icon: Sun },
    { id: 'dark', label: 'Dark', desc: 'Low-glare charcoal for late nights', icon: Moon },
    { id: 'system', label: 'System', desc: 'Match your device preference', icon: Monitor },
];

async function fetchAvailability() {
    try {
        const { data } = await api.get('/availability');
        windows.value = data.windows;
        exceptions.value = data.exceptions;
        weeklyGross.value = data.weekly_gross_minutes;
        prefs.value = data.preferences;
    } catch {
        // silent
    }
}

async function addWindow() {
    availError.value = '';
    try {
        await api.post('/availability', newWin.value);
        app.invalidateCache();
        app.toast('Availability window added.');
        await fetchAvailability();
    } catch (e) {
        availError.value = extractErrorMessage(e, 'Could not add window.');
    }
}

async function removeWindow(id) {
    try {
        await api.delete(`/availability/${id}`);
        app.invalidateCache();
        await fetchAvailability();
    } catch {
        app.toast('Could not remove window.', 'error');
    }
}

async function addException() {
    availError.value = '';
    try {
        await api.post('/availability/exceptions', newEx.value);
        newEx.value.description = '';
        app.invalidateCache();
        app.toast('Schedule change saved.');
        await fetchAvailability();
    } catch (e) {
        availError.value = extractErrorMessage(e, 'Couldn’t save the schedule change.');
    }
}

async function removeException(id) {
    try {
        await api.delete(`/availability/exceptions/${id}`);
        app.invalidateCache();
        await fetchAvailability();
    } catch {
        app.toast('Couldn’t remove the schedule change.', 'error');
    }
}

async function savePreferences() {
    prefsSaving.value = true;
    availError.value = '';
    try {
        await api.put('/study-preferences', prefs.value);
        app.invalidateCache();
        app.toast('Study preferences saved.');
    } catch (e) {
        availError.value = extractErrorMessage(e, 'Could not save preferences.');
    } finally {
        prefsSaving.value = false;
    }
}

async function saveProfile() {
    profileSaving.value = true;
    profileError.value = '';
    try {
        const emailChanged = changingEmail.value;
        const res = await auth.updateProfile(emailChanged
            ? { ...profile.value, current_password: emailPassword.value }
            : profile.value);
        emailPassword.value = '';
        if (emailChanged) keepCurrentSession();
        syncProfileForm(true);
        app.invalidateCache();
        app.toast(res?.message || 'Profile saved.');
    } catch (e) {
        profileError.value = extractErrorMessage(e, 'Could not update profile.');
    } finally {
        profileSaving.value = false;
    }
}

async function savePassword() {
    pwdSaving.value = true;
    pwdError.value = '';
    try {
        await api.put('/password', pwd.value);
        pwd.value = { current_password: '', password: '', password_confirmation: '' };
        keepCurrentSession();
        app.toast('Password updated.');
    } catch (e) {
        pwdError.value = extractErrorMessage(e, 'Could not update password.');
    } finally {
        pwdSaving.value = false;
    }
}

const lastSyncedProfile = ref(null);

onMounted(async () => {
    if (auth.user && !auth.user.is_email_verified) {
        await auth.fetchUser();
    }
    syncProfileForm(true);
    fetchAvailability();
});

function syncProfileForm(forceAll = false) {
    if (!auth.user) return;
    const next = {
        name: auth.user.name || '',
        email: auth.user.email || '',
        program: auth.user.program || '',
        semester: auth.user.semester || '1st Semester 2026-2027',
        weekly_study_goal_hours: auth.user.weekly_study_goal_hours || 15,
    };
    const prev = lastSyncedProfile.value;
    if (forceAll || !prev) {
        profile.value = { ...next };
    } else {
        // Only update fields the user has not edited locally since the last sync
        for (const key of Object.keys(next)) {
            if (profile.value[key] === prev[key]) {
                profile.value[key] = next[key];
            }
        }
    }
    lastSyncedProfile.value = { ...next };
}

useSyncRefresh(['account'], () => {
    syncProfileForm(false);
});
useSyncRefresh(['planner'], fetchAvailability);
</script>

<template>
    <div class="grid min-w-0 grid-cols-1 gap-5 @min-[55rem]/workspace:grid-cols-12">
        <div class="@min-[55rem]/workspace:col-span-12">
            <h1 class="page-title text-fg">Settings</h1>
            <p class="text-sm text-fg-secondary mt-0.5">Manage how StudyPilot looks, when you can study, and your account.</p>
            <p class="mt-2 text-xs text-fg-secondary"><span class="required-mark" aria-hidden="true">*</span> Required field</p>
        </div>

        <!-- Appearance -->
        <section class="panel min-w-0 p-4 sm:p-6 @min-[55rem]/workspace:col-span-7">
            <h2 class="font-display text-base font-semibold text-fg">Appearance</h2>
            <p class="text-xs text-fg-muted mt-0.5 mb-4">Choose how StudyPilot looks across every page and chart.</p>
            <div class="fluid-grid [--grid-min:9rem]" role="radiogroup" aria-label="Theme preference">
                <button
                    v-for="opt in themeOptions"
                    :key="opt.id"
                    type="button"
                    role="radio"
                    :aria-checked="preference === opt.id"
                    @click="setTheme(opt.id)"
                    class="rounded-[10px] border p-3.5 text-left transition flex flex-col gap-2"
                    :class="preference === opt.id ? 'border-accent bg-accent-soft/50' : 'border-line bg-canvas hover:border-line-strong'"
                >
                    <component :is="opt.icon" class="w-4 h-4" :class="preference === opt.id ? 'text-accent' : 'text-fg-muted'" aria-hidden="true" />
                    <div>
                        <div class="text-sm font-semibold text-fg">{{ opt.label }}</div>
                        <div class="text-[11px] text-fg-muted mt-0.5">{{ opt.desc }}</div>
                    </div>
                </button>
            </div>
        </section>

        <!-- Study Availability & Planner Preferences -->
        <section class="panel min-w-0 p-4 sm:p-6 @min-[55rem]/workspace:col-span-5">
            <h2 class="font-display text-base font-semibold">Progress and feedback</h2>
            <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-3">
                    <label v-for="option in engagementOptions" :key="option.key" class="flex items-start gap-2 text-sm">
                        <input type="checkbox" class="mt-1 accent-accent"
                            :checked="auth.user?.[option.key] !== false"
                            :disabled="progressSaving"
                            @change="saveEngagement({ [option.key]: $event.target.checked }); $event.target.checked = auth.user?.[option.key] !== false"
                        />
                        <span><strong>{{ option.label }}</strong><span class="block text-xs text-fg-secondary">{{ option.detail }}</span></span>
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" class="mt-1 accent-accent" :checked="reducedMotion" @change="setReducedMotion($event.target.checked)" />
                        <span><strong>Reduce motion</strong><span class="block text-xs text-fg-secondary">Limit movement on this device. StudyPilot also follows your system setting.</span></span>
                    </label>
                </div>
                <button v-if="auth.user?.onboarding_dismissed" type="button" class="btn-secondary" :disabled="progressSaving" @click="saveEngagement({ onboarding_dismissed: false })">
                    Show setup checklist again
                </button>
            </div>
        </section>

        <section id="availability" class="panel @container/availability min-w-0 space-y-6 scroll-mt-20 p-4 sm:p-6 @min-[55rem]/workspace:col-span-12">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 class="font-display text-base font-semibold text-fg">Study hours and planning</h2>
                    <p class="text-xs text-fg-muted mt-0.5">Choose when you can study and how long you’d like each session to be.</p>
                </div>
                <span class="font-mono text-xs font-semibold text-fg bg-subtle px-2.5 py-1 rounded-md">
                    Weekly study time {{ formatMinutes(weeklyGross) }}
                </span>
            </div>

            <div v-if="availError" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ availError }}</div>

            <div class="grid gap-[var(--section-gap)] @min-[48rem]/availability:grid-cols-2">
                <!-- Weekly study hours -->
                <div class="@container/interval space-y-3">
                    <h3 class="text-xs font-semibold text-fg">Usual weekly hours</h3>
                    <form @submit.prevent="addWindow" class="grid grid-cols-1 items-end gap-2 @min-[23rem]/interval:grid-cols-3">
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">Day</span>
                            <select v-model.number="newWin.day_of_week" required class="input-field">
                                <option v-for="d in dayNames" :key="d.value" :value="d.value">{{ d.label }}</option>
                            </select>
                        </label>
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">Start time</span>
                            <input v-model="newWin.start_time" type="time" lang="en-US" required class="input-field" />
                        </label>
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">End time</span>
                            <input v-model="newWin.end_time" type="time" lang="en-US" required class="input-field" />
                        </label>
                        <button type="submit" class="btn-secondary justify-self-start @min-[23rem]/interval:col-span-3"><Plus class="w-4 h-4" aria-hidden="true" /> Add study hours</button>
                    </form>

                    <div v-if="windows.length === 0" class="text-xs text-fg-muted py-3 border border-dashed border-line rounded-lg text-center">
                        Add the days and times you usually study.
                    </div>
                    <ul v-else class="divide-y divide-line border border-line rounded-lg">
                        <li v-for="w in windows" :key="w.id" class="px-3.5 py-2 flex items-center justify-between text-xs">
                            <span><strong class="text-fg">{{ w.day_name }}</strong> · <span class="font-mono text-fg-secondary">{{ formatClockRange(w.start_time, w.end_time) }}</span></span>
                            <button type="button" @click="removeWindow(w.id)" class="p-1 text-fg-muted hover:text-red-500" aria-label="Remove weekly study hours">
                                <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                </div>

                <!-- One-time schedule changes -->
                <div class="min-w-0 @container/interval space-y-3 border-t border-line pt-4 @min-[48rem]/availability:border-0 @min-[48rem]/availability:pt-0">
                    <h3 class="text-xs font-semibold text-fg">One-time schedule changes</h3>
                    <form @submit.prevent="addException" class="grid grid-cols-1 items-end gap-2 @min-[23rem]/interval:grid-cols-3">
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">Date</span>
                            <input v-model="newEx.exception_date" type="date" required class="input-field" />
                        </label>
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">Start time</span>
                            <input v-model="newEx.start_time" type="time" lang="en-US" required class="input-field" />
                        </label>
                        <label class="block min-w-0 text-xs text-fg-secondary">
                            <span class="mb-1 block">End time</span>
                            <input v-model="newEx.end_time" type="time" lang="en-US" required class="input-field" />
                        </label>
                        <label class="block min-w-0 text-xs text-fg-secondary @min-[23rem]/interval:col-span-2">
                            <span class="mb-1 block">Change</span>
                            <select v-model="newEx.exception_type" required class="input-field">
                                <option value="unavailable">Unavailable</option>
                                <option value="available">Extra time to study</option>
                            </select>
                        </label>
                        <label class="block min-w-0 text-xs text-fg-secondary @min-[23rem]/interval:col-span-3">
                            <span class="mb-1 block">Note (optional)</span>
                            <input v-model="newEx.description" type="text" placeholder="For example, a family event" class="input-field" />
                        </label>
                        <button type="submit" class="btn-secondary justify-self-start @min-[23rem]/interval:col-span-3">Add schedule change</button>
                    </form>

                    <ul v-if="exceptions.length" class="divide-y divide-line border border-line rounded-lg">
                        <li v-for="ex in exceptions" :key="ex.id" class="px-3.5 py-2 flex items-center justify-between text-xs gap-2">
                            <div class="min-w-0">
                                <span class="font-mono text-fg">{{ formatDate(ex.exception_date) }} · {{ formatClockRange(ex.start_time, ex.end_time) }}</span>
                                <span class="ml-2 rounded px-1.5 py-0.5 text-[10px] font-medium" :class="ex.exception_type === 'unavailable' ? 'tone-danger' : 'tone-safe'">
                                    {{ ex.exception_type === 'unavailable' ? 'Unavailable' : 'Extra' }}
                                </span>
                                <span v-if="ex.description" class="text-fg-muted ml-2">{{ ex.description }}</span>
                            </div>
                            <button type="button" @click="removeException(ex.id)" class="p-1 text-fg-muted hover:text-red-500" aria-label="Remove schedule change">
                                <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Study preferences -->
            <form @submit.prevent="savePreferences" class="space-y-4 pt-4 border-t border-line">
                <h3 class="text-xs font-semibold text-fg">Study session and review preferences</h3>
                <div class="grid grid-cols-1 gap-4 items-end sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label for="pref-min" class="block text-[11px] text-fg-muted mb-1">Shortest session (minutes)</label>
                        <input id="pref-min" required v-model.number="prefs.min_block_minutes" type="number" min="10" max="120" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-pref" class="block text-[11px] text-fg-muted mb-1">Preferred session (minutes)</label>
                        <input id="pref-pref" required v-model.number="prefs.preferred_block_minutes" type="number" min="15" max="180" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-max" class="block text-[11px] text-fg-muted mb-1">Longest session (minutes)</label>
                        <input id="pref-max" required v-model.number="prefs.max_block_minutes" type="number" min="20" max="240" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-break" class="block text-[11px] text-fg-muted mb-1">Break between sessions (minutes)</label>
                        <input id="pref-break" required v-model.number="prefs.break_minutes" type="number" min="0" max="60" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-daily" class="block text-[11px] text-fg-muted mb-1">Daily study limit (minutes)</label>
                        <input id="pref-daily" required v-model.number="prefs.max_daily_study_minutes" type="number" min="30" max="720" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-res" class="block text-[11px] text-fg-muted mb-1">Study time to leave free (%)</label>
                        <input id="pref-res" required v-model.number="prefs.flexibility_reserve_percent" type="number" min="0" max="50" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-new-cards" class="block text-[11px] text-fg-muted mb-1">New flashcards per day</label>
                        <input id="pref-new-cards" v-model.number="prefs.daily_new_cards_limit" type="number" min="0" max="200" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-rev-cards" class="block text-[11px] text-fg-muted mb-1">Flashcard review limit per day</label>
                        <input id="pref-rev-cards" v-model.number="prefs.daily_review_limit" type="number" min="5" max="500" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-min-card" class="block text-[11px] text-fg-muted mb-1">Estimated minutes per flashcard</label>
                        <input id="pref-min-card" v-model.number="prefs.estimated_minutes_per_card" type="number" min="1" max="15" class="input-field" />
                    </div>
                </div>
                <button type="submit" :disabled="prefsSaving" class="btn-secondary">
                    <Save class="w-4 h-4" aria-hidden="true" />
                    {{ prefsSaving ? 'Saving...' : 'Save preferences' }}
                </button>
            </form>
        </section>

        <!-- Profile -->
        <section class="panel min-w-0 p-4 sm:p-6 @min-[55rem]/workspace:col-span-7">
            <h2 class="font-display text-base font-semibold text-fg mb-4">Profile</h2>

            <!-- Avatar strip -->
            <div class="flex flex-wrap items-center gap-4 pb-5 mb-5 border-b border-line">
                <div class="relative shrink-0">
                    <img
                        v-if="auth.user?.avatar_url"
                        :src="auth.user.avatar_url"
                        :alt="`${auth.user?.name || 'Student'} profile photo`"
                        class="w-16 h-16 rounded-full object-cover ring-2 ring-line bg-subtle"
                    />
                    <div
                        v-else
                        class="w-16 h-16 rounded-full bg-fg text-canvas font-display font-semibold text-lg flex items-center justify-center ring-2 ring-line"
                    >
                        {{ auth.initials }}
                    </div>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-semibold text-fg truncate">{{ auth.user?.name || 'Student' }}</div>
                    <p class="text-xs text-fg-muted mt-0.5">Upload a photo and crop, rotate, or apply filters.</p>
                    <div class="flex flex-wrap items-center gap-2 mt-2.5">
                        <button type="button" class="btn-secondary py-1.5! px-3! text-xs!" @click="avatarModalOpen = true">
                            <Camera class="w-3.5 h-3.5" aria-hidden="true" />
                            {{ auth.user?.avatar_url ? 'Edit photo' : 'Upload photo' }}
                        </button>
                        <button
                            v-if="auth.user?.avatar_url"
                            type="button"
                            class="text-xs font-medium text-fg-muted hover:text-[var(--tone-danger-fg)] px-2 py-1 transition"
                            :disabled="removingAvatar"
                            @click="removeAvatar"
                        >
                            {{ removingAvatar ? 'Removing...' : 'Remove' }}
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="profileError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ profileError }}</div>
            <form @submit.prevent="saveProfile" class="space-y-4">
                <div class="fluid-grid items-end [--grid-min:11rem]">
                    <div>
                        <label for="set-name" class="block text-xs font-medium text-fg-secondary mb-1.5">Full name</label>
                        <input id="set-name" v-model="profile.name" type="text" required class="input-field" />
                    </div>
                    <div>
                        <label for="set-email" class="block text-xs font-medium text-fg-secondary mb-1.5">Email address</label>
                        <input id="set-email" v-model="profile.email" type="email" :readonly="auth.user?.email?.endsWith('@studypilot.local')" required class="input-field" />
                    </div>
                    <div v-if="changingEmail">
                        <label for="email-password" class="block text-xs font-medium text-fg-secondary mb-1.5">Current password to change email</label>
                        <input id="email-password" v-model="emailPassword" type="password" autocomplete="current-password" required class="input-field" />
                    </div>
                </div>
                <div class="fluid-grid items-end [--grid-min:10rem]">
                    <div>
                        <label for="set-prog" class="block text-xs font-medium text-fg-secondary mb-1.5">Program</label>
                        <input id="set-prog" v-model="profile.program" type="text" placeholder="BS Information Technology" class="input-field" />
                    </div>
                    <div>
                        <label for="set-sem" class="block text-xs font-medium text-fg-secondary mb-1.5">Current semester</label>
                        <input id="set-sem" v-model="profile.semester" type="text" required class="input-field" />
                    </div>
                    <div>
                        <label for="set-goal" class="block text-xs font-medium text-fg-secondary mb-1.5">Weekly goal (hours)</label>
                        <input id="set-goal" v-model.number="profile.weekly_study_goal_hours" type="number" min="1" max="80" required class="input-field" />
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-line">
                    <button type="submit" :disabled="profileSaving" class="btn-primary">
                        <Save class="w-4 h-4" aria-hidden="true" />
                        {{ profileSaving ? 'Saving...' : 'Save changes' }}
                    </button>

                    <div v-if="auth.user && !auth.user.email?.endsWith('@studypilot.local')" class="flex flex-wrap items-center gap-2 text-xs">
                        <span
                            v-if="auth.user.is_email_verified"
                            class="inline-flex items-center gap-1 rounded-md tone-safe px-2.5 py-1 font-medium"
                        >
                            <MailCheck class="w-3.5 h-3.5" aria-hidden="true" /> Email verified
                        </span>
                        <template v-else>
                            <span class="rounded-md tone-warn px-2 py-1 font-medium">Email not verified</span>
                            <button
                                type="button"
                                class="btn-secondary py-1.5! px-2.5! text-xs!"
                                :disabled="resendingVerify"
                                @click="resendVerification"
                            >
                                <Mail class="w-3.5 h-3.5" aria-hidden="true" />
                                {{ resendingVerify ? 'Sending...' : 'Resend link' }}
                            </button>
                        </template>
                    </div>
                </div>
            </form>
        </section>

        <!-- Security -->
        <section class="panel min-w-0 p-4 sm:p-6 @min-[55rem]/workspace:col-span-5">
            <h2 class="font-display text-base font-semibold text-fg mb-4">Account security</h2>
            <p class="text-xs text-fg-muted -mt-2 mb-4">Changing your email, password, or two-factor settings signs you out of other sessions.</p>
            <div v-if="pwdError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ pwdError }}</div>
            <form @submit.prevent="savePassword" class="space-y-4">
                <div>
                    <label for="pwd-curr" class="block text-xs font-medium text-fg-secondary mb-1.5">Current password</label>
                    <input id="pwd-curr" v-model="pwd.current_password" type="password" required autocomplete="current-password" class="input-field" />
                </div>
                <div>
                    <label for="pwd-new" class="block text-xs font-medium text-fg-secondary mb-1.5">New password</label>
                    <input id="pwd-new" v-model="pwd.password" type="password" required minlength="8" autocomplete="new-password" class="input-field" />
                </div>
                <div>
                    <label for="pwd-conf" class="block text-xs font-medium text-fg-secondary mb-1.5">Confirm new password</label>
                    <input id="pwd-conf" v-model="pwd.password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="input-field" />
                </div>
                <button type="submit" :disabled="pwdSaving" class="btn-secondary">
                    <KeyRound class="w-4 h-4" aria-hidden="true" />
                    {{ pwdSaving ? 'Updating...' : 'Update password' }}
                </button>
            </form>

            <TwoFactorSection @security-changed="keepCurrentSession" />

            <details class="mt-5" @toggle="$event.target.open && loadSessions()">
                <summary class="cursor-pointer font-medium text-sm text-fg">Active sessions</summary>
                <div class="mt-3 space-y-3 text-xs text-fg-secondary" :aria-busy="sessionBusy">
                    <p v-if="sessionError" role="alert">{{ sessionError }}</p>
                    <p v-if="sessionBusy" role="status">Updating sessions…</p>
                    <ul v-else class="space-y-3">
                        <li v-for="session in sessions" :key="session.id" class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <strong class="text-fg">{{ session.current ? 'This session' : 'Other session' }}</strong>
                                <p>Signed in {{ sessionTime.format(new Date(session.created_at)) }}</p>
                                <p v-if="session.last_used_at">Last used {{ sessionTime.format(new Date(session.last_used_at)) }}</p>
                                <p>Expires {{ sessionTime.format(new Date(session.expires_at)) }}</p>
                            </div>
                            <button v-if="!session.current" type="button" class="btn-secondary"
                                :aria-label="'Sign out session started ' + sessionTime.format(new Date(session.created_at))"
                                @click="signOutSession(session.id)">Sign out</button>
                        </li>
                    </ul>
                    <button type="button" class="btn-ghost" :disabled="sessionBusy" @click="loadSessions">Refresh sessions</button>
                </div>
            </details>
        </section>

        <AvatarEditorModal
            :open="avatarModalOpen"
            :current-avatar="auth.user?.avatar_url || null"
            @close="avatarModalOpen = false"
        />

        <!-- Privacy & Data -->
        <section class="panel min-w-0 space-y-5 p-4 sm:p-6 @min-[55rem]/workspace:col-span-12">
            <div>
                <h2 class="font-display text-base font-semibold text-fg">Privacy & data</h2>
                <p class="text-xs text-fg-muted mt-0.5">Your school records and weekly reflections are private. Your download includes your records and excludes sign-in details.</p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-line">
                <div>
                    <div class="text-sm font-medium text-fg">Export my data</div>
                    <div class="text-xs text-fg-muted">Download your subjects, tasks, reviewers, sessions, plans, flashcards, and reflections as JSON.</div>
                </div>
                <button type="button" :disabled="exporting" @click="exportAccountData" class="btn-secondary shrink-0">
                    <Download class="w-4 h-4" aria-hidden="true" />
                    {{ exporting ? 'Exporting...' : 'Download data' }}
                </button>
            </div>

            <form @submit.prevent="deleteAccount" class="pt-4 border-t border-line space-y-3 max-w-md">
                <div>
                    <div class="text-sm font-medium text-[var(--tone-danger-fg)]">Delete account permanently</div>
                    <div class="text-xs text-fg-muted mt-0.5">Permanently removes your saved work and signs you out on all devices.</div>
                </div>
                <div v-if="deleteError" role="alert" class="rounded-lg tone-danger px-3 py-2 text-xs font-medium">{{ deleteError }}</div>
                <label v-if="!auth.user?.email?.endsWith('@studypilot.local')" for="delete-account-password" class="block text-xs font-medium text-fg-secondary">Current password</label>
                <input
                    v-if="!auth.user?.email?.endsWith('@studypilot.local')"
                    id="delete-account-password"
                    v-model="deletePassword"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="Confirm current password"
                    class="input-field"
                />
                <button type="submit" :disabled="deletingAccount" class="rounded-lg px-3.5 py-2 text-xs font-semibold tone-danger hover:opacity-90 transition">
                    <Trash2 class="w-3.5 h-3.5 inline mr-1 -mt-0.5" aria-hidden="true" />
                    {{ deletingAccount ? 'Deleting...' : 'Delete my account' }}
                </button>
            </form>
        </section>
    </div>
</template>
