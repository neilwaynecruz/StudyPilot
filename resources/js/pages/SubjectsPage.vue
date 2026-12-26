<script setup>
import { ref, onMounted } from 'vue';
import { BookOpen, Plus, Pencil, Trash2, Clock, FileText, ArrowRight, User, Archive, RotateCcw } from 'lucide-vue-next';
import api, { extractErrorMessage } from '@/lib/api';
import { useAppStore } from '@/stores/app';
import { useSyncRefresh } from '@/composables/useLiveSync';
import { useAuthStore } from '@/stores/auth';
import { SUBJECT_COLORS, healthBarColor } from '@/lib/format';
import ModalDialog from '@/components/ModalDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';

const app = useAppStore();
const auth = useAuthStore();

const subjects = ref([]);
const loading = ref(true);
const modalOpen = ref(false);
const saving = ref(false);
const editingId = ref(null);
const formError = ref('');

const deleteTarget = ref(null);
const deleting = ref(false);
const archiveTarget = ref(null);
const archiving = ref(false);
const showArchived = ref(false);
const form = ref(emptyForm());

function emptyForm() {
    return {
        name: '',
        code: '',
        instructor: '',
        schedule: '',
        difficulty_level: 'Moderate',
        color: SUBJECT_COLORS[0],
        semester: auth.user?.semester || '1st Semester 2026-2027',
        description: '',
    };
}

function openCreate() {
    editingId.value = null;
    formError.value = '';
    form.value = emptyForm();
    modalOpen.value = true;
}

function openEdit(subject) {
    editingId.value = subject.id;
    formError.value = '';
    form.value = {
        name: subject.name,
        code: subject.code,
        instructor: subject.instructor || '',
        schedule: subject.schedule || '',
        difficulty_level: subject.difficulty_level,
        color: subject.color,
        semester: subject.semester,
        description: subject.description || '',
    };
    modalOpen.value = true;
}

async function fetchSubjects(silent = false) {
    if (!showArchived.value && app.subjectsLoaded) {
        subjects.value = app.subjects;
        loading.value = false;
    } else if (!silent || subjects.value.length === 0) {
        loading.value = true;
    }
    try {
        const { data } = await api.get('/subjects', { params: showArchived.value ? { archived: 1 } : {} });
        subjects.value = data.data;
        if (!showArchived.value) app.setSubjects(data.data);
    } catch {
        if (subjects.value.length === 0) app.toast('Failed to load subjects.', 'error');
    } finally {
        loading.value = false;
    }
}

async function confirmArchive() {
    if (!archiveTarget.value) return;
    archiving.value = true;
    try {
        const { data } = await api.post(`/subjects/${archiveTarget.value.id}/archive`);
        app.toast(data.message);
        archiveTarget.value = null;
        app.invalidateSubjects();
        await fetchSubjects();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not archive subject.'), 'error');
    } finally {
        archiving.value = false;
    }
}

async function restoreSubject(subject) {
    try {
        const { data } = await api.post(`/subjects/${subject.id}/restore`);
        app.toast(data.message);
        app.invalidateSubjects();
        await fetchSubjects();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not restore subject.'), 'error');
    }
}

async function save() {
    saving.value = true;
    formError.value = '';
    try {
        if (editingId.value) {
            await api.put(`/subjects/${editingId.value}`, form.value);
            app.toast('Subject updated.');
        } else {
            await api.post('/subjects', form.value);
            app.toast('Subject added.');
        }
        modalOpen.value = false;
        await fetchSubjects();
    } catch (e) {
        formError.value = extractErrorMessage(e, 'Could not save subject.');
    } finally {
        saving.value = false;
    }
}

async function confirmDelete() {
    if (!deleteTarget.value) return;
    deleting.value = true;
    try {
        await api.delete(`/subjects/${deleteTarget.value.id}`);
        app.toast(`Deleted ${deleteTarget.value.name}.`);
        deleteTarget.value = null;
        app.invalidateSubjects();
        await fetchSubjects();
    } catch (e) {
        app.toast(extractErrorMessage(e, 'Could not delete subject.'), 'error');
    } finally {
        deleting.value = false;
    }
}

