<script setup lang="ts">
import { computed, onBeforeUnmount, provide, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ReadOnlyField, UiBadge, UiButton, UiCard, UiDateTime, UiPageHeader, UiStepper, UiTable, UiTd, UiTh } from '@/components/ui';
import type { StepItem } from '@/components/ui/UiStepper.vue';
import { SECTION_STATIC, STAGE_KEYS, type StageKey } from '@/components/projects/types';
import { cx, currency } from '@/lib/format';
import CollapsibleSection from '@/components/projects/CollapsibleSection.vue';
import LeadershipForm, { type LeadershipRights } from '@/components/projects/LeadershipForm.vue';
import PendingBadge from '@/components/projects/PendingBadge.vue';
import ChangeRequestPanel from '@/components/projects/ChangeRequestPanel.vue';
import StageTabs from '@/components/projects/StageTabs.vue';
import SubmitCompletionCard from '@/components/projects/SubmitCompletionCard.vue';
import ResultsOverview from '@/components/projects/sections/ResultsOverview.vue';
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
        : { label: t.value.projects.listTitle, href: props.urls.index, external: false },
);

/* ---- Tab tahap -----------------------------------------------------------
 * Proposal / Implementation / Completion; yang terbuka lebih dulu = tahap project
 * saat ini. Proposal dan Implementation memakai komponen section yang SAMA dengan
 * mode berbeda (rencana saja vs rencana + Actual), jadi hanya ada satu instance
 * dan satu anchor #section-* per section.
 */
const stage = computed<StageKey>(() => props.project.stage);
const tab = ref<StageKey>(props.project.stage);

/**
 * Tab tempat data diubah. Begitu proposal lewat, seluruh perubahan terjadi di
 * Implementation dan tab Proposal menjadi arsip. Hak aksesnya sendiri tetap dari
 * server (`abilities`) -- ini hanya menentukan DI MANA tombolnya muncul.
 */
const workTab = computed<'proposal' | 'implementation'>(() =>
    stage.value === 'proposal' ? 'proposal' : 'implementation',
);
const working = computed(() => tab.value === workTab.value);

/** Kolom Actual hanya milik Implementation. */
const showActual = computed(() => tab.value === 'implementation');

/* ---- Stepper ------------------------------------------------------------
 * Tiap section satu langkah, ditampilkan bergantian. Semua langkah tetap
 * ter-mount (v-show) jadi state form di dalamnya tidak hilang saat berpindah.
 * Langkah bebas diklik -- urutan hanya panduan, bukan gerbang validasi;
 * validasi tetap di server saat Submit. Tab Completion tidak memakai stepper.
 */

// Di dalam stepper, section selalu terbuka (lihat CollapsibleSection).
provide(SECTION_STATIC, true);

type StepKey = 'overview' | 'team' | 'plan' | 'indicators' | 'budget' | 'documents' | 'review';

const STEPS_OF: Record<StageKey, StepKey[]> = {
    proposal: ['overview', 'team', 'plan', 'indicators', 'budget', 'documents', 'review'],
    implementation: ['plan', 'indicators', 'budget', 'team', 'documents', 'review'],
    completion: [],
};

const stepKeys = computed(() => STEPS_OF[tab.value]);
const lastStep = computed(() => stepKeys.value.length - 1);

/** Anchor lama (dipakai redirect server, mis. #section-team) -> langkahnya. */
const ANCHOR_STEP: Record<string, StepKey> = {
    'section-team': 'team',
    'section-implementation': 'plan',
    'section-indicators': 'indicators',
    'section-budget': 'budget',
    'section-attachments': 'documents',
};

/** Keputusan atas project itu sendiri (Sponsor / committee): selalu di tahapnya. */
const stageDecision = computed(
    () =>
        props.abilities.isReviewer ||
        props.onBehalfOf !== null ||
        (props.abilities.isSponsor && props.project.status === 'submitted'),
);

/** Ada keputusan yang menunggu user ini di tab tersebut? */
const decisionIn = (key: StageKey): boolean =>
    (stageDecision.value && key === stage.value) || (props.changeReviews.length > 0 && key === workTab.value);

const budgetTotal = computed(() => props.budgets.reduce((sum, row) => sum + (Number(row.planned_total) || 0), 0));
const unfinishedActivities = computed(() => props.plans.filter((plan) => plan.actual_end === null).length);

