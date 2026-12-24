<script setup>
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { Save, KeyRound, Sun, Moon, Monitor, Plus, Trash2, Download } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import { formatMinutes, todayIso } from '@/lib/format';

const auth = useAuthStore();
const app = useAppStore();
const router = useRouter();
const { preference, setTheme } = useTheme();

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
const profileError = ref('');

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
        app.toast('Availability window added.');
        await fetchAvailability();
    } catch (e) {
        availError.value = extractErrorMessage(e, 'Could not add window.');
    }
}

async function removeWindow(id) {
    try {
        await api.delete(`/availability/${id}`);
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
        app.toast('Exception saved.');
        await fetchAvailability();
    } catch (e) {
        availError.value = extractErrorMessage(e, 'Could not add exception.');
    }
}

async function removeException(id) {
    try {
        await api.delete(`/availability/exceptions/${id}`);
        await fetchAvailability();
    } catch {
        app.toast('Could not remove exception.', 'error');
    }
}

async function savePreferences() {
    prefsSaving.value = true;
    availError.value = '';
    try {
        await api.put('/study-preferences', prefs.value);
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
        await auth.updateProfile(profile.value);
        app.toast('Profile saved.');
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
        app.toast('Password updated.');
    } catch (e) {
        pwdError.value = extractErrorMessage(e, 'Could not update password.');
    } finally {
        pwdSaving.value = false;
    }
}

onMounted(() => {
    if (auth.user) {
        profile.value = {
            name: auth.user.name || '',
            email: auth.user.email || '',
            program: auth.user.program || '',
            semester: auth.user.semester || '1st Semester 2026-2027',
            weekly_study_goal_hours: auth.user.weekly_study_goal_hours || 15,
        };
    }
    fetchAvailability();
});
</script>

