<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import {
    UiBadge,
    UiButton,
    UiCard,
    UiField,
    UiPageHeader,
    UiTextarea,
} from '@/components/ui';
import AttachmentList from '@/components/ideas/AttachmentList.vue';
import IdeaContent from '@/components/ideas/detail/IdeaContent.vue';
import IdeaProgress from '@/components/ideas/detail/IdeaProgress.vue';
import ReviewTimeline, { type IdeaApproval } from '@/components/ideas/detail/ReviewTimeline.vue';
import SubmitterCard from '@/components/ideas/detail/SubmitterCard.vue';
import TargetCard from '@/components/ideas/detail/TargetCard.vue';
import { useConfirm } from '@/composables/useConfirm';
import { tr, useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';
import { ideaTone } from '@/lib/status';
import type { EmployeeInfo, IdeaAttachment } from '@/components/ideas/types';
import type { IdeaStatus } from '@/types/models';
import type { SharedProps } from '@/types/inertia';

const props = defineProps<{
    idea: {
        id: number;
        idea_id: string;
        idea_name: string | null;
        status: IdeaStatus;
        status_label: string;
        problem: string | null;
        description: string | null;
        expected_outcome: string | null;
        business_unit_name: string | null;
        department_name: string | null;
        current_layer: number | null;
    };
    submitter: EmployeeInfo & { employee_id: string | null };
    attachments: IdeaAttachment[];
    approvals: IdeaApproval[];
    canReview: boolean;
    onBehalfOf: { id: number; name: string } | null;
    urls: { approve: string; reject: string };
}>();

const page = usePage<SharedProps>();

/**
 * Satu catatan dipakai oleh kedua keputusan, sama seperti versi Blade (di sana
 * dua form berbagi satu <textarea>). `from=report` ikut dikirim agar konteks
 * Report tidak hilang — tanpa izin override.role penanda itu tidak berarti apa
 * pun di server.
 */
const form = useForm<{ note: string; from?: string }>({
    note: '',
    ...(page.props.reportContext ? { from: 'report' } : {}),
});

const { confirm } = useConfirm();
const { t } = useLocale();
const { ideaStatus } = useLabels();

const deciding = ref<'approve' | 'reject' | null>(null);

/** Pemegang override.role memutus menggantikan committee layer aktif. */
const actingOnBehalf = computed(() => !props.canReview && props.onBehalfOf !== null);
const canDecide = computed(() => props.canReview || actingOnBehalf.value);

// Report masih halaman Blade, jadi tautannya harus navigasi biasa — lihat
// AppLink dan App\Support\Navigation\InertiaRoutes.
const backTo = computed(() =>
    page.props.reportContext
        ? { label: t.value.reports.title, href: route('reports.index', { type: 'ideas' }), external: true }
        : { label: t.value.ideas.taskBoxTitle, href: route('taskbox.index', { type: 'idea_submission' }), external: false },
);

const decide = async (decision: 'approve' | 'reject'): Promise<void> => {
    const layer = props.idea.current_layer;

    const ok = await confirm(
        decision === 'approve'
            ? {
                  title: t.value.ideas.approveTitle,
                  message: tr(t.value.ideas.approveMessage, { layer: layer ?? '' }),
                  confirmLabel: t.value.ideas.approveConfirm,
              }
            : {
                  title: t.value.ideas.rejectTitle,
                  message: t.value.ideas.rejectMessage,
                  confirmLabel: t.value.ideas.rejectConfirm,
                  tone: 'danger',
              },
    );

    if (!ok) {
        return;
    }

    deciding.value = decision;
    form.post(decision === 'approve' ? props.urls.approve : props.urls.reject, {
        onFinish: () => (deciding.value = null),
    });
};
</script>

<template>
    <Head :title="tr(t.ideas.reviewHead, { id: idea.idea_id })" />

    <UiPageHeader
        :title="idea.idea_name || t.common.untitled"
        :back-href="backTo.href"
        :back-label="backTo.label"
        :back-external="backTo.external"
        :current="t.common.review"
    >
        <template #meta>
            <span class="font-mono text-xs font-semibold text-brand">{{ idea.idea_id }}</span>
            <UiBadge :tone="ideaTone(idea.status)" dot>
                {{ ideaStatus(idea.status, idea.status_label) }}
            </UiBadge>
            <UiBadge v-if="idea.current_layer" tone="neutral">
                {{ tr(t.ideas.layer, { layer: idea.current_layer }) }}
            </UiBadge>
        </template>
    </UiPageHeader>

    <!-- Kiri: yang DIBACA lalu DIPUTUS -- isi ide, dokumen, lalu kartu
         keputusan tepat di bawahnya, jadi committee membaca seluruh ide dulu
         sebelum sampai ke tombol Approve/Reject.
         Kanan: konteks -- pengaju, organisasi tujuan, progres, riwayat approval. -->
    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-5">
            <IdeaContent :problem="idea.problem" :description="idea.description" :expected-outcome="idea.expected_outcome" />

            <UiCard :title="t.fields.supportingDocuments">
                <AttachmentList v-if="attachments.length" :attachments="attachments" :idea-id="idea.id" readonly />
                <p v-else class="text-sm text-ink-subtle">{{ t.common.noDocuments }}</p>
            </UiCard>


            <!-- Keputusan -->
            <UiCard
                v-if="canDecide"
                :title="
                    actingOnBehalf
                        ? tr(t.ideas.decisionOnBehalf, {
                              name: onBehalfOf?.name ?? '',
                              layer: idea.current_layer ?? '',
                          })
                        : tr(t.ideas.yourDecision, { layer: idea.current_layer ?? '' })
                "
            >
                <div
                    v-if="actingOnBehalf"
                    class="mb-4 rounded-control bg-warning-soft px-4 py-3 text-sm text-warning-ink ring-1 ring-warning/25"
                >
                    {{ t.ideas.onBehalfNoticeLead }}
                    <span class="font-semibold">
                        {{ tr(t.ideas.onBehalfNoticeStrong, { name: onBehalfOf?.name ?? '' }) }}
                    </span>
                    {{ tr(t.ideas.onBehalfNoticeTail, { layer: idea.current_layer ?? '' }) }}
                </div>

                <UiField :label="t.fields.noteOptional" :error="form.errors.note">
                    <UiTextarea v-model="form.note" :rows="3" />
                </UiField>

                <!-- Kolom lebar: tombol rata kanan, Approve paling kanan. -->
                <div class="mt-4 flex flex-wrap justify-end gap-3">
                    <UiButton
                        variant="danger"
                        :loading="deciding === 'reject'"
                        :disabled="form.processing"
                        @click="decide('reject')"
                    >
                        {{ t.status.decision.reject }}
                    </UiButton>

                    <UiButton
                        variant="success"
                        :loading="deciding === 'approve'"
                        :disabled="form.processing"
                        @click="decide('approve')"
                    >
                        {{ t.status.decision.approve }}
                    </UiButton>
                </div>
            </UiCard>

            <div v-else class="rounded-card bg-surface-muted px-4 py-3 text-sm text-ink-subtle ring-1 ring-line">
                {{ t.ideas.viewOnly }}
            </div>
        </div>

        <!-- Panel kanan tidak menempel: isinya lebih tinggi dari layar. -->
        <aside class="space-y-5">
            <SubmitterCard :submitter="submitter" :idea-id="idea.idea_id" />

            <TargetCard :business-unit="idea.business_unit_name" :unit="idea.department_name" />

            <IdeaProgress :status="idea.status" :current-layer="idea.current_layer" />

            <ReviewTimeline :approvals="approvals" :title="t.ideas.approvalHistory" />
        </aside>
    </div>
</template>
