<script setup lang="ts">
import { computed, onBeforeUnmount, provide, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ReadOnlyField, UiBadge, UiButton, UiCard, UiDateTime, UiPageHeader, UiStepper } from '@/components/ui';
import type { StepItem } from '@/components/ui/UiStepper.vue';
import { SECTION_STATIC } from '@/components/projects/types';
import { cx, currency } from '@/lib/format';
import CollapsibleSection from '@/components/projects/CollapsibleSection.vue';
import LeadershipForm, { type LeadershipRights } from '@/components/projects/LeadershipForm.vue';
import PendingBadge from '@/components/projects/PendingBadge.vue';
import ChangeRequestPanel from '@/components/projects/ChangeRequestPanel.vue';
import TeamSection from '@/components/projects/sections/TeamSection.vue';
import ImplementationSection from '@/components/projects/sections/ImplementationSection.vue';
import IndicatorSection from '@/components/projects/sections/IndicatorSection.vue';
import BudgetSection from '@/components/projects/sections/BudgetSection.vue';
import AttachmentsSection from '@/components/projects/sections/AttachmentsSection.vue';
import HistorySections from '@/components/projects/sections/HistorySections.vue';
import BottomActions from '@/components/projects/sections/BottomActions.vue';
import { tr, useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';
import { projectTone } from '@/lib/status';
import type { SelectOption } from '@/types/models';
import type { SharedProps } from '@/types/inertia';
import type {
    ApprovalRow,
    BudgetRow,
    ChangeReview,
    IdeaSummary,
    ImplementationPlanRow,
    IndicatorRow,
    PendingChange,
    ProjectAbilities,
    ProjectAttachmentRow,
    ProjectDetail,
    RoleSlot,
    StatusLogRow,
    TeamMember,
    ShowUrls,
    UomGroup,
} from '@/components/projects/types';

const props = defineProps<{
    project: ProjectDetail;
    idea: IdeaSummary | null;
    abilities: ProjectAbilities;
    /** Actual tampil begitu proposal disetujui, di mana pun detail dibuka. */
    showActual: boolean;
    members: TeamMember[];
    roleSlots: RoleSlot[];
    plans: ImplementationPlanRow[];
    indicators: IndicatorRow[];
    budgets: BudgetRow[];
    budgetEmptyMessage: string;
    attachments: ProjectAttachmentRow[];
    approvals: ApprovalRow[];
    statusLogs: StatusLogRow[];
    changeReviews: ChangeReview[];
    /** Perubahan Leader yang masih menunggu persetujuan. */
    pendingLeadership: PendingChange | null;
    pendingLeaderName: string | null;
    pendingDraftCount: number;
    leadershipRights: LeadershipRights;
    ideaApprover: string | null;
    onBehalfOf: string | null;
    teamMembers: SelectOption[];
    uomGroups: UomGroup[];
    indicatorTypes: string[];
    memberErrors: string[];
    cancellation: { reason: string | null; by: string | null; at: string | null } | null;
    urls: ShowUrls;
}>();

const page = usePage<SharedProps>();
const { t } = useLocale();
const { projectStatus } = useLabels();

// Dibuka dari menu Report → tombol kembali mengarah ke sana, bukan My Project.
const backTo = computed(() =>
    page.props.reportContext
        ? { label: t.value.reports.title, href: props.urls.report, external: true }
        : { label: t.value.projects.pages.proposal.title, href: props.urls.index, external: false },
);

/* ---- Stepper ------------------------------------------------------------
 * Halaman ini dulu satu tumpukan panjang section. Sekarang tiap section satu
 * langkah, ditampilkan bergantian. Semua langkah tetap ter-mount (v-show) jadi
 * anchor #section-* dan state form di dalamnya tidak hilang saat berpindah.
 * Langkah bebas diklik -- urutan hanya panduan, bukan gerbang validasi;
 * validasi tetap di server saat Submit.
 */

// Di dalam stepper, section selalu terbuka (lihat CollapsibleSection).
provide(SECTION_STATIC, true);

type StepKey = 'overview' | 'team' | 'plan' | 'indicators' | 'budget' | 'documents' | 'review';

const STEP_KEYS: StepKey[] = ['overview', 'team', 'plan', 'indicators', 'budget', 'documents', 'review'];
const REVIEW_INDEX = STEP_KEYS.length - 1;

/** Anchor lama (dipakai redirect server, mis. #section-team) -> langkahnya. */
const ANCHOR_STEP: Record<string, StepKey> = {
    'section-team': 'team',
    'section-implementation': 'plan',
    'section-indicators': 'indicators',
    'section-budget': 'budget',
    'section-attachments': 'documents',
};

/** Ada keputusan yang menunggu user ini (Sponsor, committee, atau change request). */
const decisionPending = computed(
    () =>
        props.changeReviews.length > 0 ||
        props.abilities.isReviewer ||
        props.onBehalfOf !== null ||
        (props.abilities.isSponsor && props.project.status === 'submitted'),
);

const budgetTotal = computed(() => props.budgets.reduce((sum, row) => sum + (Number(row.planned_total) || 0), 0));

const steps = computed<Array<StepItem & { key: StepKey }>>(() => {
    const s = t.value.projects.steps;

    return [
        { key: 'overview', label: s.overview, hint: s.overviewHint, done: Boolean(props.project.project_scope && props.project.expected_outcome) },
        { key: 'team', label: s.team, hint: s.teamHint, done: props.members.length > 0, alert: props.memberErrors.length > 0 },
        { key: 'plan', label: s.plan, hint: s.planHint, done: props.plans.length > 0 },
        { key: 'indicators', label: s.indicators, hint: s.indicatorsHint, done: props.indicators.length > 0 },
        { key: 'budget', label: s.budget, hint: s.budgetHint, done: props.budgets.length > 0 },
        { key: 'documents', label: s.documents, hint: s.documentsHint, done: props.attachments.length > 0 },
        { key: 'review', label: s.review, hint: s.reviewHint, alert: decisionPending.value },
    ];
});

/** Baris ringkasan di langkah terakhir: satu per langkah isian. */
const summary = computed(() => {
    const s = t.value.projects.steps;

    return [
        { key: 'overview' as StepKey, detail: props.project.project_category ?? s.notFilled, optional: false },
        { key: 'team' as StepKey, detail: tr(s.members, { count: props.members.length }), optional: false },
        { key: 'plan' as StepKey, detail: tr(s.activities, { count: props.plans.length }), optional: false },
        { key: 'indicators' as StepKey, detail: tr(s.indicatorsCount, { count: props.indicators.length }), optional: false },
        {
            key: 'budget' as StepKey,
            detail: tr(s.budgetTotal, { count: props.budgets.length, amount: currency(budgetTotal.value) }),
            optional: false,
        },
        { key: 'documents' as StepKey, detail: tr(s.documentsCount, { count: props.attachments.length }), optional: true },
    ].map((row) => {
        const index = STEP_KEYS.indexOf(row.key);

        const item = steps.value[index];

        return { ...row, index, label: item?.label ?? '', done: Boolean(item?.done) };
    });
});

const storageKey = `proj.step.${props.project.id}`;

const stepFromHash = (): number | null => {
    const key = ANCHOR_STEP[window.location.hash.replace('#', '')];

    return key ? STEP_KEYS.indexOf(key) : null;
};

const initialStep = (): number => {
    const fromHash = stepFromHash();

    if (fromHash !== null) {
        return fromHash;
    }

    try {
        const saved = Number(sessionStorage.getItem(storageKey));

        if (sessionStorage.getItem(storageKey) !== null && saved >= 0 && saved <= REVIEW_INDEX) {
            return saved;
        }
    } catch {
        // sessionStorage diblokir -- pakai bawaan.
    }

    // Yang datang untuk memutuskan langsung dibawa ke langkah keputusan.
    return decisionPending.value ? REVIEW_INDEX : 0;
};

const step = ref(initialStep());
const stepperTop = ref<HTMLElement | null>(null);

watch(step, (value) => {
    try {
        sessionStorage.setItem(storageKey, String(value));
    } catch {
        // Diabaikan.
    }

    // Kembali ke atas stepper bila pengguna sudah menggulir melewatinya.
    if (stepperTop.value && stepperTop.value.getBoundingClientRect().top < 0) {
        stepperTop.value.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});

// Error anggota tim dari server (redirect ke #section-team) -> buka langkah Tim.
watch(
    () => props.memberErrors.length,
    (count) => {
        if (count > 0) {
            step.value = STEP_KEYS.indexOf('team');
        }
    },
);

const stopListening = router.on('navigate', () => {
    const fromHash = stepFromHash();

    if (fromHash !== null) {
        step.value = fromHash;
    }
});

onBeforeUnmount(stopListening);

const go = (key: StepKey): void => {
    step.value = STEP_KEYS.indexOf(key);
};

const is = (key: StepKey): boolean => STEP_KEYS[step.value] === key;
</script>

<template>
    <Head :title="project.project_name || project.project_id" />

    <UiPageHeader
        :title="project.project_name || t.common.untitled"
        :back-href="backTo.href"
        :back-label="backTo.label"
        :back-external="backTo.external"
        :current="t.common.detail"
    >
        <template #meta>
            <span class="font-mono text-xs font-semibold text-brand">{{ project.project_id }}</span>
            <UiBadge :tone="projectTone(project.badge_status)" dot>
                {{ projectStatus(project.badge_status, project.badge_label) }}
            </UiBadge>
            <UiBadge v-if="abilities.canEdit" tone="success">
                {{ t.projects.youAreLeader }}
            </UiBadge>
        </template>
    </UiPageHeader>

    <div class="space-y-5">
        <div v-if="cancellation" class="rounded-card bg-surface-muted px-4 py-3 ring-1 ring-line-strong">
            <p class="text-sm font-semibold text-ink-muted">{{ t.projects.cancellationTitle }}</p>
            <p class="mt-1 whitespace-pre-line text-sm text-ink-muted">
                {{ cancellation.reason || t.projects.noReasonRecorded }}
            </p>
            <p class="mt-1 text-xs text-ink-subtle">
                {{ tr(t.projects.cancelledByLine, { name: cancellation.by ?? t.projects.unknown }) }} ·
                <UiDateTime :value="cancellation.at" />
            </p>
        </div>

        <!-- Keputusan menunggu: tunjukkan jalannya bila belum di langkah terakhir. -->
        <div
            v-if="decisionPending && step !== REVIEW_INDEX"
            class="flex flex-wrap items-center justify-between gap-3 rounded-card bg-warning-soft px-4 py-3 ring-1 ring-warning/25"
        >
            <p class="text-sm font-medium text-warning-ink">{{ t.projects.steps.decisionWaiting }}</p>
            <UiButton size="sm" variant="warning" @click="step = REVIEW_INDEX">{{ t.projects.steps.goToDecision }}</UiButton>
        </div>

        <div ref="stepperTop" class="scroll-mt-4">
            <UiStepper v-model="step" :steps="steps" />
        </div>

        <!-- 1. Ringkasan: Idea + Project Detail -->
        <div v-show="is('overview')" class="space-y-5">
            <!-- 1. Idea Detail -->
            <CollapsibleSection :title="t.projects.ideaDetail" storage-key="idea">
                <div v-if="idea" class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <ReadOnlyField :label="t.fields.ideaId" :value="idea.idea_id" />
                        <ReadOnlyField :label="t.fields.submitter" :value="idea.submitter" />
                        <ReadOnlyField :label="t.projects.targetedBusinessUnit" :value="idea.business_unit_name" />
                        <ReadOnlyField :label="t.projects.targetedUnit" :value="idea.department_name" />
                    </div>

                    <ReadOnlyField :label="t.ideas.ideaName" :value="idea.idea_name" />
                    <ReadOnlyField :label="t.ideas.problem" :value="idea.problem" multiline />
                </div>

                <p v-else class="text-sm text-ink-subtle">{{ t.projects.ideaNotFound }}</p>
            </CollapsibleSection>

            <!-- 2. Project Detail -->
            <CollapsibleSection :title="t.projects.projectDetail" storage-key="detail">
                <div class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <ReadOnlyField :label="t.fields.category" :value="project.project_category" />
                        <div>
                            <p class="mb-1 block text-xs font-medium text-ink-label">{{ t.fields.created }}</p>
                            <div class="rounded-control border border-line bg-surface-muted px-4 py-2 text-sm text-ink-muted">
                                <UiDateTime :value="project.created_at" mode="date" />
                            </div>
                        </div>
                    </div>

                    <ReadOnlyField :label="t.projects.projectScope" :value="project.project_scope" multiline />
                    <ReadOnlyField :label="t.projects.expectedOutcome" :value="project.expected_outcome" multiline />

                    <ReadOnlyField
                        v-if="project.project_summary"
                        :label="t.projects.projectSummaryCompletion"
                        :value="project.project_summary"
                        multiline
                    />

                    <!-- Sponsor tetap read-only di sini; field Leader dibuka bagi yang
                         berhak (mis. Project Sponsor). -->
                    <LeadershipForm
                        :action="urls.leadership"
                        :rights="{ ...leadershipRights, sponsor: false }"
                        :leader-id="project.leader_id"
                        :leader-name="project.leader_name"
                        :sponsor-id="project.sponsor_id"
                        :sponsor-name="project.sponsor_name"
                        :user-search-url="urls.userSearch"
                        :approver-name="ideaApprover"
                        origin="detail"
                    />

                    <p v-if="pendingLeadership" class="text-xs">
                        <span
                            class="inline-flex items-center gap-1 rounded-control bg-warning-soft px-2 py-1 text-warning-ink ring-1 ring-warning/25"
                        >
                            {{ t.projects.leaderArrow }}
                            <span class="font-semibold">{{ pendingLeaderName ?? '—' }}</span>
                            <PendingBadge :pending="pendingLeadership" />
                        </span>
                    </p>
                </div>
            </CollapsibleSection>
        </div>

        <div v-show="is('team')">
            <TeamSection
                :members="members"
                :can-edit="abilities.canEdit || abilities.canEditTeam"
                :role-slots="roleSlots"
                :category-code="project.category_code"
                :store-url="urls.membersStore"
                :user-search-url="urls.userSearch"
                :member-errors="memberErrors"
            />
        </div>

        <div v-show="is('plan')">
            <ImplementationSection
                :plans="plans"
                :show-actual="showActual"
                :can-edit="abilities.canEdit"
                :can-edit-row="abilities.canEditRow"
                :can-delete-row="abilities.canDeleteRow"
                :proposal-read-only="abilities.proposalReadOnly"
                :team-members="teamMembers"
                :store-url="urls.plansStore"
            />
        </div>

        <div v-show="is('indicators')">
            <IndicatorSection
                :indicators="indicators"
                :show-actual="showActual"
                :can-edit="abilities.canEdit"
                :can-edit-row="abilities.canEditRow"
                :can-delete-row="abilities.canDeleteRow"
                :proposal-read-only="abilities.proposalReadOnly"
                :uom-groups="uomGroups"
                :types="indicatorTypes"
                :store-url="urls.indicatorsStore"
            />
        </div>

        <div v-show="is('budget')">
            <BudgetSection
                :budgets="budgets"
                :show-actual="showActual"
                :can-edit="abilities.canEdit"
                :can-edit-row="abilities.canEditRow"
                :can-delete-row="abilities.canDeleteRow"
                :proposal-read-only="abilities.proposalReadOnly"
                :uom-groups="uomGroups"
                :empty-message="budgetEmptyMessage"
                :store-url="urls.budgetsStore"
            />
        </div>

        <div v-show="is('documents')">
            <AttachmentsSection
                :attachments="attachments"
                :can-upload="abilities.canUploadAttachment"
                :store-url="urls.attachmentsStore"
            />
        </div>

        <!-- 7. Review & Submit: ringkasan, keputusan, riwayat, aksi. -->
        <div v-show="is('review')" class="space-y-5">
            <UiCard flush :title="t.projects.steps.summaryTitle" :description="t.projects.steps.summaryHint">
                <ul class="divide-y divide-line">
                    <li v-for="row in summary" :key="row.key">
                        <button
                            type="button"
                            class="flex w-full items-center gap-4 px-5 py-3 text-left transition-colors hover:bg-surface-muted"
                            @click="go(row.key)"
                        >
                            <span
                                :class="
                                    cx(
                                        'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                        row.done ? 'bg-success-soft text-success' : 'bg-neutral-soft text-ink-subtle',
                                    )
                                "
                            >
                                <svg v-if="row.done" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.79 6.8-6.79a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" />
                                </svg>
                                <template v-else>{{ row.index + 1 }}</template>
                            </span>

                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-ink">{{ row.label }}</span>
                                <span class="block truncate text-xs text-ink-subtle">{{ row.detail }}</span>
                            </span>

                            <UiBadge v-if="row.done" tone="success">{{ t.projects.steps.complete }}</UiBadge>
                            <UiBadge v-else-if="row.optional" tone="neutral">{{ t.projects.steps.optional }}</UiBadge>
                            <UiBadge v-else tone="warning">{{ t.projects.steps.notFilled }}</UiBadge>

                            <svg class="h-4 w-4 shrink-0 text-ink-subtle" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </li>
                </ul>

                <div v-if="memberErrors.length" class="border-t border-line bg-danger-soft px-5 py-3 text-sm text-danger-ink">
                    <p v-for="error in memberErrors" :key="error">{{ error }}</p>
                </div>
            </UiCard>

            <!-- Change request yang menunggu keputusan user ini. -->
            <ChangeRequestPanel v-for="review in changeReviews" :key="review.id" :review="review" />

            <HistorySections :approvals="approvals" :status-logs="statusLogs" :show-status-log="showActual" />

            <BottomActions
                :project="project"
                :is-leader="abilities.isLeader"
                :is-sponsor="abilities.isSponsor"
                :is-reviewer="abilities.isReviewer"
                :can-edit="abilities.canEdit"
                :can-cancel="abilities.canCancel"
                :can-submit-changes="abilities.canSubmitChanges"
                :pending-draft-count="pendingDraftCount"
                :on-behalf-of="onBehalfOf"
                :urls="{
                    draft: urls.draft,
                    submit: urls.submit,
                    submitChanges: urls.submitChanges,
                    cancel: urls.cancel,
                    sponsorApprove: urls.sponsorApprove,
                    sponsorRevision: urls.sponsorRevision,
                    reviewApprove: urls.reviewApprove,
                    reviewRevision: urls.reviewRevision,
                    reviewReject: urls.reviewReject,
                }"
            />
        </div>

        <!-- Navigasi langkah -->
        <div class="flex items-center justify-between gap-3 border-t border-line pt-5">
            <UiButton v-if="step > 0" variant="secondary" @click="step--">
                <template #icon>
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.83 10l3.94 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02Z" clip-rule="evenodd" />
                    </svg>
                </template>
                {{ t.projects.steps.previous }}
            </UiButton>
            <span v-else />

            <UiButton v-if="step < REVIEW_INDEX" @click="step++">
                {{ tr(t.projects.steps.next, { name: steps[step + 1]?.label ?? '' }) }}
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                </svg>
            </UiButton>
        </div>
    </div>
</template>