const steps = computed<Array<StepItem & { key: StepKey }>>(() => {
    const s = t.value.projects.steps;
    const running = tab.value === 'implementation';
    const alert = decisionIn(tab.value);

    // Di Implementation "selesai" berarti realisasinya terisi, bukan rencananya.
    const all: Record<StepKey, Omit<StepItem, 'key'>> = {
        overview: { label: s.overview, hint: s.overviewHint, done: Boolean(props.project.project_scope && props.project.expected_outcome) },
        team: { label: s.team, hint: s.teamHint, done: props.members.length > 0, alert: props.memberErrors.length > 0 },
        plan: {
            label: running ? s.activitiesStep : s.plan,
            hint: running ? s.activitiesStepHint : s.planHint,
            done: props.plans.length > 0 && (!running || unfinishedActivities.value === 0),
        },
        indicators: {
            label: s.indicators,
            hint: s.indicatorsHint,
            done: props.indicators.length > 0 && (!running || props.indicators.every((row) => row.achievement !== null)),
        },
        budget: {
            label: s.budget,
            hint: s.budgetHint,
            done: props.budgets.length > 0 && (!running || props.budgets.every((row) => row.actual_cost !== null)),
        },
        documents: { label: s.documents, hint: s.documentsHint, done: props.attachments.length > 0 },
        review: running
            ? { label: s.updateStep, hint: s.updateStepHint, alert }
            : { label: s.review, hint: s.reviewHint, alert },
    };

    return stepKeys.value.map((key) => ({ ...all[key], key }));
});

/** Baris ringkasan di langkah terakhir: satu per langkah isian. */
const summary = computed(() => {
    const s = t.value.projects.steps;

    const info: Record<Exclude<StepKey, 'review'>, { count: number; detail: string }> = {
        overview: { count: 0, detail: props.project.project_category ?? s.notFilled },
        team: { count: props.members.length, detail: tr(s.members, { count: props.members.length }) },
        plan: { count: props.plans.length, detail: tr(s.activities, { count: props.plans.length }) },
        indicators: { count: props.indicators.length, detail: tr(s.indicatorsCount, { count: props.indicators.length }) },
        budget: {
            count: props.budgets.length,
            detail: tr(s.budgetTotal, { count: props.budgets.length, amount: currency(budgetTotal.value) }),
        },
        documents: { count: props.attachments.length, detail: tr(s.documentsCount, { count: props.attachments.length }) },
    };

    return steps.value.flatMap((item, index) =>
        item.key === 'review'
            ? []
            : [
                  {
                      key: item.key,
                      index,
                      label: item.label,
                      done: Boolean(item.done),
                      detail: info[item.key].detail,
                      optional: item.key === 'documents',
                      // Ada isinya tapi realisasinya belum lengkap.
                      partial: tab.value === 'implementation' && info[item.key].count > 0,
                  },
              ],
    );
});

const storageKey = (key: StageKey): string => `proj.step.${props.project.id}.${key}`;

const stepFromHash = (): StepKey | undefined => ANCHOR_STEP[window.location.hash.replace('#', '')];

const initialStep = (key: StageKey): number => {
    const keys = STEPS_OF[key];
    const fromHash = key === workTab.value ? stepFromHash() : undefined;

    if (fromHash) {
        return keys.indexOf(fromHash);
    }

    try {
        const saved = sessionStorage.getItem(storageKey(key));

        if (saved !== null && Number(saved) >= 0 && Number(saved) < keys.length) {
            return Number(saved);
        }
    } catch {
        // sessionStorage diblokir -- pakai bawaan.
    }

    // Yang datang untuk memutuskan langsung dibawa ke langkah keputusan.
    return decisionIn(key) ? keys.length - 1 : 0;
};

// Kembali dari menyimpan suatu section (#section-*) -> tab tempat data diubah.
if (stepFromHash()) {
    tab.value = workTab.value;
}

/** Langkah terakhir yang dibuka, per tab. */
const position = ref<Record<StageKey, number>>({
    proposal: initialStep('proposal'),
    implementation: initialStep('implementation'),
    completion: 0,
});

const step = computed({
    get: () => position.value[tab.value],
    set: (value: number) => {
        position.value[tab.value] = value;

        try {
            sessionStorage.setItem(storageKey(tab.value), String(value));
        } catch {
            // Diabaikan.
        }
    },
});

const stepperTop = ref<HTMLElement | null>(null);

