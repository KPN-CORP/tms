<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import {
    UiBadge,
    UiCard,
    UiListFooter,
    UiPageHeader,
    UiTable,
    UiTd,
    UiTh,
} from '@/components/ui';
import ListToolbar from '@/components/list/ListToolbar.vue';
import TabSelect from '@/components/list/TabSelect.vue';
import StatusCards from '@/components/list/StatusCards.vue';
import MetricNotice from '@/components/list/MetricNotice.vue';
import RowActions from '@/components/list/RowActions.vue';
import { useListQuery } from '@/composables/useListQuery';
import { useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';
import { projectTone } from '@/lib/status';
import type { Tone } from '@/lib/status';
import { truncate } from '@/lib/format';
import type { StageKey } from '@/components/projects/types';
import type { ListQuery, Paginated, ProjectStatus } from '@/types/models';

interface PersonCell {
    name: string | null;
    employee_id: string | null;
}

interface ProjectRow {
    id: number;
    project_id: string;
    project_name: string | null;
    project_category: string | null;
    stage: StageKey;
    stage_label: string;
    status: ProjectStatus;
    status_label: string;
    leader: PersonCell | null;
    sponsor: PersonCell | null;
    can_edit: boolean;
    urls: { edit: string; view: string };
}

/**
 * My Project: semua project user di satu daftar. Kartu di atas menyaring TAHAP,
 * dropdown Status menyaring status di dalam tahap itu.
 */
const props = defineProps<{
    projects: Paginated<ProjectRow>;
    filters: ListQuery & { stage: StageKey | null; tab: string; metric: string | null };
    businessUnits: string[];
    stages: Array<{ key: StageKey; label: string; count: number }>;
    tabs: Array<{ key: string; label: string; count: number }>;
    detailIsExternal: boolean;
    metric: string | null;
    metricLabel: string | null;
}>();

const { t } = useLocale();
const { projectStatus, metric: metricText } = useLabels();

const listUrl = route('projects.index');

const { filters, loading, apply, sortBy, setPage, reset, hasActiveFilters } = useListQuery({
    url: listUrl,
    initial: props.filters,
    only: ['projects', 'stages', 'tabs', 'filters'],
});

/** Ganti tahap mengosongkan status; useListQuery memuat ulang sendiri. */
const selectStage = (key: string): void => {
    filters.tab = undefined;
    filters.stage = key === 'all' ? undefined : key;
};

const selectTab = (key: string): void => {
    filters.tab = key;
    filters.page = undefined;
    apply();
};

const buOptions = computed(() => props.businessUnits.map((name) => ({ value: name, label: name })));

const STAGE_TONES: Record<string, Tone> = {
    proposal: 'warning',
    implementation: 'info',
    completion: 'success',
};
const stageTone = (key: string): Tone => STAGE_TONES[key] ?? 'neutral';
</script>

<template>
    <Head :title="t.projects.listTitle" />

    <UiPageHeader :title="t.projects.listTitle" :description="t.projects.listSubtitle" />

    <MetricNotice
        v-if="metric && metricLabel"
        :label="metricText(metric, metricLabel)"
        :clear-href="listUrl"
    />

    <!-- Kartu hitungan per tahap; klik = saring, klik lagi = semua tahap. -->
    <StatusCards class="mb-4" :items="stages" :active="(filters.stage as string) || 'all'" :tone-of="stageTone" @select="selectStage" />

    <ListToolbar
        :filters="filters"
        :business-units="buOptions"
        :active="hasActiveFilters() || (!!filters.tab && filters.tab !== 'all')"
        :search-placeholder="t.projects.searchPlaceholder"
        @reset="reset"
    >
        <template #extra>
            <TabSelect :tabs="tabs" :active="(filters.tab as string) || 'all'" @select="selectTab" />
        </template>
    </ListToolbar>

    <UiCard flush>
        <UiTable
            :loading="loading"
            :empty="projects.data.length === 0"
            :empty-title="t.projects.emptyTitle"
            :empty-message="t.projects.emptyMessage"
        >
            <template #head>
                <UiTh width="w-14" align="center">{{ t.fields.no }}</UiTh>
                <UiTh sort-key="project_id" :sort="filters.sort as string" :dir="filters.dir" @sort="sortBy">{{ t.fields.projectId }}</UiTh>
                <UiTh sort-key="project_name" :sort="filters.sort as string" :dir="filters.dir" @sort="sortBy">{{ t.fields.projectName }}</UiTh>
                <UiTh sort-key="project_category" :sort="filters.sort as string" :dir="filters.dir" @sort="sortBy">{{ t.fields.category }}</UiTh>
                <UiTh>{{ t.fields.leader }}</UiTh>
                <UiTh>{{ t.fields.sponsor }}</UiTh>
                <UiTh sort-key="stage" :sort="filters.sort as string" :dir="filters.dir" @sort="sortBy">{{ t.projects.stage }}</UiTh>
                <UiTh sort-key="status" :sort="filters.sort as string" :dir="filters.dir" @sort="sortBy">{{ t.fields.status }}</UiTh>
                <UiTh align="right">{{ t.fields.action }}</UiTh>
            </template>

            <tr v-for="(project, index) in projects.data" :key="project.id" class="transition-colors hover:bg-surface-muted">
                <UiTd align="center" muted>{{ (projects.from ?? 0) + index }}</UiTd>

                <UiTd nowrap>
                    <span class="font-mono text-xs font-semibold text-brand">{{ project.project_id }}</span>
                </UiTd>

                <UiTd strong>
                    <span :title="project.project_name ?? undefined">
                        {{ truncate(project.project_name, 44) || t.common.untitled }}
                    </span>
                </UiTd>

                <UiTd>{{ project.project_category ?? '-' }}</UiTd>

                <UiTd>
                    <p class="text-ink">{{ project.leader?.name ?? '-' }}</p>
                    <p v-if="project.leader?.employee_id" class="text-xs text-ink-subtle">
                        {{ project.leader.employee_id }}
                    </p>
                </UiTd>

                <UiTd>
                    <p class="text-ink">{{ project.sponsor?.name ?? '-' }}</p>
                    <p v-if="project.sponsor?.employee_id" class="text-xs text-ink-subtle">
                        {{ project.sponsor.employee_id }}
                    </p>
                </UiTd>

                <UiTd>
                    <UiBadge :tone="stageTone(project.stage)">
                        {{ t.projects.stages[project.stage] ?? project.stage_label }}
                    </UiBadge>
                </UiTd>

                <UiTd>
                    <UiBadge :tone="projectTone(project.status)" dot>
                        {{ projectStatus(project.status, project.status_label) }}
                    </UiBadge>
                </UiTd>

                <UiTd align="right">
                    <RowActions
                        :edit-href="project.can_edit ? project.urls.edit : null"
                        :view-href="project.urls.view"
                        :external="detailIsExternal"
                    />
                </UiTd>
            </tr>
        </UiTable>

        <UiListFooter v-model:per-page="filters.per_page" :meta="projects" @page="setPage" />
    </UiCard>
</template>
