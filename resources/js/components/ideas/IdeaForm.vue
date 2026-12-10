<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { UiButton, UiCard, UiField, UiFileUpload, UiInput, UiTextarea } from '@/components/ui';
import OrgCascadeFields from './OrgCascadeFields.vue';
import AttachmentList from './AttachmentList.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useLocale } from '@/composables/useLocale';
import { cx, initials, number } from '@/lib/format';
import type { EmployeeInfo, IdeaAttachment, IdeaFormValues } from './types';

const props = defineProps<{
    /** URL tujuan submit. */
    action: string;
    method: 'post' | 'put';
    values: IdeaFormValues;
    employee: EmployeeInfo;
    businessUnits: string[];
    attachments?: IdeaAttachment[];
    /** URL hapus lampiran yang sudah tersimpan (mode edit). */
    ideaId?: number;
}>();

/**
 * Satu form, dua aksi: "Save as Draft" dan "Submit Idea". Nilai `action` yang
 * membedakannya — sama seperti tombol bernama di versi Blade, karena server
 * membaca `action` untuk menentukan status dan ketatnya validasi.
 */
const form = useForm<IdeaFormValues & { action: 'draft' | 'submit'; attachments: File[] }>({
    ...props.values,
    action: 'draft',
    attachments: [],
});

const { confirm } = useConfirm();
const { t } = useLocale();

const submit = async (action: 'draft' | 'submit'): Promise<void> => {
    if (action === 'submit') {
        const ok = await confirm({
            title: t.value.ideas.submitTitle,
            message: t.value.ideas.submitMessage,
            confirmLabel: t.value.ideas.submitConfirm,
        });

        if (!ok) {
            return;
        }
    }

    form.action = action;

    // Inertia mengirim multipart saat ada File; method spoofing diurus `_method`.
    form.transform((data) => ({ ...data, _method: props.method }));
    form.post(props.action, { forceFormData: true, preserveScroll: true });
};

const busy = computed(() => form.processing);

/** Batas panjang -- sama dengan aturan validasi di IdeaController. */
const LIMITS = { idea_name: 255, problem: 5000, description: 10000, expected_outcome: 5000 } as const;

type LimitedField = keyof typeof LIMITS;

const length = (field: LimitedField): number => (form[field] ?? '').length;

/** Penghitung karakter; berubah warna mendekati dan melewati batas. */
const counterClass = (field: LimitedField): string => {
    const ratio = length(field) / LIMITS[field];

    return cx(
        'mt-1 text-right text-[0.6875rem] tabular-nums',
        ratio > 1 ? 'font-semibold text-danger' : ratio > 0.9 ? 'text-warning-ink' : 'text-ink-subtle',
    );
};

/** Alur setelah Submit, ditampilkan di panel samping supaya pengaju tahu jalannya. */
const flow = computed(() => {
    const f = t.value.ideas.form;

    return [
        { label: f.flowDraft, hint: f.flowDraftHint },
        { label: f.flowSubmitted, hint: f.flowSubmittedHint },
        { label: f.flowReview, hint: f.flowReviewHint },
        { label: f.flowApproved, hint: f.flowApprovedHint },
    ];
});

const tips = computed(() => {
    const f = t.value.ideas.form;

    return [f.tip1, f.tip2, f.tip3, f.tip4];
});

const submitterLine = computed(() =>
    [props.employee.department, props.employee.business_unit].filter(Boolean).join(' · '),
);

/**
 * Validasi lampiran datang per indeks (`attachments.0`, `attachments.1`, …),
 * yang tidak muat di tipe error useForm. Cukup tampilkan yang pertama.
 */
const attachmentError = computed<string | undefined>(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return Object.entries(errors).find(([key]) => key.startsWith('attachments'))?.[1];
});
</script>

