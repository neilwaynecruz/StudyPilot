<script setup>
import { ref, computed } from 'vue';
import { Lock, AlertCircle, Pencil, Check, RotateCcw, CalendarDays } from 'lucide-vue-next';
import { formatClockRange, formatMinutes, formatShortDate } from '@/lib/format';

const props = defineProps({
    plan: { type: Object, required: true },
    editedBlocks: { type: Array, default: null },
});

const emit = defineEmits(['update:editedBlocks', 'reset-edits']);

const editingIdx = ref(null);
const editStartTime = ref('19:00');
const editDuration = ref(45);

const activeBlocks = computed(() => props.editedBlocks ?? props.plan?.proposed_blocks ?? []);

const hasEdits = computed(() => props.editedBlocks !== null);

const groupedProposed = computed(() => {
    const map = {};
    activeBlocks.value.forEach((b, idx) => {
        const d = b.date || String(b.scheduled_start || '').slice(0, 10);
        if (!map[d]) map[d] = [];
        map[d].push({ ...b, _idx: idx });
    });
    return Object.entries(map).sort(([a], [b]) => a.localeCompare(b));
});

function startEdit(block) {
    editingIdx.value = block._idx;
    const match = /(?:^|[T ])(\d{2}:\d{2})/.exec(block.scheduled_start || '');
    editStartTime.value = match ? match[1] : '19:00';
    editDuration.value = Number(block.planned_minutes) || 45;
}

function saveEdit(block) {
    const clone = activeBlocks.value.map((b) => ({ ...b }));
    const dateStr = block.date || String(block.scheduled_start || '').slice(0, 10);
    const startStr = `${dateStr} ${editStartTime.value}:00`;
    const mins = Math.max(10, Math.min(240, Number(editDuration.value) || 45));

    const [hh, mm] = editStartTime.value.split(':').map(Number);
    const endTotal = Math.min(1439, hh * 60 + mm + mins);
    const endH = String(Math.floor(endTotal / 60)).padStart(2, '0');
    const endM = String(endTotal % 60).padStart(2, '0');

    clone[block._idx] = {
        ...clone[block._idx],
        scheduled_start: startStr,
        scheduled_end: `${dateStr} ${endH}:${endM}:00`,
        planned_minutes: mins,
        reason: 'Adjusted time before approval.',
    };

    emit('update:editedBlocks', clone);
    editingIdx.value = null;
}

function barWidth(mins, cap) {
    const maxRef = Math.max(cap || 60, mins || 0, 60);
    return `${Math.min(100, Math.round((mins / maxRef) * 100))}%`;
}
</script>

