<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import { Sun, Moon, Monitor, CheckCircle2, AlertCircle, Loader2 } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import { useTheme } from '@/composables/useTheme';
import { useAuthStore } from '@/stores/auth';
import { notifySyncChange } from '@/lib/syncBus';
import api, { extractErrorMessage } from '@/lib/api';

const route = useRoute();
const auth = useAuthStore();
const { preference, cycleTheme } = useTheme();

const status = ref('verifying'); // verifying | verified | error
const message = ref('Verifying your email address...');

const themeIcon = computed(() => {
    if (preference.value === 'light') return Sun;
    if (preference.value === 'dark') return Moon;
    return Monitor;
});

function readQueryParam(query, name) {
    const val = query[name] ?? query[`amp;${name}`];
    if (Array.isArray(val)) return String(val[0] || '').trim();
    return val != null ? String(val).trim() : '';
}

onMounted(async () => {
    const id = readQueryParam(route.query, 'id');
    const hash = readQueryParam(route.query, 'hash');
    const expires = readQueryParam(route.query, 'expires');
    const signature = readQueryParam(route.query, 'signature');

    if (!id || !hash || !expires || !signature) {
        status.value = 'error';
        message.value = 'This verification link is incomplete or invalid.';
        return;
    }

    try {
        const { data } = await api.get(`/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`, {
            params: { expires, signature },
        });
        status.value = 'verified';
        message.value = data.message || 'Your email address is verified.';
        if (auth.isAuthenticated && data.user && auth.user?.id === data.user.id) {
            auth.setUser({ ...auth.user, ...data.user });
        }
        notifySyncChange('email-verified', ['account']);
    } catch (e) {
        status.value = 'error';
        message.value = extractErrorMessage(e, 'This verification link is invalid or has expired. Request a new one from Settings.');
    }
});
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
            <div class="w-full max-w-100 panel p-6 text-center space-y-4">
                <Loader2 v-if="status === 'verifying'" class="w-8 h-8 text-accent animate-spin mx-auto" aria-hidden="true" />
                <CheckCircle2 v-else-if="status === 'verified'" class="w-8 h-8 text-[var(--tone-safe-fg)] mx-auto" aria-hidden="true" />
                <AlertCircle v-else class="w-8 h-8 text-[var(--tone-warn-fg)] mx-auto" aria-hidden="true" />

                <h1 class="font-display text-xl font-bold text-fg">
                    {{ status === 'verifying' ? 'Verifying email' : status === 'verified' ? 'Email verified' : 'Link expired or invalid' }}
                </h1>
                <p class="text-sm text-fg-secondary">{{ message }}</p>

                <div class="pt-2">
                    <router-link
                        :to="auth.isAuthenticated ? (status === 'error' ? '/settings' : '/dashboard') : '/login'"
                        class="btn-primary w-full py-2.5!"
                    >
                        {{ auth.isAuthenticated ? (status === 'error' ? 'Open Settings to resend' : 'Go to dashboard') : 'Sign in' }}
                    </router-link>
                </div>
            </div>
        </main>
    </div>
</template>
