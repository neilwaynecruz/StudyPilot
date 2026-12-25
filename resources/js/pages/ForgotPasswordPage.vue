<script setup>
import { ref, computed } from 'vue';
import { Sun, Moon, Monitor, Mail, ArrowLeft, CheckCircle2 } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import { useTheme } from '@/composables/useTheme';
import api, { extractErrorMessage } from '@/lib/api';

const { preference, cycleTheme } = useTheme();

const email = ref('');
const loading = ref(false);
const error = ref('');
const sentMessage = ref('');

const themeIcon = computed(() => {
    if (preference.value === 'light') return Sun;
    if (preference.value === 'dark') return Moon;
    return Monitor;
});

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        const { data } = await api.post('/forgot-password', { email: email.value });
        sentMessage.value = data.message || 'If an account matches that email, we sent a password reset link.';
    } catch (e) {
        error.value = extractErrorMessage(e, 'Could not send reset link right now. Please try again.');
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
                    <h1 class="font-display text-2xl sm:text-3xl font-bold text-fg">Forgot password</h1>
                    <p class="text-sm text-fg-secondary mt-1">Enter your account email and we’ll send a reset link.</p>
                </div>

                <div class="panel p-6 space-y-5">
                    <div v-if="sentMessage" role="status" class="rounded-lg tone-safe p-4 space-y-2 text-xs">
                        <div class="flex items-start gap-2 font-semibold">
                            <CheckCircle2 class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>Check your inbox</span>
                        </div>
                        <p class="leading-relaxed opacity-90">{{ sentMessage }}</p>
                        <button type="button" class="underline font-medium pt-1" @click="sentMessage = ''">
                            Send to another email
                        </button>
                    </div>

                    <template v-else>
                        <div v-if="error" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
                            {{ error }}
                        </div>

                        <form @submit.prevent="submit" class="space-y-4">
                            <div>
                                <label for="forgot-email" class="block text-xs font-medium text-fg-secondary mb-1.5">Email address</label>
                                <input
                                    id="forgot-email"
                                    v-model="email"
                                    type="email"
                                    required
                                    autocomplete="email"
                                    placeholder="student@university.edu"
                                    class="input-field"
                                />
                            </div>

                            <button type="submit" :disabled="loading" class="btn-primary w-full !py-2.5">
                                <Mail class="w-4 h-4" aria-hidden="true" />
                                {{ loading ? 'Sending link...' : 'Send reset link' }}
                            </button>
                        </form>
                    </template>
                </div>

                <p class="text-center text-sm text-fg-secondary">
                    <router-link to="/login" class="inline-flex items-center gap-1.5 font-semibold text-accent hover:underline">
                        <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" /> Back to sign in
                    </router-link>
                </p>
            </div>
        </main>
    </div>
</template>
