<script setup>
import { ref, onMounted } from 'vue';
import { Save, KeyRound, Sun, Moon, Monitor } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';

const auth = useAuthStore();
const app = useAppStore();
const { preference, setTheme } = useTheme();

const profile = ref({
    name: '',
    email: '',
    program: '',
    semester: '',
    weekly_study_goal_hours: 15,
});
const profileSaving = ref(false);
const profileError = ref('');

const pwd = ref({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const pwdSaving = ref(false);
const pwdError = ref('');

const themeOptions = [
    { id: 'light', label: 'Light', desc: 'Warm linen paper for daytime study', icon: Sun },
    { id: 'dark', label: 'Dark', desc: 'Low-glare charcoal for late nights', icon: Moon },
    { id: 'system', label: 'System', desc: 'Match your device preference', icon: Monitor },
];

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
});
</script>

<template>
    <div class="space-y-5 max-w-3xl">
        <div>
            <h1 class="font-display text-2xl font-bold text-fg">Settings</h1>
            <p class="text-sm text-fg-secondary mt-0.5">Manage your profile, study preferences, appearance, and account security.</p>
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
                    :class="preference === opt.id
                        ? 'border-accent bg-accent-soft/50'
                        : 'border-line bg-canvas hover:border-line-strong'"
                >
                    <component :is="opt.icon" class="w-4 h-4" :class="preference === opt.id ? 'text-accent' : 'text-fg-muted'" aria-hidden="true" />
                    <div>
                        <div class="text-sm font-semibold text-fg">{{ opt.label }}</div>
                        <div class="text-[11px] text-fg-muted mt-0.5">{{ opt.desc }}</div>
                    </div>
                </button>
            </div>
        </section>

        <!-- Profile & Academic -->
        <section class="panel p-6">
            <h2 class="font-display text-base font-semibold text-fg mb-4">Profile & study preferences</h2>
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
    </div>
</template>