<template>
    <!--
        Dua kolom: isian di kiri (tiga bagian bernomor, lalu tombol aksi di
        paling bawah), panel samping di kanan berisi identitas pengaju, alur
        setelah Submit, dan tips. Di layar sempit panel turun ke bawah form.
        Kartu "Employee Information" yang dulu ada di atas dihapus: datanya
        tidak bisa diubah dan cukup diringkas satu baris di panel samping.
    -->
    <form class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]" @submit.prevent="submit('draft')">
        <div class="min-w-0 space-y-5">
            <!-- 1. Ide -->
            <UiCard>
                <template #header>
                    <div class="flex items-start gap-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-bold text-white">1</span>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold text-ink">{{ t.ideas.form.sectionIdea }}</h2>
                            <p class="mt-0.5 text-xs text-ink-subtle">{{ t.ideas.form.sectionIdeaHint }}</p>
                        </div>
                    </div>
                </template>

                <div class="space-y-5">
                    <UiField :label="t.ideas.ideaName" required :error="form.errors.idea_name">
                        <UiInput v-model="form.idea_name" :placeholder="t.ideas.ideaNamePlaceholder" />
                        <p :class="counterClass('idea_name')">{{ number(length('idea_name')) }} / {{ number(LIMITS.idea_name) }}</p>
                    </UiField>

                    <UiField :label="t.ideas.problem" required :error="form.errors.problem" :hint="t.ideas.problemHint">
                        <UiTextarea v-model="form.problem" :rows="4" :maxlength="LIMITS.problem" :placeholder="t.ideas.form.problemPlaceholder" />
                        <p :class="counterClass('problem')">{{ number(length('problem')) }} / {{ number(LIMITS.problem) }}</p>
                    </UiField>

                    <UiField
                        :label="t.ideas.descriptionLabel"
                        required
                        :error="form.errors.description"
                        :hint="t.ideas.descriptionHint"
                    >
                        <UiTextarea
                            v-model="form.description"
                            :rows="5"
                            :maxlength="LIMITS.description"
                            :placeholder="t.ideas.form.descriptionPlaceholder"
                        />
                        <p :class="counterClass('description')">{{ number(length('description')) }} / {{ number(LIMITS.description) }}</p>
                    </UiField>

                    <UiField
                        :label="t.ideas.expectedOutcome"
                        required
                        :error="form.errors.expected_outcome"
                        :hint="t.ideas.expectedOutcomeHint"
                    >
                        <UiTextarea
                            v-model="form.expected_outcome"
                            :rows="3"
                            :maxlength="LIMITS.expected_outcome"
                            :placeholder="t.ideas.form.outcomePlaceholder"
                        />
                        <p :class="counterClass('expected_outcome')">
                            {{ number(length('expected_outcome')) }} / {{ number(LIMITS.expected_outcome) }}
                        </p>
                    </UiField>
                </div>
            </UiCard>

            <!-- 2. Organisasi tujuan -->
            <UiCard>
                <template #header>
                    <div class="flex items-start gap-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-bold text-white">2</span>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold text-ink">{{ t.ideas.form.sectionTarget }}</h2>
                            <p class="mt-0.5 text-xs text-ink-subtle">{{ t.ideas.form.sectionTargetHint }}</p>
                        </div>
                    </div>
                </template>

                <OrgCascadeFields
                    v-model:business-unit="form.business_unit"
                    v-model:department="form.department"
                    v-model:company="form.company"
                    v-model:location="form.location"
                    :business-units="businessUnits"
                    :errors="form.errors"
                />
            </UiCard>

            <!-- 3. Dokumen pendukung -->
            <UiCard>
                <template #header>
                    <div class="flex items-start gap-3">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-neutral-soft text-xs font-bold text-ink-muted">3</span>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold text-ink">
                                {{ t.ideas.form.sectionDocs }}
                                <span class="ml-1 text-xs font-normal text-ink-subtle">({{ t.common.optional }})</span>
                            </h2>
                            <p class="mt-0.5 text-xs text-ink-subtle">{{ t.ideas.form.sectionDocsHint }}</p>
                        </div>
                    </div>
                </template>

                <AttachmentList
                    v-if="attachments?.length && ideaId"
                    :attachments="attachments"
                    :idea-id="ideaId"
                    class="mb-3"
                />

                <UiFileUpload v-model="form.attachments" :error="attachmentError" />
            </UiCard>

            <!-- Aksi di BAWAH, setelah semua isian: pengaju diminta membaca
                 ulang seluruh isiannya sebelum Submit atau Save as Draft. -->
            <div
                class="flex flex-col-reverse gap-3 rounded-card border border-line bg-surface px-5 py-4 shadow-card sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-xs text-ink-subtle">{{ t.ideas.form.draftHint }}</p>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <UiButton variant="ghost" :href="route('ideas.index')">{{ t.common.cancel }}</UiButton>
                    <UiButton variant="secondary" :loading="busy && form.action === 'draft'" @click="submit('draft')">
                        {{ t.ideas.saveAsDraft }}
                    </UiButton>
                    <UiButton :loading="busy && form.action === 'submit'" @click="submit('submit')">
                        {{ t.ideas.submitIdea }}
                    </UiButton>
                </div>
            </div>
        </div>

        <!-- Panel samping: identitas pengaju dan panduan, ikut gulir halaman
             (tidak menempel), sama dengan Detail/Review Idea. Tombol aksi
             sengaja TIDAK di sini, tapi di bawah form. -->
        <aside class="space-y-5">
            <UiCard flush>
                <!-- Identitas pengaju, cukup satu baris. -->
                <div class="flex items-center gap-3 px-5 py-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-soft text-xs font-bold text-brand">
                        {{ initials(employee.name) }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-[0.6875rem] uppercase tracking-wide text-ink-subtle">{{ t.ideas.form.submittingAs }}</p>
                        <p class="truncate text-sm font-semibold text-ink">{{ employee.name || '-' }}</p>
                        <p v-if="submitterLine" class="truncate text-xs text-ink-subtle">{{ submitterLine }}</p>
                    </div>
                </div>
            </UiCard>

            <UiCard flush>
                <!-- Alur setelah Submit -->
                <div class="border-b border-line px-5 py-4">
                    <p class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-subtle">{{ t.ideas.form.nextTitle }}</p>
                    <ol class="space-y-3">
                        <li v-for="(item, index) in flow" :key="item.label" class="relative flex gap-3">
                            <span
                                v-if="index < flow.length - 1"
                                class="absolute left-[9px] top-5 h-[calc(100%-0.25rem)] w-px bg-line"
                                aria-hidden="true"
                            />
                            <span
                                :class="
                                    cx(
                                        'relative mt-0.5 h-[1.125rem] w-[1.125rem] shrink-0 rounded-full border-2',
                                        index === 0 ? 'border-brand bg-brand' : 'border-line bg-surface',
                                    )
                                "
                            />
                            <div class="min-w-0">
                                <p :class="cx('text-sm', index === 0 ? 'font-semibold text-brand' : 'font-medium text-ink')">{{ item.label }}</p>
                                <p class="text-xs text-ink-subtle">{{ item.hint }}</p>
                            </div>
                        </li>
                    </ol>
                </div>

                <!-- Tips -->
                <div class="px-5 py-4">
                    <p class="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-ink-subtle">
                        <svg class="h-4 w-4 text-warning" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636-.707.707M21 12h-1M4 12H3m3.343-5.657-.707-.707m2.828 9.9a5 5 0 1 1 7.072 0l-.548.547A3.374 3.374 0 0 0 14 18.469V19a2 2 0 1 1-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
                        </svg>
                        {{ t.ideas.form.tipsTitle }}
                    </p>
                    <ul class="list-disc space-y-1 pl-5 text-xs text-ink-muted">
                        <li v-for="tip in tips" :key="tip">{{ tip }}</li>
                    </ul>
                </div>

            </UiCard>
        </aside>
    </form>
</template>