watch([tab, step], () => {
    // Kembali ke atas stepper bila pengguna sudah menggulir melewatinya.
    if (stepperTop.value && stepperTop.value.getBoundingClientRect().top < 0) {
        stepperTop.value.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});

// Tahap berganti (mis. completion baru diajukan) -> ikut pindah tab.
watch(stage, (value) => (tab.value = value));

const go = (key: StepKey): void => {
    step.value = stepKeys.value.indexOf(key);
};

const is = (key: StepKey): boolean => stepKeys.value[step.value] === key;

const openWorkStep = (key: StepKey): void => {
    tab.value = workTab.value;
    go(key);
};

// Error anggota tim dari server (redirect ke #section-team) -> buka langkah Tim.
watch(
    () => props.memberErrors.length,
    (count) => {
        if (count > 0) {
            openWorkStep('team');
        }
    },
);

const stopListening = router.on('navigate', () => {
    const fromHash = stepFromHash();

    if (fromHash) {
        openWorkStep(fromHash);
    }
});

onBeforeUnmount(stopListening);

/** Keputusan yang menunggu tapi belum terlihat: tab tujuannya, atau null. */
const hiddenDecision = computed<StageKey | null>(
    () => STAGE_KEYS.find((key) => decisionIn(key) && !(key === tab.value && (key === 'completion' || is('review')))) ?? null,
);

const goToDecision = (): void => {
    if (hiddenDecision.value) {
        tab.value = hiddenDecision.value;
        go('review');
    }
};

/* ---- Riwayat & aksi ------------------------------------------------------ */

const proposalApprovals = computed(() => props.approvals.filter((row) => row.flow === 'proposal'));
const completionApprovals = computed(() => props.approvals.filter((row) => row.flow === 'completion'));

/** Completion pernah ditolak dan project kembali berjalan. */
const completionRejected = computed(
    () => stage.value === 'implementation' && completionApprovals.value.some((row) => row.decision === 'reject'),
);

/** Aksi (submit, approve, batal) hanya ada di tab tahap yang sedang berjalan. */
const showActions = computed(() => tab.value === stage.value && (tab.value === 'completion' || is('review')));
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

        <StageTabs v-model="tab" :current="stage" />

        <!-- Keputusan menunggu: tunjukkan jalannya bila belum terlihat. -->
        <div
            v-if="hiddenDecision"
            class="flex flex-wrap items-center justify-between gap-3 rounded-card bg-warning-soft px-4 py-3 ring-1 ring-warning/25"
        >
            <p class="text-sm font-medium text-warning-ink">{{ t.projects.steps.decisionWaiting }}</p>
            <UiButton size="sm" variant="warning" @click="goToDecision">{{ t.projects.steps.goToDecision }}</UiButton>
        </div>

        <p
            v-if="tab === 'proposal' && !working"
            class="rounded-control bg-surface-muted px-4 py-2.5 text-sm text-ink-muted ring-1 ring-line"
        >
            {{ t.projects.steps.approvedProposal }}
        </p>

        <div v-if="tab !== 'completion'" ref="stepperTop" class="scroll-mt-4">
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

                    <div v-if="!working" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <ReadOnlyField :label="t.fields.leader" :value="project.leader_name" />
                        <ReadOnlyField :label="t.fields.sponsor" :value="project.sponsor_name" />
                    </div>
                </div>
            </CollapsibleSection>
        </div>

        <!-- Leader & Sponsor: di Proposal ikut langkah Ringkasan, sesudahnya ikut
             langkah Tim. Satu instance, jadi isian yang belum disimpan tidak hilang. -->
        <div v-show="working && is(workTab === 'proposal' ? 'overview' : 'team')">
            <CollapsibleSection :title="t.projects.leadershipTitle" storage-key="leadership">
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
            </CollapsibleSection>
        </div>

        <div v-show="is('team')">
            <TeamSection
                :members="members"
                :can-edit="working && (abilities.canEdit || abilities.canEditTeam)"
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
                :can-edit="working && abilities.canEdit"
                :can-edit-row="working && abilities.canEditRow"
                :can-delete-row="working && abilities.canDeleteRow"
                :proposal-read-only="abilities.proposalReadOnly"
                :team-members="teamMembers"
                :store-url="urls.plansStore"
            />
        </div>

        <div v-show="is('indicators')">
            <IndicatorSection
                :indicators="indicators"
                :show-actual="showActual"
                :can-edit="working && abilities.canEdit"
                :can-edit-row="working && abilities.canEditRow"
                :can-delete-row="working && abilities.canDeleteRow"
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
                :can-edit="working && abilities.canEdit"
                :can-edit-row="working && abilities.canEditRow"
                :can-delete-row="working && abilities.canDeleteRow"
                :proposal-read-only="abilities.proposalReadOnly"
                :uom-groups="uomGroups"
                :empty-message="budgetEmptyMessage"
                :store-url="urls.budgetsStore"
            />
        </div>

        <div v-show="is('documents')">
            <AttachmentsSection
                :attachments="attachments"
                :can-upload="working && abilities.canUploadAttachment"
                :store-url="urls.attachmentsStore"
            />
        </div>

        <!-- 7. Review & Submit: ringkasan, keputusan, riwayat, aksi. -->
        <div v-show="is('review')" class="space-y-5">
            <ResultsOverview v-if="tab === 'implementation'" :plans="plans" :indicators="indicators" :budgets="budgets" />

            <UiCard
                flush
                :title="tab === 'proposal' ? t.projects.steps.summaryTitle : t.projects.steps.implementationSummary"
                :description="tab === 'proposal' && working ? t.projects.steps.summaryHint : t.projects.steps.summaryOpenHint"
            >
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
                            <UiBadge v-else-if="row.partial" tone="info">{{ t.projects.steps.inProgress }}</UiBadge>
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
            <template v-if="working">
                <ChangeRequestPanel v-for="review in changeReviews" :key="review.id" :review="review" />
            </template>

            <template v-if="tab === 'implementation'">
                <p
                    v-if="completionRejected"
                    class="rounded-card bg-warning-soft px-4 py-3 text-sm text-warning-ink ring-1 ring-warning/25"
                >
                    {{ t.projects.completion.rejectedNotice }}
                </p>

                <SubmitCompletionCard
                    v-if="abilities.canSubmitCompletion"
                    :action="urls.completionSubmit"
                    :summary="project.project_summary"
                    :indicator-count="indicators.length"
                    :unfinished-activities="unfinishedActivities"
                    :pending-draft-count="pendingDraftCount"
                />

                <HistorySections
                    :approvals="completionRejected ? completionApprovals : []"
                    :approval-title="t.projects.completion.approvalTitle"
                    :status-logs="statusLogs"
                    show-status-log
                />
            </template>

            <HistorySections v-else :approvals="proposalApprovals" :status-logs="[]" :show-status-log="false" />
        </div>

        <!-- Tab Completion: hasil, ringkasan Leader, riwayat. -->
        <div v-if="tab === 'completion'" class="space-y-5">
            <ResultsOverview :plans="plans" :indicators="indicators" :budgets="budgets" />

            <UiCard :title="t.projects.completion.summary">
                <p class="whitespace-pre-line text-sm text-ink">
                    {{ project.project_summary || t.projects.completion.noSummary }}
                </p>
            </UiCard>

            <UiCard flush :title="t.projects.completion.indicatorResults">
                <UiTable
                    :empty="indicators.length === 0"
                    :empty-title="t.projects.indicator.emptyTitle"
                    :empty-message="t.projects.indicator.emptyMessage"
                >
                    <template #head>
                        <UiTh>{{ t.projects.indicator.indicator }}</UiTh>
                        <UiTh>{{ t.projects.indicator.baseline }}</UiTh>
                        <UiTh>{{ t.projects.indicator.achievementValue }}</UiTh>
                        <UiTh>{{ t.projects.indicator.achievement }}</UiTh>
                        <UiTh>{{ t.projects.indicator.uom }}</UiTh>
                        <UiTh>{{ t.projects.indicator.improve }}</UiTh>
                    </template>

                    <tr v-for="row in indicators" :key="row.id">
                        <UiTd strong>{{ row.indicator ?? '-' }}</UiTd>
                        <UiTd>{{ row.baseline ?? '-' }}</UiTd>
                        <UiTd>{{ row.achievement_value ?? '-' }}</UiTd>
                        <UiTd>{{ row.achievement ?? '-' }}</UiTd>
                        <UiTd>{{ row.uom ?? '-' }}</UiTd>
                        <UiTd>{{ row.improvement !== null ? `${row.improvement}%` : '-' }}</UiTd>
                    </tr>
                </UiTable>
            </UiCard>

            <HistorySections
                :approvals="completionApprovals"
                :approval-title="t.projects.completion.approvalTitle"
                :status-logs="statusLogs"
                show-status-log
            />
        </div>

        <!-- Keputusan & aksi tahap yang berjalan, selalu di bawah isi tabnya. -->
        <BottomActions
            v-if="showActions"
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

        <!-- Navigasi langkah -->
        <div v-if="tab !== 'completion'" class="flex items-center justify-between gap-3 border-t border-line pt-5">
            <UiButton v-if="step > 0" variant="secondary" @click="step--">
                <template #icon>
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.83 10l3.94 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02Z" clip-rule="evenodd" />
                    </svg>
                </template>
                {{ t.projects.steps.previous }}
            </UiButton>
            <span v-else />

            <UiButton v-if="step < lastStep" @click="step++">
                {{ tr(t.projects.steps.next, { name: steps[step + 1]?.label ?? '' }) }}
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                </svg>
            </UiButton>
        </div>
    </div>
</template>
