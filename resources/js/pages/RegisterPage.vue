<script setup>
import { ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { Eye, EyeOff, Sun, Moon, Monitor } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';
import { useTheme } from '@/composables/useTheme';
import { extractErrorMessage } from '@/lib/api';

const router = useRouter();
const auth = useAuthStore();
const app = useAppStore();
const { preference, cycleTheme } = useTheme();

const form = ref({
    name: '',
    email: '',
    program: '',
    semester: '1st Semester 2026-2027',
    password: '',
    password_confirmation: '',
});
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
        await auth.register(form.value);
        app.toast('Account created.');
        router.push('/dashboard');
    } catch (e) {
        error.value = extractErrorMessage(e, 'Unable to create account.');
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
            <div class="w-full max-w-[440px] space-y-5">
                <div>
                    <h1 class="font-display text-2xl sm:text-3xl font-bold text-fg">Create account</h1>
                    <p class="text-sm text-fg-secondary mt-1">Set up your personal academic workspace.</p>
                </div>

                <div class="panel p-6">
                    <div v-if="error" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
                        {{ error }}
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label for="reg-name" class="block text-xs font-medium text-fg-secondary mb-1.5">Full name</label>
                            <input id="reg-name" v-model="form.name" type="text" required autocomplete="name" placeholder="Alex Rivera" class="input-field" />
                        </div>
                        <div>
                            <label for="reg-email" class="block text-xs font-medium text-fg-secondary mb-1.5">Email address</label>
                            <input id="reg-email" v-model="form.email" type="email" required autocomplete="email" placeholder="alex@university.edu" class="input-field" />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label for="reg-program" class="block text-xs font-medium text-fg-secondary mb-1.5">Program (optional)</label>
                                <input id="reg-program" v-model="form.program" type="text" placeholder="BS Computer Science" class="input-field" />
                            </div>
                            <div>
                                <label for="reg-semester" class="block text-xs font-medium text-fg-secondary mb-1.5">Semester</label>
                                <input id="reg-semester" v-model="form.semester" type="text" required class="input-field" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label for="reg-password" class="block text-xs font-medium text-fg-secondary mb-1.5">Password</label>
                                <div class="relative">
                                    <input
                                        id="reg-password"
                                        v-model="form.password"
                                        :type="showPassword ? 'text' : 'password'"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        placeholder="Min. 8 chars"
                                        class="input-field !pr-9"
                                    />
                                    <button
                                        type="button"
                                        @click="showPassword = !showPassword"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-fg-muted hover:text-fg"
                                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                    >
                                        <EyeOff v-if="showPassword" class="w-3.5 h-3.5" aria-hidden="true" />
                                        <Eye v-else class="w-3.5 h-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label for="reg-confirm" class="block text-xs font-medium text-fg-secondary mb-1.5">Confirm password</label>
                                <input
                                    id="reg-confirm"
                                    v-model="form.password_confirmation"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Repeat password"
                                    class="input-field"
                                />
                            </div>
                        </div>
                        <button type="submit" :disabled="loading" class="btn-primary w-full !py-2.5 mt-1">
                            {{ loading ? 'Creating account...' : 'Create account' }}
                        </button>
                    </form>
                </div>

                <p class="text-center text-sm text-fg-secondary">
                    Already have an account?
                    <router-link to="/login" class="font-semibold text-accent hover:underline">Sign in</router-link>
                </p>
            </div>
        </main>
    </div>
</template>