onMounted(() => fetchSubjects(false));
useSyncRefresh(['subjects', 'tasks', 'reviewers', 'sessions', 'learning'], () => fetchSubjects(true));
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-[var(--section-gap)]">
            <div>
                <h1 class="page-title text-fg">Subjects</h1>
                <p class="text-sm text-fg-secondary mt-0.5">Organize your classes and see which subjects need attention.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                <button
                    type="button"
                    class="btn-secondary !py-2 !text-xs"
                    @click="showArchived = !showArchived; fetchSubjects()"
                >
                    <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ showArchived ? 'View active' : 'View archived' }}
                </button>
                <button v-if="!showArchived" type="button" class="btn-primary" @click="openCreate">
                    <Plus class="w-4 h-4" aria-hidden="true" />
                    Add subject
                </button>
            </div>
        </div>

        <LoadingSkeleton v-if="loading" layout="list" label="Loading subjects…" :rows="2" />

        <EmptyState
            v-else-if="subjects.length === 0"
            :icon="showArchived ? Archive : BookOpen"
            :title="showArchived ? 'No archived subjects' : 'No subjects yet'"
            :description="showArchived ? 'Archived courses appear here so you can review history or restore them anytime.' : 'Add your first subject to organize tasks, reviewers, and study hours.'"
        >
            <template v-if="!showArchived" #action>
                <button type="button" class="btn-primary" @click="openCreate">
                    <Plus class="w-4 h-4" aria-hidden="true" />
                    Add your first subject
                </button>
            </template>
        </EmptyState>

        <div v-else class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            <article v-for="subject in subjects" :key="subject.id" class="panel-interactive p-5 flex flex-col">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="w-2.5 h-9 rounded-full shrink-0" :style="{ backgroundColor: subject.color }" aria-hidden="true" />
                        <div class="min-w-0">
                            <span class="font-mono text-[11px] text-fg-muted">{{ subject.code }} · {{ subject.difficulty_level }}</span>
                            <router-link :to="`/subjects/${subject.id}`" class="block font-display font-semibold text-base text-fg hover:text-accent transition truncate">
                                {{ subject.name }}
                            </router-link>
                        </div>
                    </div>
                    <div class="flex items-center gap-0.5 shrink-0">
                        <button v-if="subject.is_archived" type="button" @click="restoreSubject(subject)" class="p-1.5 rounded-lg text-accent hover:bg-subtle" :aria-label="`Restore ${subject.name}`" title="Restore subject">
                            <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <template v-else>
                            <button type="button" @click="openEdit(subject)" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle" :aria-label="`Edit ${subject.name}`">
                                <Pencil class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                            <button type="button" @click="archiveTarget = subject" class="p-1.5 rounded-lg text-fg-muted hover:text-fg hover:bg-subtle" :aria-label="`Archive ${subject.name}`" title="Archive subject">
                                <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                            </button>
                        </template>
                        <button type="button" @click="deleteTarget = subject" class="p-1.5 rounded-lg text-fg-muted hover:text-red-500 hover:bg-subtle" :aria-label="`Delete ${subject.name}`">
                            <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <!-- Health bar -->
                <div class="mt-5">
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <span class="text-xs text-fg-muted">Subject progress</span>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-semibold text-fg">{{ subject.health.score === null ? '—' : `${subject.health.score}%` }}</span>
                            <StatusBadge :label="subject.health.label" />
                        </div>
                    </div>
                    <div class="h-1.5 rounded-full bg-muted overflow-hidden">
                        <div class="h-full rounded-full transition-all duration-500" :style="{ width: `${subject.health.score ?? 0}%`, backgroundColor: healthBarColor(subject.health.label) }" />
                    </div>
                    <p class="text-xs text-fg-muted mt-2 leading-relaxed">{{ subject.health.explanation }}</p>
                </div>

                <!-- Compact inline metrics -->
                <div class="mt-4 pt-3 border-t border-line flex items-center justify-between text-xs text-fg-secondary">
                    <span><strong class="text-fg">{{ subject.health.metrics.pending_tasks }}</strong> pending</span>
                    <span><strong class="text-fg">{{ subject.health.metrics.study_hours_total }}h</strong> studied</span>
                    <span>
                        <strong :class="(subject.topics_summary?.needs_practice || 0) > 0 ? 'text-[var(--tone-orange-fg)]' : 'text-fg'">
                            {{ subject.topics_summary?.total ?? 0 }}
                        </strong>
                        topics<template v-if="subject.topics_summary?.needs_practice"> ({{ subject.topics_summary.needs_practice }} need practice)</template>
                    </span>
                </div>

                <div v-if="subject.instructor || subject.schedule" class="mt-3 space-y-1 text-xs text-fg-muted">
                    <div v-if="subject.instructor" class="flex items-center gap-1.5 truncate"><User class="w-3.5 h-3.5 shrink-0" aria-hidden="true" /> {{ subject.instructor }}</div>
                    <div v-if="subject.schedule" class="flex items-center gap-1.5 truncate"><Clock class="w-3.5 h-3.5 shrink-0" aria-hidden="true" /> {{ subject.schedule }}</div>
                </div>

                <div class="mt-auto pt-4 flex items-center justify-between text-xs">
                    <span class="inline-flex items-center gap-1 text-fg-muted"><FileText class="w-3.5 h-3.5" aria-hidden="true" /> {{ subject.health.metrics.reviewer_count }} reviewers</span>
                    <router-link :to="`/subjects/${subject.id}`" class="font-medium text-accent hover:underline inline-flex items-center gap-1">
                        Open <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                    </router-link>
                </div>
            </article>
        </div>

        <ModalDialog
            :open="modalOpen"
            :title="editingId ? 'Edit subject' : 'New subject'"
            @close="modalOpen = false"
        >
            <div v-if="formError" role="alert" class="mb-4 rounded-lg tone-danger px-3.5 py-2.5 text-xs font-medium">
                {{ formError }}
            </div>
            <form id="subject-form" @submit.prevent="save" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label for="sub-name" class="block text-xs font-medium text-fg-secondary mb-1.5">Subject name</label>
                        <input id="sub-name" v-model="form.name" type="text" required placeholder="Database Management" class="input-field" />
                    </div>
                    <div>
                        <label for="sub-code" class="block text-xs font-medium text-fg-secondary mb-1.5">Code</label>
                        <input id="sub-code" v-model="form.code" type="text" required placeholder="IT 301" class="input-field font-mono" />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="sub-diff" class="block text-xs font-medium text-fg-secondary mb-1.5">Difficulty</label>
                        <select id="sub-diff" v-model="form.difficulty_level" required class="input-field">
                            <option>Easy</option>
                            <option>Moderate</option>
                            <option>Hard</option>
                        </select>
                    </div>
                    <div>
                        <label for="sub-sem" class="block text-xs font-medium text-fg-secondary mb-1.5">Semester</label>
                        <input id="sub-sem" v-model="form.semester" type="text" required class="input-field" />
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="sub-inst" class="block text-xs font-medium text-fg-secondary mb-1.5">Instructor (optional)</label>
                        <input id="sub-inst" v-model="form.instructor" type="text" class="input-field" />
                    </div>
                    <div>
                        <label for="sub-sched" class="block text-xs font-medium text-fg-secondary mb-1.5">Schedule (optional)</label>
                        <input id="sub-sched" v-model="form.schedule" type="text" placeholder="Mon / Wed · 9:00 AM" class="input-field" />
                    </div>
                </div>
                <div>
                    <span class="block text-xs font-medium text-fg-secondary mb-1.5">Color tag <span class="required-mark" aria-hidden="true">*</span><span class="sr-only"> (required)</span></span>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="c in SUBJECT_COLORS"
                            :key="c"
                            type="button"
                            @click="form.color = c"
                            class="w-7 h-7 rounded-full transition ring-offset-2 ring-offset-surface"
                            :class="form.color === c ? 'ring-2 ring-fg scale-105' : 'hover:scale-105'"
                            :style="{ backgroundColor: c }"
                            :aria-label="`Select color ${c}`"
                        />
                    </div>
                </div>
                <div>
                    <label for="sub-desc" class="block text-xs font-medium text-fg-secondary mb-1.5">Description (optional)</label>
                    <textarea id="sub-desc" v-model="form.description" rows="2" class="input-field" />
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn-secondary" @click="modalOpen = false">Cancel</button>
                <button type="submit" form="subject-form" :disabled="saving" class="btn-primary">
                    {{ saving ? 'Saving...' : editingId ? 'Save changes' : 'Add subject' }}
                </button>
            </template>
        </ModalDialog>

        <ConfirmDialog
            :open="Boolean(archiveTarget)"
            title="Archive subject"
            :message="archiveTarget ? `Archiving ${archiveTarget.name} preserves all historical tasks, reviewers, and study sessions, excludes it from active scheduling, and cancels ${archiveTarget.future_blocks_count || 0} future scheduled study block(s). Continue?` : ''"
            confirm-label="Archive"
            :loading="archiving"
            @cancel="archiveTarget = null"
            @confirm="confirmArchive"
        />

        <ConfirmDialog
            :open="Boolean(deleteTarget)"
            title="Delete subject"
            :message="deleteTarget ? `Deleting ${deleteTarget.name} permanently removes all its tasks, reviewers, and study sessions. Consider archiving instead. Continue?` : ''"
            :loading="deleting"
            @cancel="deleteTarget = null"
            @confirm="confirmDelete"
        />
    </div>
</template>
