<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { UiButton, UiCard, UiField, UiTextarea } from '@/components/ui';
import { useConfirm } from '@/composables/useConfirm';
import { tr, useLocale } from '@/composables/useLocale';
import { reportFields } from '@/composables/useReportContext';

/**
 * Leader menyatakan project selesai: ringkasan hasil dikirim, lalu completion
 * direview Sponsor (Layer 1) dan committee.
 *
 * Server hanya mewajibkan ringkasan dan minimal satu indikator. Aktivitas yang
 * belum selesai & perubahan yang belum dikirim cuma PERINGATAN -- keputusannya
 * tetap di Leader dan para reviewer.
 */
const props = defineProps<{
    action: string;
    /** Ringkasan pengajuan sebelumnya, bila completion pernah ditolak. */
    summary: string | null;
    indicatorCount: number;
    unfinishedActivities: number;
    pendingDraftCount: number;
}>();

const form = useForm({ project_summary: props.summary ?? '' });

const { confirm } = useConfirm();
const { t } = useLocale();

const warnings = computed(() => {
    const c = t.value.projects.completion;

    return [
        props.unfinishedActivities > 0 ? tr(c.warnActivities, { count: props.unfinishedActivities }) : null,
        props.pendingDraftCount > 0 ? tr(c.warnDrafts, { count: props.pendingDraftCount }) : null,
    ].filter((text): text is string => text !== null);
});

const submit = async (): Promise<void> => {
    const ok = await confirm({
        title: t.value.projects.completion.confirmTitle,
        message: [t.value.projects.completion.confirmMessage, ...warnings.value].join(' '),
        confirmLabel: t.value.projects.completion.confirmLabel,
    });

    if (ok) {
        form.transform((data) => ({ ...data, ...reportFields() })).post(props.action, { preserveScroll: true });
    }
};
</script>

<template>
    <UiCard :title="t.projects.completion.submitTitle" :description="t.projects.completion.submitHint">
        <div class="space-y-4">
            <p
                v-if="indicatorCount === 0"
                class="rounded-control bg-danger-soft px-4 py-3 text-sm text-danger-ink ring-1 ring-danger/25"
            >
                {{ t.projects.completion.needsIndicator }}
            </p>

            <ul
                v-if="warnings.length"
                class="space-y-1 rounded-control bg-warning-soft px-4 py-3 text-sm text-warning-ink ring-1 ring-warning/25"
            >
                <li v-for="text in warnings" :key="text">{{ text }}</li>
            </ul>

            <UiField :label="t.projects.completion.summary" required :error="form.errors.project_summary">
                <UiTextarea
                    v-model="form.project_summary"
                    :rows="5"
                    :maxlength="20000"
                    :placeholder="t.projects.completion.summaryPlaceholder"
                />
            </UiField>

            <div class="flex justify-end">
                <UiButton
                    :loading="form.processing"
                    :disabled="indicatorCount === 0 || form.project_summary.trim() === ''"
                    @click="submit"
                >
                    {{ t.projects.completion.submit }}
                </UiButton>
            </div>
        </div>
    </UiCard>
</template>
