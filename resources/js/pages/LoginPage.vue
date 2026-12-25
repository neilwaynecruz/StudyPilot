<script setup>
import { ref, computed } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { Eye, EyeOff, Sun, Moon, Monitor, ArrowRight } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import api, { extractErrorMessage } from '@/lib/api';

const router = useRouter();
const route = useRoute();
const auth = useAuthStore();
const app = useAppStore();
const { preference, cycleTheme } = useTheme();

const email = ref('');
const password = ref('');
const showPassword = ref(false);
const loading = ref(false);
const error = ref('');

const themeIcon = computed(() => {
    if (preference.value === 'light') return Sun;
    if (preference.value === 'dark') return Moon;
    return Monitor;
});

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        await auth.login({ email: email.value, password: password.value });
        app.toast('Signed in.');
        router.push(route.query.redirect || '/dashboard');
    } catch (e) {
        error.value = extractErrorMessage(e, 'Unable to sign in. Check your email and password.');
    } finally {
        loading.value = false;
    }
}

async function loginDemo() {
    error.value = '';
    loading.value = true;
    try {
        const { data } = await api.post('/demo/start', {}, { timeout: 60000 });
        auth.setSession(data.user, data.token);
        app.toast('Started an isolated 24-hour demo workspace.');
        router.push('/dashboard');
    } catch (e) {
        error.value = extractErrorMessage(e, 'Unable to start demo workspace right now.');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="min-h-screen bg-transparent text-fg flex flex-col">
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
            <div class="w-full max-w-[400px] space-y-5">
                <div>
                    <h1 class="font-display text-2xl sm:text-3xl font-bold text-fg">Sign in</h1>
                    <p class="text-sm text-fg-secondary mt-1">Open your StudyPilot workspace.</p>
                </div>

                <div class="panel p-6 space-y-5">
                    <div v-if="error" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
                        {{ error }}
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label for="login-email" class="block text-xs font-medium text-fg-secondary mb-1.5">Email address</label>
                            <input
                                id="login-email"
                                v-model="email"
                                type="email"
                                required
                                autocomplete="email"
                                placeholder="student@university.edu"
                                class="input-field"
                            />
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label for="login-password" class="block text-xs font-medium text-fg-secondary">Password</label>
                                <router-link to="/forgot-password" class="text-xs font-medium text-accent hover:underline">
                                    Forgot password?
                                </router-link>
                            </div>
                            <div class="relative">
                                <input
                                    id="login-password"
                                    v-model="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter password"
                                    class="input-field !pr-10"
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
                        <button type="submit" :disabled="loading" class="btn-primary w-full !py-2.5">
                            {{ loading ? 'Signing in...' : 'Sign in' }}
                        </button>
                    </form>

                    <div class="pt-4 border-t border-line">
                        <button
                            type="button"
                            @click="loginDemo"
                            :disabled="loading"
                            class="w-full flex items-center justify-between gap-3 rounded-lg bg-subtle hover:bg-muted/80 px-3.5 py-2.5 text-left transition"
                        >
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-fg">Try isolated interactive demo</div>
                                <div class="text-[11px] text-fg-muted truncate">Private temporary workspace · expires in 24h</div>
                            </div>
                            <ArrowRight class="w-4 h-4 text-fg-muted shrink-0" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <p class="text-center text-sm text-fg-secondary">
                    New here?
                    <router-link to="/register" class="font-semibold text-accent hover:underline">Create an account</router-link>
                </p>
            </div>
        </main>
    </div>
</template>
