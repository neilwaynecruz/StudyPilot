<script setup>
import { ref } from 'vue';
import { CheckCircle2, Lock, AlertCircle } from 'lucide-vue-next';
import ModalDialog from './ModalDialog.vue';
import { formatMinutes } from '@/lib/format';

defineProps({
    open: { type: Boolean, default: false },
    plan: { type: Object, default: null },
    hasEdits: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    errorMessage: { type: String, default: '' },
});

const emit = defineEmits(['close', 'confirm']);

const note = ref('');

function submit() {
    emit('confirm', note.value.trim());
}
</script>

<template>
    <ModalDialog
        :open="open"
        title="Review & apply recovery plan"
        :subtitle="plan ? `${plan.strategy_label} · ${plan.period_start} to ${plan.period_end}` : ''"
        max-width="max-w-lg"
        @close="emit('close')"
    >
        <div v-if="plan" class="space-y-4">
            <div v-if="errorMessage" role="alert" class="rounded-lg tone-danger px-3.5 py-2.5 text-xs">
                {{ errorMessage }}
            </div>

            <div class="rounded-xl bg-canvas/70 border border-line p-4 space-y-2.5 text-xs text-fg-secondary">
                <div class="flex items-start gap-2">
                    <CheckCircle2 class="w-4 h-4 text-accent shrink-0 mt-0.5" aria-hidden="true" />
                    <span>
                        Schedules <strong class="text-fg">{{ plan.metrics.blocks_count }}</strong> recovery/review block(s)
                        ({{ formatMinutes(plan.metrics.planned_new_minutes) }})
                        <span v-if="hasEdits" class="text-accent font-medium">including your time adjustments</span>
                        and marks <strong class="text-fg">{{ plan.metrics.missed_addressed_count + plan.metrics.replaced_unlocked_count }}</strong>
                        missed or unlocked block(s) as rescheduled.
                    </span>
                </div>

                <div class="flex items-start gap-2">
                    <Lock class="w-4 h-4 text-accent shrink-0 mt-0.5" aria-hidden="true" />
                    <span>
                        Keeps all <strong class="text-fg">{{ plan.metrics.preserved_locked_count }}</strong> locked/manual blocks and all completed study sessions untouched.
                    </span>
                </div>

                <div v-if="plan.metrics.unallocated_minutes > 0" class="flex items-start gap-2 text-[var(--tone-warn-fg)]">
                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                    <span>
                        <strong>{{ formatMinutes(plan.metrics.unallocated_minutes) }}</strong> of work still exceeds available windows before deadlines — you can add availability in Settings anytime.
                    </span>
                </div>
            </div>

            <div>
                <label for="recovery-note-input" class="block text-xs font-medium text-fg-secondary mb-1">Optional note for your recovery history</label>
                <input
                    id="recovery-note-input"
                    v-model="note"
                    type="text"
                    maxlength="500"
                    placeholder="e.g., Shifted missed Tuesday blocks after lab overrun"
                    class="input-field text-xs"
                />
            </div>
        </div>

        <template #footer>
            <button type="button" class="btn-secondary" :disabled="loading" @click="emit('close')">Keep current schedule</button>
            <button type="button" class="btn-primary" :disabled="loading" @click="submit">
                {{ loading ? 'Applying…' : 'Apply recovery plan' }}
            </button>
        </template>
    </ModalDialog>
</template>