<template>
    <div class="space-y-5 max-w-3xl">
        <div>
            <h1 class="font-display text-2xl font-bold text-fg">Settings</h1>
            <p class="text-sm text-fg-secondary mt-0.5">Manage appearance, study availability, profile, and account security.</p>
        </div>

        <!-- Appearance -->
        <section class="panel p-6">
            <h2 class="font-display text-base font-semibold text-fg">Appearance</h2>
            <p class="text-xs text-fg-muted mt-0.5 mb-4">Choose how StudyPilot looks across every page and chart.</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" role="radiogroup" aria-label="Theme preference">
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
        <section id="availability" class="panel p-6 space-y-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 class="font-display text-base font-semibold text-fg">Study availability & planner rules</h2>
                    <p class="text-xs text-fg-muted mt-0.5">Used by Workload Forecasting and Adaptive Study Scheduling.</p>
                </div>
                <span class="font-mono text-xs font-semibold text-fg bg-subtle px-2.5 py-1 rounded-md">
                    Weekly: {{ formatMinutes(weeklyGross) }}
                </span>
            </div>

            <div v-if="availError" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ availError }}</div>

            <!-- Recurring windows -->
            <div class="space-y-3">
                <h3 class="text-xs font-semibold text-fg">Recurring weekly windows</h3>
                <form @submit.prevent="addWindow" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                    <select v-model.number="newWin.day_of_week" aria-label="Day of week" class="input-field">
                        <option v-for="d in dayNames" :key="d.value" :value="d.value">{{ d.label }}</option>
                    </select>
                    <input v-model="newWin.start_time" type="time" required aria-label="Start time" class="input-field" />
                    <input v-model="newWin.end_time" type="time" required aria-label="End time" class="input-field" />
                    <button type="submit" class="btn-secondary"><Plus class="w-4 h-4" aria-hidden="true" /> Add</button>
                </form>

                <div v-if="windows.length === 0" class="text-xs text-fg-muted py-3 border border-dashed border-line rounded-lg text-center">
                    No recurring study hours configured yet.
                </div>
                <ul v-else class="divide-y divide-line border border-line rounded-lg">
                    <li v-for="w in windows" :key="w.id" class="px-3.5 py-2 flex items-center justify-between text-xs">
                        <span><strong class="text-fg">{{ w.day_name }}</strong> · <span class="font-mono text-fg-secondary">{{ w.start_time }}–{{ w.end_time }}</span></span>
                        <button type="button" @click="removeWindow(w.id)" class="p-1 text-fg-muted hover:text-red-500" aria-label="Remove window">
                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Date-specific exceptions -->
            <div class="space-y-3 pt-4 border-t border-line">
                <h3 class="text-xs font-semibold text-fg">Date-specific exceptions</h3>
                <form @submit.prevent="addException" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                    <input v-model="newEx.exception_date" type="date" required aria-label="Exception date" class="input-field" />
                    <input v-model="newEx.start_time" type="time" required aria-label="Exception start time" class="input-field" />
                    <input v-model="newEx.end_time" type="time" required aria-label="Exception end time" class="input-field" />
                    <select v-model="newEx.exception_type" aria-label="Exception type" class="input-field">
                        <option value="unavailable">Unavailable</option>
                        <option value="available">Extra study</option>
                    </select>
                    <button type="submit" class="btn-secondary">Add</button>
                </form>
                <input v-model="newEx.description" type="text" placeholder="Optional note (e.g., family event, holiday)" class="input-field text-xs" />

                <ul v-if="exceptions.length" class="divide-y divide-line border border-line rounded-lg">
                    <li v-for="ex in exceptions" :key="ex.id" class="px-3.5 py-2 flex items-center justify-between text-xs gap-2">
                        <div class="min-w-0">
                            <span class="font-mono text-fg">{{ ex.exception_date }} {{ ex.start_time }}–{{ ex.end_time }}</span>
                            <span class="ml-2 rounded px-1.5 py-0.5 text-[10px] font-medium" :class="ex.exception_type === 'unavailable' ? 'tone-danger' : 'tone-safe'">
                                {{ ex.exception_type === 'unavailable' ? 'Unavailable' : 'Extra' }}
                            </span>
                            <span v-if="ex.description" class="text-fg-muted ml-2">{{ ex.description }}</span>
                        </div>
                        <button type="button" @click="removeException(ex.id)" class="p-1 text-fg-muted hover:text-red-500" aria-label="Remove exception">
                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Study preferences -->
            <form @submit.prevent="savePreferences" class="space-y-4 pt-4 border-t border-line">
                <h3 class="text-xs font-semibold text-fg">Block & capacity preferences</h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="pref-min" class="block text-[11px] text-fg-muted mb-1">Min block (m)</label>
                        <input id="pref-min" v-model.number="prefs.min_block_minutes" type="number" min="10" max="120" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-pref" class="block text-[11px] text-fg-muted mb-1">Preferred block (m)</label>
                        <input id="pref-pref" v-model.number="prefs.preferred_block_minutes" type="number" min="15" max="180" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-max" class="block text-[11px] text-fg-muted mb-1">Max block (m)</label>
                        <input id="pref-max" v-model.number="prefs.max_block_minutes" type="number" min="20" max="240" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-break" class="block text-[11px] text-fg-muted mb-1">Break between (m)</label>
                        <input id="pref-break" v-model.number="prefs.break_minutes" type="number" min="0" max="60" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-daily" class="block text-[11px] text-fg-muted mb-1">Max daily study (m)</label>
                        <input id="pref-daily" v-model.number="prefs.max_daily_study_minutes" type="number" min="30" max="720" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-res" class="block text-[11px] text-fg-muted mb-1">Flexibility buffer (%)</label>
                        <input id="pref-res" v-model.number="prefs.flexibility_reserve_percent" type="number" min="0" max="50" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-new-cards" class="block text-[11px] text-fg-muted mb-1">New cards / day</label>
                        <input id="pref-new-cards" v-model.number="prefs.daily_new_cards_limit" type="number" min="0" max="200" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-rev-cards" class="block text-[11px] text-fg-muted mb-1">Review target / day</label>
                        <input id="pref-rev-cards" v-model.number="prefs.daily_review_limit" type="number" min="5" max="500" class="input-field" />
                    </div>
                    <div>
                        <label for="pref-min-card" class="block text-[11px] text-fg-muted mb-1">Est. min / card</label>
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
        <section class="panel p-6">
            <h2 class="font-display text-base font-semibold text-fg mb-4">Profile</h2>
            <div v-if="profileError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ profileError }}</div>
            <form @submit.prevent="saveProfile" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="set-name" class="block text-xs font-medium text-fg-secondary mb-1.5">Full name</label>
                        <input id="set-name" v-model="profile.name" type="text" required class="input-field" />
                    </div>
                    <div>
                        <label for="set-email" class="block text-xs font-medium text-fg-secondary mb-1.5">Email address</label>
                        <input id="set-email" v-model="profile.email" type="email" required class="input-field" />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="set-prog" class="block text-xs font-medium text-fg-secondary mb-1.5">Program</label>
                        <input id="set-prog" v-model="profile.program" type="text" placeholder="BS Information Technology" class="input-field" />
                    </div>
                    <div>
                        <label for="set-sem" class="block text-xs font-medium text-fg-secondary mb-1.5">Active semester</label>
                        <input id="set-sem" v-model="profile.semester" type="text" required class="input-field" />
                    </div>
                    <div>
                        <label for="set-goal" class="block text-xs font-medium text-fg-secondary mb-1.5">Weekly goal (hours)</label>
                        <input id="set-goal" v-model.number="profile.weekly_study_goal_hours" type="number" min="1" max="80" required class="input-field" />
                    </div>
                </div>
                <button type="submit" :disabled="profileSaving" class="btn-primary">
                    <Save class="w-4 h-4" aria-hidden="true" />
                    {{ profileSaving ? 'Saving...' : 'Save changes' }}
                </button>
            </form>
        </section>

        <!-- Security -->
        <section class="panel p-6">
            <h2 class="font-display text-base font-semibold text-fg mb-4">Account security</h2>
            <p class="text-xs text-fg-muted -mt-2 mb-4">Changing your password signs out your other active devices.</p>
            <div v-if="pwdError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">{{ pwdError }}</div>
            <form @submit.prevent="savePassword" class="space-y-4 max-w-md">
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
        </section>

        <!-- Privacy & Data -->
        <section class="panel p-6 space-y-5">
            <div>
                <h2 class="font-display text-base font-semibold text-fg">Privacy & data</h2>
                <p class="text-xs text-fg-muted mt-0.5">All academic records and weekly reflections belong strictly to your account. Password hashes and tokens are never included in exports.</p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-line">
                <div>
                    <div class="text-sm font-medium text-fg">Export my data</div>
                    <div class="text-xs text-fg-muted">Download your subjects, tasks, reviewers, sessions, plans, flashcards, and reflections as JSON.</div>
                </div>
                <button type="button" :disabled="exporting" @click="exportAccountData" class="btn-secondary shrink-0">
                    <Download class="w-4 h-4" aria-hidden="true" />
                    {{ exporting ? 'Exporting...' : 'Export JSON' }}
                </button>
            </div>

            <form @submit.prevent="deleteAccount" class="pt-4 border-t border-line space-y-3 max-w-md">
                <div>
                    <div class="text-sm font-medium text-[var(--tone-danger-fg)]">Delete account permanently</div>
                    <div class="text-xs text-fg-muted mt-0.5">Revokes all sessions and removes all subjects, tasks, reviewers, flashcards, study sessions, and reflections. This cannot be undone.</div>
                </div>
                <div v-if="deleteError" role="alert" class="rounded-lg tone-danger px-3 py-2 text-xs font-medium">{{ deleteError }}</div>
                <input
                    v-if="!auth.user?.email?.endsWith('@studypilot.local')"
                    v-model="deletePassword"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="Confirm current password"
                    aria-label="Confirm current password to delete account"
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