<template>
    <div class="space-y-5">
        <!-- Daily Workload Before vs After -->
        <section v-if="plan.daily_comparison?.length" class="panel p-5 space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="font-display text-sm font-semibold text-fg">Daily workload comparison</h3>
                    <p class="text-xs text-fg-muted">Original scheduled load versus this proposed recovery plan against your open capacity.</p>
                </div>
                <div class="flex items-center gap-3 text-[11px] text-fg-muted">
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2 rounded-xs bg-muted" /> Original</span>
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2 rounded-xs bg-[var(--brand-accent)]" /> Proposed</span>
                </div>
            </div>

            <div class="space-y-2.5">
                <div
                    v-for="day in plan.daily_comparison"
                    :key="day.date"
                    class="grid grid-cols-12 items-center gap-2 text-xs"
                >
                    <div class="col-span-3 sm:col-span-2 font-mono text-[11px] text-fg-secondary truncate">
                        {{ formatShortDate(day.date) }}
                    </div>
                    <div class="col-span-6 sm:col-span-7 space-y-1">
                        <div class="h-1.5 rounded-full bg-canvas border border-line overflow-hidden">
                            <div class="h-full rounded-full bg-muted" :style="{ width: barWidth(day.original_minutes, day.usable_capacity_minutes) }" />
                        </div>
                        <div class="h-2 rounded-full bg-canvas border border-line overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all duration-200"
                                :style="{
                                    width: barWidth(day.proposed_total_minutes, day.usable_capacity_minutes),
                                    backgroundColor: day.usable_capacity_minutes > 0 && day.proposed_total_minutes > day.usable_capacity_minutes
                                        ? 'var(--accent-apricot)'
                                        : 'var(--brand-accent)',
                                }"
                            />
                        </div>
                    </div>
                    <div class="col-span-3 text-right font-mono text-[11px] text-fg-muted">
                        <span class="text-fg font-semibold">{{ formatMinutes(day.proposed_total_minutes) }}</span>
                        <span class="hidden sm:inline"> / {{ formatMinutes(day.usable_capacity_minutes) }}</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Proposed Blocks & Inline Edits -->
        <section class="panel overflow-hidden">
            <div class="px-5 py-4 border-b border-line flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="font-display text-base font-semibold text-fg flex items-center gap-2">
                        <CalendarDays class="w-4 h-4 text-accent" aria-hidden="true" />
                        Proposed schedule ({{ activeBlocks.length }} {{ activeBlocks.length === 1 ? 'block' : 'blocks' }})
                    </h3>
                    <p class="text-xs text-fg-muted mt-0.5">Review or adjust individual times before approving. Nothing changes until you apply.</p>
                </div>
                <button
                    v-if="hasEdits"
                    type="button"
                    class="btn-ghost !text-xs text-accent"
                    @click="editingIdx = null; emit('reset-edits')"
                >
                    <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" /> Reset edits
                </button>
            </div>

            <div v-if="groupedProposed.length === 0" class="px-5 py-8 text-center text-xs text-fg-muted">
                No new blocks could be scheduled inside your open availability for this period.
            </div>

            <div v-else class="divide-y divide-line">
                <div v-for="[dateStr, dayBlocks] in groupedProposed" :key="dateStr" class="p-4 sm:px-5 space-y-2.5">
                    <div class="text-xs font-semibold text-fg-secondary font-mono">{{ formatShortDate(dateStr) }}</div>
                    <ul class="space-y-2">
                        <li
                            v-for="b in dayBlocks"
                            :key="`${b._idx}-${b.scheduled_start}`"
                            class="rounded-xl border border-line bg-canvas/55 px-3.5 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                        >
                            <div class="min-w-0 flex items-start gap-2.5">
                                <span
                                    class="w-2 h-2 rounded-full shrink-0 mt-1.5"
                                    :style="{ backgroundColor: b.subject?.color || 'var(--brand-accent)' }"
                                    aria-hidden="true"
                                />
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-medium text-fg">{{ b.task_title || b.subject?.name || 'Study session' }}</span>
                                        <span class="rounded-md px-1.5 py-0.5 text-[10.5px] font-medium" :class="b.block_type === 'review' ? 'tone-review' : 'tone-safe'">
                                            {{ b.block_type === 'review' ? 'Recall review' : 'Recovery' }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-fg-muted mt-0.5">
                                        <span class="font-mono text-fg-secondary">{{ formatClockRange(b.scheduled_start, b.scheduled_end) }}</span>
                                        · {{ formatMinutes(b.planned_minutes) }}
                                        <span v-if="b.subject?.code"> · {{ b.subject.code }}</span>
                                    </div>
                                    <p v-if="b.reason" class="text-[11px] text-fg-muted mt-0.5 leading-relaxed">{{ b.reason }}</p>
                                </div>
                            </div>

                            <div v-if="editingIdx === b._idx" class="flex flex-wrap items-center gap-1.5 shrink-0">
                                <input
                                    v-model="editStartTime"
                                    type="time"
                                    aria-label="Start time"
                                    class="input-field !w-auto !py-1 !px-2 text-xs font-mono"
                                />
                                <input
                                    v-model.number="editDuration"
                                    type="number"
                                    min="10"
                                    max="240"
                                    step="5"
                                    aria-label="Duration in minutes"
                                    class="input-field !w-20 !py-1 !px-2 text-xs font-mono"
                                />
                                <button type="button" class="btn-primary !py-1 !px-2.5 !text-xs" @click="saveEdit(b)">
                                    <Check class="w-3.5 h-3.5" aria-hidden="true" />
                                </button>
                            </div>
                            <button
                                v-else
                                type="button"
                                class="btn-ghost !text-xs shrink-0 self-start sm:self-center"
                                :aria-label="`Adjust time for ${b.task_title || 'block'}`"
                                @click="startEdit(b)"
                            >
                                <Pencil class="w-3.5 h-3.5" aria-hidden="true" /> Adjust
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- Preserved Locked Blocks + Unscheduled Shortfalls -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <section class="panel p-4 space-y-2.5">
                <div class="flex items-center gap-2 text-xs font-semibold text-fg">
                    <Lock class="w-3.5 h-3.5 text-accent" aria-hidden="true" />
                    Unchanged locked &amp; manual blocks ({{ plan.preserved_blocks?.length || 0 }})
                </div>
                <p v-if="!plan.preserved_blocks?.length" class="text-xs text-fg-muted">
                    No locked or manual blocks in this period.
                </p>
                <ul v-else class="space-y-1.5 text-xs">
                    <li v-for="lb in plan.preserved_blocks" :key="lb.id" class="flex items-center justify-between gap-2 text-fg-secondary">
                        <span class="truncate">{{ lb.task?.title || lb.subject?.name }}</span>
                        <span class="font-mono text-[11px] text-fg-muted shrink-0">{{ formatShortDate(lb.date) }} · {{ formatMinutes(lb.planned_minutes) }}</span>
                    </li>
                </ul>
            </section>

            <section class="panel p-4 space-y-2.5">
                <div class="flex items-center gap-2 text-xs font-semibold text-fg">
                    <AlertCircle class="w-3.5 h-3.5 text-[var(--tone-warn-fg)]" aria-hidden="true" />
                    Unscheduled remaining work ({{ plan.unallocated_tasks?.length || 0 }})
                </div>
                <p v-if="!plan.unallocated_tasks?.length" class="text-xs text-[var(--tone-safe-fg)]">
                    All estimated remaining tasks fit within this recovery proposal.
                </p>
                <ul v-else class="space-y-2 text-xs">
                    <li v-for="u in plan.unallocated_tasks" :key="u.task_id" class="rounded-lg tone-warn px-3 py-2">
                        <div class="font-semibold">{{ u.title }} ({{ formatMinutes(u.unallocated_minutes) }} left)</div>
                        <p class="text-[11px] mt-0.5 opacity-90">{{ u.reason }}</p>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
