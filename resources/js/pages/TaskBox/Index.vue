<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import {
    UiActionButton,
    UiBadge,
    UiCard,
    UiDateTime,
    UiListFooter,
    UiPageHeader,
    UiSlaBadge,
    UiTable,
    UiTd,
    UiTh,
    UiTooltip,
} from '@/components/ui';
import ListToolbar from '@/components/list/ListToolbar.vue';
import TabSelect from '@/components/list/TabSelect.vue';
import { useListQuery } from '@/composables/useListQuery';
import { tr, useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';
import { ideaTone, projectTone, shellTone, type Tone } from '@/lib/status';
import { cx, truncate } from '@/lib/format';
import type { ListQuery, Paginated, SlaState } from '@/types/models';

/**
 * Task Box terpadu (TaskBoxController). Kolom kiri: jenis approval + jumlah yang
 * menunggu. Kolom kanan: baris jenis yang dipilih, satu bentuk untuk semua jenis.
 */

type TypeKey =
    | 'idea_submission'
    | 'shell_submission'
    | 'project_proposal'
    | 'team_change'
    | 'plan_indicator_change'
    | 'budget_change'
    | 'leadership_change'
    | 'project_completion';

interface TaskType {
    key: TypeKey;
    label: string;
    count: number;
}

interface TaskRow {
    id: string;
    code: string | null;
    name: string | null;
    person: string | null;
    business_unit: string | null;
    unit: string | null;
    layer: number | null;
    layer_chain: Array<{ layer: number; name: string }>;
    status: { kind: 'idea' | 'project' | 'shell' | 'change'; key: string; label: string };
    note: string | null;
    description: string | null;
    date: string | null;
    sla: { state: SlaState | 'none'; due: string | null; left: number | null };
    action: { type: 'review' | 'create' | 'detail'; href: string; external: boolean } | null;
}

const props = defineProps<{
    types: TaskType[];
    type: TypeKey;
    tasks: Paginated<TaskRow>;
    tabs: Array<{ key: string; label: string; count: number }>;
    filters: ListQuery & { type: string; tab: string | null };
    businessUnits: string[];
}>();

const { t } = useLocale();
const { ideaStatus, projectStatus, shellStatus } = useLabels();
const tb = computed(() => t.value.taskBox);

const { filters, loading, sortBy, setPage, reset, hasActiveFilters } = useListQuery({
    url: route('taskbox.index'),
    initial: props.filters,
    only: ['tasks', 'tabs', 'filters', 'types'],
});

/** Ganti jenis = kunjungan baru tanpa filter jenis sebelumnya. */
const selectType = (key: TypeKey): void => {
    if (key === props.type) {
        return;
    }

    router.get(route('taskbox.index'), { type: key }, { preserveScroll: true });
};

const selectTab = (key: string): void => {
    filters.tab = key;
    filters.page = undefined;
    router.get(
        route('taskbox.index'),
        { ...props.filters, tab: key, page: undefined },
        { only: ['tasks', 'tabs', 'filters', 'types'], preserveState: true, preserveScroll: true, replace: true },
    );
};

const typeLabel = (row: TaskType | TypeKey): string => {
    const key = typeof row === 'string' ? row : row.key;
    const fallback = typeof row === 'string' ? props.types.find((x) => x.key === row)?.label : row.label;

    return tb.value.types[key] ?? fallback ?? key;
};

const total = computed(() => props.types.reduce((sum, x) => sum + x.count, 0));

const isIdea = computed(() => props.type === 'idea_submission');
const isChange = computed(() =>
    ['team_change', 'plan_indicator_change', 'budget_change', 'leadership_change'].includes(props.type),
);

const personHeader = computed(() => {
    if (props.type === 'idea_submission' || props.type === 'shell_submission') {
        return tb.value.columns.submitter;
    }

    return isChange.value ? tb.value.columns.requestedBy : tb.value.columns.leader;
});

const statusTone = (row: TaskRow): Tone => {
    switch (row.status.kind) {
        case 'idea':
            return ideaTone(row.status.key);
        case 'project':
            return projectTone(row.status.key);
        case 'shell':
            return shellTone(row.status.key);
        default:
            return 'warning';
    }
};

const statusLabel = (row: TaskRow): string => {
    switch (row.status.kind) {
        case 'idea':
            return ideaStatus(row.status.key, row.status.label);
        case 'project':
            return projectStatus(row.status.key, row.status.label);
        case 'shell':
            return shellStatus(row.status.key, row.status.label);
        default:
            return tb.value.pending;
    }
};

const actionLabel = (row: TaskRow): string | undefined => {
    if (row.action?.type !== 'create') {
        return undefined;
    }

    if (props.type === 'shell_submission') {
        return row.status.key === 'draft' ? tb.value.continueShell : tb.value.createShell;
    }

    return t.value.ideas.createProject;
};

const buOptions = computed(() => props.businessUnits.map((name) => ({ value: name, label: name })));

const sortProps = computed(() => ({ sort: filters.sort as string, dir: filters.dir }));
</script>

<template>
    <Head :title="tb.head" />

    <UiPageHeader :title="tb.title" :description="tb.description" />

    <div class="grid gap-5 lg:grid-cols-[17rem_minmax(0,1fr)] lg:items-start">
        <!-- ===== Kolom kiri: jenis approval ===== -->
        <UiCard flush class="lg:sticky lg:top-0">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-subtle">{{ tb.typesTitle }}</p>
                <UiBadge :tone="total > 0 ? 'brand' : 'neutral'">{{ total }}</UiBadge>
            </div>

            <nav
                class="scroll-slim flex gap-1 overflow-x-auto p-2 lg:flex-col lg:overflow-visible"
                :aria-label="tb.typesTitle"
            >
                <button
                    v-for="item in types"
                    :key="item.key"
                    type="button"
                    :aria-current="item.key === type ? 'page' : undefined"
                    :class="
                        cx(
                            'flex shrink-0 items-center justify-between gap-3 rounded-md border-l-4 px-3 py-2.5 text-left text-sm transition-colors lg:w-full',
                            item.key === type
                                ? 'border-brand bg-brand-soft font-semibold text-brand-ink'
                                : 'border-transparent text-ink-muted hover:bg-surface-muted hover:text-ink',
                        )
                    "
                    @click="selectType(item.key)"
                >
                    <span class="whitespace-nowrap lg:whitespace-normal">{{ typeLabel(item) }}</span>
                    <span
                        :class="
                            cx(
                                'inline-flex min-w-6 justify-center rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums',
                                item.count > 0 ? 'bg-brand text-white' : 'bg-surface-sunken text-ink-subtle',
                            )
                        "
                    >
                        {{ item.count }}
                    </span>
                </button>
            </nav>
        </UiCard>

        <!-- ===== Kolom kanan: baris jenis terpilih ===== -->
        <div class="min-w-0 space-y-4">
            <div>
                <h2 class="text-lg font-semibold text-ink">{{ typeLabel(type) }}</h2>
                <p class="mt-0.5 text-sm text-ink-muted">{{ tb.hints[type] }}</p>
            </div>

            <ListToolbar
                :filters="filters"
                :business-units="buOptions"
                :active="hasActiveFilters() || (isIdea && !!filters.tab && filters.tab !== 'pending')"
                :search-placeholder="tb.searchPlaceholder"
                @reset="reset"
            >
                <template v-if="isIdea" #extra>
                    <TabSelect :tabs="tabs" :active="filters.tab as string" @select="selectTab" />
                </template>
            </ListToolbar>

            <UiCard flush>
                <UiTable :loading="loading" :empty="tasks.data.length === 0" :empty-title="tb.emptyTitle" :empty-message="tb.emptyMessage">
                    <template #head>
                        <UiTh width="w-14" align="center">{{ t.fields.no }}</UiTh>
                        <UiTh sort-key="code" v-bind="sortProps" @sort="sortBy">{{ tb.columns.code }}</UiTh>
                        <UiTh sort-key="name" v-bind="sortProps" @sort="sortBy">{{ tb.columns.name }}</UiTh>
                        <UiTh>{{ personHeader }}</UiTh>
                        <UiTh>{{ tb.columns.businessUnit }}</UiTh>
                        <UiTh v-if="type !== 'shell_submission'" sort-key="layer" v-bind="sortProps" @sort="sortBy">{{ t.fields.layer }}</UiTh>
                        <UiTh>{{ t.fields.status }}</UiTh>
                        <UiTh v-if="type !== 'shell_submission'">{{ t.fields.sla }}</UiTh>
                        <UiTh sort-key="date" v-bind="sortProps" @sort="sortBy">
                            {{ isChange ? tb.columns.requestedAt : tb.columns.date }}
                        </UiTh>
                        <UiTh align="right">{{ t.fields.action }}</UiTh>
                    </template>

                    <tr v-for="(row, index) in tasks.data" :key="row.id" class="transition-colors hover:bg-surface-muted">
                        <UiTd align="center" muted>{{ (tasks.from ?? 0) + index }}</UiTd>

                        <UiTd nowrap>
                            <span class="font-mono text-xs font-semibold text-brand">{{ row.code ?? '-' }}</span>
                        </UiTd>

                        <UiTd strong>
                            <span :title="row.name ?? undefined">{{ truncate(row.name, 44) || t.common.untitled }}</span>
                            <p v-if="row.note === 'as_sponsor'" class="mt-0.5 text-[11px] font-normal text-ink-subtle">{{ tb.asSponsor }}</p>
                            <p v-else-if="row.note" class="mt-0.5 text-[11px] font-normal text-ink-subtle">
                                {{ tr(tb.legacy, { type: row.note }) }}
                            </p>
                            <p
                                v-if="isChange && row.description"
                                class="mt-0.5 text-xs font-normal text-ink-muted"
                                :title="row.description"
                            >
                                {{ truncate(row.description, 60) }}
                            </p>
                        </UiTd>

                        <UiTd>{{ row.person ?? '-' }}</UiTd>

                        <UiTd>
                            <p>{{ row.business_unit ?? '-' }}</p>
                            <p v-if="row.unit" class="text-xs text-ink-subtle">{{ row.unit }}</p>
                        </UiTd>

                        <UiTd v-if="type !== 'shell_submission'">
                            <UiTooltip v-if="row.layer_chain.length" :label="t.ideas.committeeLayers">
                                <UiBadge tone="neutral">L{{ row.layer }}</UiBadge>

                                <template #content>
                                    <p class="mb-1 font-semibold text-ink-subtle">{{ t.ideas.committeeLayers }}</p>
                                    <div
                                        v-for="p in row.layer_chain"
                                        :key="`${p.layer}-${p.name}`"
                                        class="flex items-center gap-2 whitespace-nowrap py-0.5"
                                    >
                                        <span
                                            class="inline-flex min-w-7 justify-center rounded px-1 py-px font-semibold"
                                            :class="p.layer === row.layer ? 'bg-brand-soft text-brand-ink' : 'bg-surface-muted text-ink-subtle'"
                                        >
                                            L{{ p.layer }}
                                        </span>
                                        <span :class="p.layer === row.layer ? 'font-semibold text-brand-ink' : 'text-ink-muted'">{{ p.name }}</span>
                                    </div>
                                </template>
                            </UiTooltip>
                            <UiBadge v-else-if="row.layer !== null" tone="neutral">L{{ row.layer }}</UiBadge>
                            <span v-else class="text-ink-subtle">-</span>
                        </UiTd>

                        <UiTd>
                            <UiBadge :tone="statusTone(row)" dot>{{ statusLabel(row) }}</UiBadge>
                        </UiTd>

                        <UiTd v-if="type !== 'shell_submission'" nowrap>
                            <UiSlaBadge :sla="row.sla" />
                        </UiTd>

                        <UiTd nowrap muted>
                            <UiDateTime :value="row.date" />
                        </UiTd>

                        <UiTd align="right">
                            <UiActionButton
                                v-if="row.action"
                                :action="row.action.type"
                                :label="actionLabel(row)"
                                :href="row.action.href"
                                :external="row.action.external"
                            />
                        </UiTd>
                    </tr>
                </UiTable>

                <UiListFooter v-model:per-page="filters.per_page" :meta="tasks" @page="setPage" />
            </UiCard>
        </div>
    </div>
</template>
