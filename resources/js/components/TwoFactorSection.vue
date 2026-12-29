<script setup>
const emit = defineEmits(['security-changed']);
import { ref, computed } from 'vue';
import { ShieldCheck, ShieldOff, Copy, Download, RefreshCw, QrCode, Check } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useAppStore } from '@/stores/app';

const auth = useAuthStore();
const app = useAppStore();

const isDemo = computed(() => Boolean(auth.user?.email?.endsWith('@studypilot.local')));
const enabled = computed(() => Boolean(auth.user?.two_factor_enabled));
const remainingCodes = computed(() => auth.user?.two_factor_recovery_codes_remaining ?? 0);

const step = ref('idle'); // idle | setup-password | scan | recovery-codes | disable | regen
const password = ref('');
const secret = ref('');
const qrDataUrl = ref('');
const verifyCode = ref('');
const recoveryCodes = ref([]);
const busy = ref(false);
const error = ref('');
const copiedKey = ref(false);
const copiedCodes = ref(false);

const formattedSecret = computed(() => secret.value.replace(/(.{4})/g, '$1 ').trim());

function resetFlow() {
    step.value = 'idle';
    password.value = '';
    verifyCode.value = '';
    secret.value = '';
    qrDataUrl.value = '';
    error.value = '';
    copiedKey.value = false;
    copiedCodes.value = false;
}

async function beginSetup() {
    error.value = '';
    busy.value = true;
    try {
        const { data } = await api.post('/two-factor/setup', { current_password: password.value });
        const { default: QRCode } = await import('qrcode');
        secret.value = data.secret;
        qrDataUrl.value = await QRCode.toDataURL(data.otpauth_url, {
            width: 196,
            margin: 2,
            color: { dark: '#17231E', light: '#FFFFFF' },
        });
        password.value = '';
        verifyCode.value = '';
        step.value = 'scan';
    } catch (e) {
        error.value = extractErrorMessage(e, 'Could not start two-factor setup.');
    } finally {
        busy.value = false;
    }
}

async function confirmSetup() {
    error.value = '';
    busy.value = true;
    try {
        const { data } = await api.post('/two-factor/confirm', { code: verifyCode.value });
        auth.setUser(data.user);
        emit('security-changed');
        recoveryCodes.value = data.recovery_codes || [];
        verifyCode.value = '';
        secret.value = '';
        qrDataUrl.value = '';
        step.value = 'recovery-codes';
        app.toast(data.message || 'Two-factor authentication enabled.');
    } catch (e) {
        error.value = extractErrorMessage(e, 'That code did not match. Try again.');
    } finally {
        busy.value = false;
    }
}

async function regenerateCodes() {
    error.value = '';
    busy.value = true;
    try {
        const { data } = await api.post('/two-factor/recovery-codes', { current_password: password.value });
        auth.setUser(data.user);
        emit('security-changed');
        recoveryCodes.value = data.recovery_codes || [];
        password.value = '';
        step.value = 'recovery-codes';
        app.toast('New recovery codes generated.');
    } catch (e) {
        error.value = extractErrorMessage(e, 'Could not regenerate recovery codes.');
    } finally {
        busy.value = false;
    }
}

async function disableTwoFactor() {
    error.value = '';
    busy.value = true;
    try {
        const { data } = await api.delete('/two-factor', { data: { current_password: password.value } });
        auth.setUser(data.user);
        emit('security-changed');
        recoveryCodes.value = [];
        resetFlow();
        app.toast(data.message || 'Two-factor authentication turned off.');
    } catch (e) {
        error.value = extractErrorMessage(e, 'Could not turn off two-factor authentication.');
    } finally {
        busy.value = false;
    }
}

async function copySecret() {
    try {
        await navigator.clipboard.writeText(secret.value);
        copiedKey.value = true;
        setTimeout(() => { copiedKey.value = false; }, 2000);
    } catch {
        app.toast('Copy failed. Select the key manually.', 'error');
    }
}

async function copyRecoveryCodes() {
    try {
        await navigator.clipboard.writeText(recoveryCodes.value.join('\n'));
        copiedCodes.value = true;
        app.toast('Recovery codes copied.');
        setTimeout(() => { copiedCodes.value = false; }, 2000);
    } catch {
        app.toast('Copy failed. Use Download instead.', 'error');
    }
}

