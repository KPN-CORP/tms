<script setup lang="ts">
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { UiBadge, UiCard, UiPageHeader } from '@/components/ui';
import AttachmentList from '@/components/ideas/AttachmentList.vue';
import IdeaContent from '@/components/ideas/detail/IdeaContent.vue';
import IdeaProgress from '@/components/ideas/detail/IdeaProgress.vue';
import ReviewTimeline, { type IdeaApproval } from '@/components/ideas/detail/ReviewTimeline.vue';
import SubmitterCard from '@/components/ideas/detail/SubmitterCard.vue';
import TargetCard from '@/components/ideas/detail/TargetCard.vue';
import { useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';
import { ideaTone } from '@/lib/status';
import type { IdeaAttachment, EmployeeInfo } from '@/components/ideas/types';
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
        company_name: string | null;
        location_name: string | null;
        current_layer: number | null;
        modified_at: string | null;
        created_at: string | null;
    };
    submitter: EmployeeInfo & { employee_id: string | null };
    attachments: IdeaAttachment[];
    approvals: IdeaApproval[];
}>();

const page = usePage<SharedProps>();
const { t } = useLocale();
const { ideaStatus } = useLabels();

const tone = computed(() => ideaTone(props.idea.status));

/**
 * Kalimat penjelas status. Dulu banner sendiri di atas isi ide, sehingga status
 * tertulis dua kali (badge + judul banner). Sekarang tampil di kartu Progress.
 */
const message = computed(() => t.value.ideas.messages[props.idea.status] ?? '');

const statusText = computed(() => ideaStatus(props.idea.status, props.idea.status_label));

// Dibuka dari menu Report → tombol kembali mengarah ke sana, bukan My Ideas.
// Report masih halaman Blade, jadi tautannya harus navigasi biasa — lihat
// AppLink dan App\Support\Navigation\InertiaRoutes.
const backTo = computed(() =>
    page.props.reportContext
        ? { label: t.value.reports.title, href: route('reports.index', { type: 'ideas' }), external: true }
        : { label: t.value.ideas.indexTitle, href: route('ideas.index'), external: false },
);

</script>

<template>
    <Head :title="idea.idea_name || idea.idea_id" />

    <UiPageHeader
        :title="idea.idea_name || t.common.untitled"
        :back-href="backTo.href"
        :back-label="backTo.label"
        :back-external="backTo.external"
        :current="t.common.detail"
    >
        <template #meta>
            <span class="font-mono text-xs font-semibold text-brand">{{ idea.idea_id }}</span>
            <UiBadge :tone="tone" dot>{{ statusText }}</UiBadge>
        </template>
    </UiPageHeader>

    <!-- Format sama dengan Review Idea. Kiri: yang dibaca -- isi ide dan
         dokumen. Kanan: konteks -- pengaju, organisasi tujuan, progres,
         riwayat review. -->
    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-5">
            <IdeaContent :problem="idea.problem" :description="idea.description" :expected-outcome="idea.expected_outcome" />

            <!-- Dokumen pendukung -->
            <UiCard :title="t.fields.supportingDocuments">
                <AttachmentList v-if="attachments.length" :attachments="attachments" :idea-id="idea.id" readonly />
                <p v-else class="text-sm text-ink-subtle">{{ t.common.noDocuments }}</p>
            </UiCard>
        </div>

        <!-- Panel kanan tidak menempel: isinya lebih tinggi dari layar. -->
        <aside class="space-y-5">
            <SubmitterCard
                :submitter="submitter"
                :idea-id="idea.idea_id"
                :created-at="idea.created_at"
                :modified-at="idea.modified_at"
            />

            <TargetCard
                :business-unit="idea.business_unit_name"
                :unit="idea.department_name"
                :company="idea.company_name"
                :location="idea.location_name"
            />

            <IdeaProgress :status="idea.status" :current-layer="idea.current_layer" :message="message" />

            <ReviewTimeline :approvals="approvals" :title="t.ideas.reviewHistory" />
        </aside>
    </div>
</template>
