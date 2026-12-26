<script setup>
import { ref, computed } from 'vue';
import { useRoute } from 'vue-router';
import { Eye, EyeOff, Sun, Moon, Monitor, KeyRound, CheckCircle2, ArrowLeft } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import { useTheme } from '@/composables/useTheme';
import { useAuthStore } from '@/stores/auth';
import api, { extractErrorMessage } from '@/lib/api';

const route = useRoute();
const auth = useAuthStore();
const { preference, cycleTheme } = useTheme();

function readQueryParam(query, name) {
    const val = query[name] ?? query[`amp;${name}`];
    if (Array.isArray(val)) return String(val[0] || '').trim();
    return val != null ? String(val).trim() : '';
}

const token = ref(readQueryParam(route.query, 'token'));
const email = ref(readQueryParam(route.query, 'email'));
const password = ref('');
const passwordConfirmation = ref('');
const showPassword = ref(false);
const loading = ref(false);
const error = ref('');
const doneMessage = ref('');

const themeIcon = computed(() => {
    if (preference.value === 'light') return Sun;
    if (preference.value === 'dark') return Moon;
    return Monitor;
});

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        const { data } = await api.post('/reset-password', {
            token: token.value,
            email: email.value,
            password: password.value,
            password_confirmation: passwordConfirmation.value,
        });
        // Backend revokes all tokens on password reset; clear any local session so Sign in works cleanly
        if (auth.isAuthenticated) {
            auth.clearSession();
        }
        doneMessage.value = data.message || 'Your password has been reset. You can sign in now.';
    } catch (e) {
        error.value = extractErrorMessage(e, 'This reset link is invalid or expired. Request a new one.');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="min-h-dvh bg-transparent text-fg flex flex-col">
        <header class="h-14 px-5 sm:px-8 flex items-center justify-between">
            <router-link to="/" class="rounded-sm"><BrandLogo /></router-link>
            <button
                type="button"
                @click="cycleTheme"
                class="p-2 rounded-lg border border-line bg-surface text-fg-secondary hover:text-fg hover:bg-subtle transition"
                :aria-label="`Theme: ${preference} (click to switch)`"
            >
                <component :is="themeIcon" class="w-4 h-4" aria-hidden="true" />
            </button>
        </header>

        <main class="flex-1 flex items-center justify-center p-5">
            <div class="w-full max-w-100 space-y-5">
                <div>
                    <h1 class="page-title text-fg">Choose a new password</h1>
                    <p class="text-sm text-fg-secondary mt-1">Use at least 8 characters. Resetting signs out other devices.</p>
                </div>

                <div class="panel p-6 space-y-5">
                    <div v-if="doneMessage" role="status" class="space-y-4">
                        <div class="rounded-lg tone-safe p-4 space-y-1.5 text-xs">
                            <div class="flex items-center gap-2 font-semibold">
                                <CheckCircle2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                                <span>Password updated</span>
                            </div>
                            <p class="opacity-90">{{ doneMessage }}</p>
                        </div>
                        <router-link to="/login" class="btn-primary w-full py-2.5!">
                            Sign in with new password
                        </router-link>
                    </div>

                    <div v-else-if="!token" role="alert" class="space-y-4 text-xs">
                        <p class="rounded-lg tone-warn px-3.5 py-3">
                            This reset link is missing a token. Request a fresh password reset email.
                        </p>
                        <router-link to="/forgot-password" class="btn-primary w-full py-2.5!">
                            Request new reset link
                        </router-link>
                    </div>

                    <template v-else>
                        <div v-if="error" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
                            {{ error }}
                        </div>

                        <form @submit.prevent="submit" class="space-y-4">
                            <div>
                                <label for="reset-email" class="block text-xs font-medium text-fg-secondary mb-1.5">Email address</label>
                                <input
                                    id="reset-email"
                                    v-model="email"
                                    type="email"
                                    required
                                    autocomplete="email"
                                    class="input-field"
                                />
                            </div>
                            <div>
                                <label for="reset-password" class="block text-xs font-medium text-fg-secondary mb-1.5">New password</label>
                                <div class="relative">
                                    <input
                                        id="reset-password"
                                        v-model="password"
                                        :type="showPassword ? 'text' : 'password'"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        placeholder="At least 8 characters"
                                        class="input-field pr-10!"
                                    />
                                    <button
                                        type="button"
                                        @click="showPassword = !showPassword"
                                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-fg-muted hover:text-fg transition"
                                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                    >
                                        <EyeOff v-if="showPassword" class="w-4 h-4" aria-hidden="true" />
                                        <Eye v-else class="w-4 h-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label for="reset-confirm" class="block text-xs font-medium text-fg-secondary mb-1.5">Confirm new password</label>
                                <input
                                    id="reset-confirm"
                                    v-model="passwordConfirmation"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Repeat password"
                                    class="input-field"
                                />
                            </div>

                            <button type="submit" :disabled="loading" class="btn-primary w-full py-2.5!">
                                <KeyRound class="w-4 h-4" aria-hidden="true" />
                                {{ loading ? 'Resetting password...' : 'Reset password' }}
                            </button>
                        </form>
                    </template>
                </div>

                <p class="text-center text-sm text-fg-secondary">
                    <router-link to="/forgot-password" class="inline-flex items-center gap-1.5 font-semibold text-accent hover:underline">
                        <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" /> Need a new link?
                    </router-link>
                </p>
            </div>
        </main>
    </div>
</template>