function downloadRecoveryCodes() {
    const content = [
        'StudyPilot Two-Factor Recovery Codes',
        `Account: ${auth.user?.email || ''}`,
        `Generated: ${new Date().toISOString()}`,
        '',
        'Each code can be used once if you lose access to your authenticator app:',
        '',
        ...recoveryCodes.value,
        '',
    ].join('\n');
    const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'studypilot-recovery-codes.txt';
    a.click();
    URL.revokeObjectURL(url);
}
</script>

<template>
    <div class="pt-5 mt-5 border-t border-line space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-semibold text-fg">Two-factor authentication</h3>
                    <span
                        class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-medium"
                        :class="enabled ? 'tone-safe' : 'tone-neutral'"
                    >
                        <ShieldCheck v-if="enabled" class="w-3 h-3" aria-hidden="true" />
                        {{ enabled ? 'Enabled' : 'Off' }}
                    </span>
                </div>
                <p class="text-xs text-fg-muted mt-0.5">
                    Protect sign-in with an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, or 1Password).
                </p>
            </div>
        </div>

        <div v-if="isDemo" class="rounded-lg bg-subtle px-3.5 py-2.5 text-xs text-fg-secondary">
            Two-factor authentication is available on personal student accounts.
        </div>

        <template v-else>
            <div v-if="error" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
                {{ error }}
            </div>

            <!-- Idle: not enabled -->
            <div v-if="!enabled && step === 'idle'">
                <button type="button" class="btn-secondary" @click="step = 'setup-password'">
                    <QrCode class="w-4 h-4" aria-hidden="true" />
                    Enable authenticator app
                </button>
            </div>

            <!-- Step 1: confirm password before generating secret -->
            <form v-else-if="step === 'setup-password'" @submit.prevent="beginSetup" class="space-y-3 rounded-xl border border-line bg-canvas/60 p-4">
                <p class="text-xs text-fg-secondary">Confirm your password to generate a private QR code for your authenticator app.</p>
                <div>
                    <label for="tfa-setup-pwd" class="block text-xs font-medium text-fg-secondary mb-1">Current password</label>
                    <input id="tfa-setup-pwd" v-model="password" type="password" required autocomplete="current-password" class="input-field" />
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn-primary" :disabled="busy">
                        {{ busy ? 'Generating...' : 'Continue to QR code' }}
                    </button>
                    <button type="button" class="btn-secondary" @click="resetFlow">Cancel</button>
                </div>
            </form>

            <!-- Step 2: scan QR code & verify live 6-digit code -->
            <div v-else-if="step === 'scan'" class="space-y-4 rounded-xl border border-line bg-canvas/60 p-4">
                <div class="flex flex-col sm:flex-row items-center sm:items-start gap-4">
                    <div class="rounded-xl bg-white p-2.5 border border-line shrink-0">
                        <img :src="qrDataUrl" alt="Scan this QR code in your authenticator app" class="w-40 h-40 block" />
                    </div>
                    <div class="space-y-2 min-w-0 flex-1 text-xs">
                        <p class="font-semibold text-fg">1. Scan with your authenticator app</p>
                        <p class="text-fg-secondary leading-relaxed">
                            Open Google Authenticator, Authy, or 1Password and scan the QR code, or enter this setup key manually:
                        </p>
                        <div class="flex items-center gap-2 rounded-lg border border-line bg-surface px-2.5 py-2">
                            <code class="font-mono text-[11px] text-fg break-words flex-1 select-all">{{ formattedSecret }}</code>
                            <button
                                type="button"
                                class="p-1 rounded text-fg-muted hover:text-fg shrink-0"
                                :aria-label="copiedKey ? 'Copied setup key' : 'Copy setup key'"
                                @click="copySecret"
                            >
                                <Check v-if="copiedKey" class="w-3.5 h-3.5 text-accent" aria-hidden="true" />
                                <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="confirmSetup" class="space-y-3 pt-3 border-t border-line">
                    <div>
                        <label for="tfa-confirm-code" class="block text-xs font-medium text-fg-secondary mb-1">
                            2. Enter the 6-digit code from your app
                        </label>
                        <input
                            id="tfa-confirm-code"
                            v-model="verifyCode"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="9"
                            required
                            placeholder="123456"
                            class="input-field max-w-45 font-mono tracking-[0.25em] text-center"
                        />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn-primary" :disabled="busy">
                            {{ busy ? 'Verifying...' : 'Verify and enable' }}
                        </button>
                        <button type="button" class="btn-secondary" @click="resetFlow">Cancel</button>
                    </div>
                </form>
            </div>

            <!-- One-time recovery codes reveal -->
            <div v-else-if="step === 'recovery-codes'" class="space-y-3 rounded-xl border border-accent/40 bg-accent-soft/30 p-4">
                <div>
                    <p class="text-xs font-semibold text-fg">Save your backup recovery codes</p>
                    <p class="text-xs text-fg-secondary mt-0.5">
                        Store these somewhere safe. Each code works once if you lose your phone, and they will not be shown again.
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-2 rounded-lg border border-line bg-surface p-3 font-mono text-xs text-fg">
                    <div v-for="code in recoveryCodes" :key="code" class="px-2 py-1 rounded bg-canvas/70 text-center select-all">
                        {{ code }}
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn-secondary text-xs!" @click="copyRecoveryCodes">
                        <Check v-if="copiedCodes" class="w-3.5 h-3.5 text-accent" aria-hidden="true" />
                        <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        {{ copiedCodes ? 'Copied' : 'Copy all' }}
                    </button>
                    <button type="button" class="btn-secondary text-xs!" @click="downloadRecoveryCodes">
                        <Download class="w-3.5 h-3.5" aria-hidden="true" />
                        Download .txt
                    </button>
                    <button type="button" class="btn-primary text-xs! ml-auto" @click="recoveryCodes = []; resetFlow()">
                        I saved these codes
                    </button>
                </div>
            </div>

            <!-- Enabled idle state -->
            <div v-else-if="enabled && step === 'idle'" class="space-y-3">
                <p class="text-xs text-fg-secondary">
                    Your account asks for a 6-digit authenticator code whenever you sign in.
                    <span class="font-medium text-fg">{{ remainingCodes }}</span> backup recovery {{ remainingCodes === 1 ? 'code' : 'codes' }} remaining.
                </p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn-secondary text-xs!" @click="step = 'regen'">
                        <RefreshCw class="w-3.5 h-3.5" aria-hidden="true" />
                        New recovery codes
                    </button>
                    <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-medium tone-danger hover:opacity-90 transition inline-flex items-center gap-1.5" @click="step = 'disable'">
                        <ShieldOff class="w-3.5 h-3.5" aria-hidden="true" />
                        Turn off 2FA
                    </button>
                </div>
            </div>

            <!-- Regenerate recovery codes confirm -->
            <form v-else-if="step === 'regen'" @submit.prevent="regenerateCodes" class="space-y-3 rounded-xl border border-line bg-canvas/60 p-4">
                <p class="text-xs text-fg-secondary">Generate 8 new backup codes. Your existing recovery codes will stop working immediately.</p>
                <div>
                    <label for="tfa-regen-pwd" class="block text-xs font-medium text-fg-secondary mb-1">Current password</label>
                    <input id="tfa-regen-pwd" v-model="password" type="password" required autocomplete="current-password" class="input-field" />
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn-primary" :disabled="busy">
                        {{ busy ? 'Generating...' : 'Generate new codes' }}
                    </button>
                    <button type="button" class="btn-secondary" @click="resetFlow">Cancel</button>
                </div>
            </form>

            <!-- Disable 2FA confirm -->
            <form v-else-if="step === 'disable'" @submit.prevent="disableTwoFactor" class="space-y-3 rounded-xl border border-line bg-canvas/60 p-4">
                <p class="text-xs text-fg-secondary">Enter your password to turn off two-factor authentication.</p>
                <div>
                    <label for="tfa-disable-pwd" class="block text-xs font-medium text-fg-secondary mb-1">Current password</label>
                    <input id="tfa-disable-pwd" v-model="password" type="password" required autocomplete="current-password" class="input-field" />
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="rounded-lg px-3.5 py-2 text-xs font-semibold tone-danger hover:opacity-90 transition" :disabled="busy">
                        {{ busy ? 'Turning off...' : 'Confirm turn off' }}
                    </button>
                    <button type="button" class="btn-secondary" @click="resetFlow">Cancel</button>
                </div>
            </form>
        </template>
    </div>
</template>
