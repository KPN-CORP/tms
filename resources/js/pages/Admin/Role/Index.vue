<script setup lang="ts">
import { reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    UiBadge,
    UiActionButton,
    UiButton,
    UiCard,
    UiListFooter,
    UiPageHeader,
    UiTable,
    UiTd,
    UiTh,
} from '@/components/ui';
import { useClientTable } from '@/composables/useClientTable';
import { useConfirm } from '@/composables/useConfirm';
import { tr, useLocale } from '@/composables/useLocale';

interface RoleRow {
    id: number;
    name: string;
    permission_count: number;
    /** Nama per dimensi; daftar kosong berarti "semua" (RoleScopeService). */
    restrict: { business_units: string[]; companies: string[]; locations: string[]; employees: number };
    users_count: number;
    urls: { edit: string; assign: string; destroy: string };
}

const props = defineProps<{ roles: RoleRow[]; urls: { create: string } }>();

const { confirm } = useConfirm();
const { t } = useLocale();

const {
    rows: pageRoles,
    sort,
    dir,
    perPage,
    meta,
    sortBy,
    setPage,
} = useClientTable({
    rows: () => props.roles,
    columns: {
        name: (role) => role.name,
        permissions: (role) => role.permission_count,
        // Dimensi diurutkan dari jumlah pembatasnya -- makin kecil makin terbuka.
        business_units: (role) => role.restrict.business_units.length,
        companies: (role) => role.restrict.companies.length,
        locations: (role) => role.restrict.locations.length,
        employees: (role) => role.restrict.employees,
        users: (role) => role.users_count,
    },
    defaultSort: 'name',
});

type Dimension = 'business_units' | 'companies' | 'locations';

const DIMENSIONS: Dimension[] = ['business_units', 'companies', 'locations'];

/** Tampilkan 3 nama dulu; sisanya lewat "+N more" per sel. */
const PREVIEW = 3;
const expanded = reactive(new Set<string>());

const cellKey = (role: RoleRow, dimension: Dimension): string => `${role.id}:${dimension}`;

const visibleNames = (role: RoleRow, dimension: Dimension): string[] => {
    const names = role.restrict[dimension];

    return expanded.has(cellKey(role, dimension)) ? names : names.slice(0, PREVIEW);
};

const toggleNames = (role: RoleRow, dimension: Dimension): void => {
    const key = cellKey(role, dimension);

    if (expanded.has(key)) {
        expanded.delete(key);
    } else {
        expanded.add(key);
    }
};

const remove = async (role: RoleRow): Promise<void> => {
    const ok = await confirm({
        title: t.value.admin.roles.deleteTitle,
        message: tr(t.value.admin.roles.deleteMessage, { name: role.name }),
        confirmLabel: t.value.common.yesDelete,
        tone: 'danger',
    });

    if (ok) {
        router.delete(role.urls.destroy, { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="t.admin.roles.head" />

    <UiPageHeader :title="t.admin.roles.head" :description="t.admin.roles.description">
        <template #actions>
            <UiButton :href="urls.create">
                <template #icon>
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10 4.25a.75.75 0 0 1 .75.75v4.25H15a.75.75 0 0 1 0 1.5h-4.25V15a.75.75 0 0 1-1.5 0v-4.25H5a.75.75 0 0 1 0-1.5h4.25V5a.75.75 0 0 1 .75-.75Z" />
                    </svg>
                </template>
                {{ t.admin.roles.createRole }}
            </UiButton>
        </template>
    </UiPageHeader>

    <UiCard flush>
        <UiTable
            :empty="roles.length === 0"
            :empty-title="t.admin.roles.emptyTitle"
            :empty-message="t.admin.roles.emptyMessage"
        >
            <template #head>
                <UiTh sort-key="name" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.roles.role }}
                </UiTh>
                <UiTh sort-key="permissions" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.roles.permissions }}
                </UiTh>
                <UiTh v-for="dimension in DIMENSIONS" :key="dimension" :sort-key="dimension" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.roles.columns[dimension] }}
                </UiTh>
                <UiTh sort-key="employees" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.roles.columns.employees }}
                </UiTh>
                <UiTh sort-key="users" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.roles.users }}
                </UiTh>
                <UiTh align="right">{{ t.admin.roles.actions }}</UiTh>
            </template>

            <tr v-for="role in pageRoles" :key="role.id" class="align-top transition-colors hover:bg-surface-muted">
                <UiTd strong nowrap>{{ role.name }}</UiTd>

                <!-- Cukup jumlahnya; rinciannya ada di halaman Edit. -->
                <UiTd nowrap>
                    <span v-if="role.permission_count" class="inline-flex items-baseline gap-1">
                        <span class="font-semibold text-ink">{{ role.permission_count }}</span>
                        <span class="text-xs text-ink-subtle">{{ t.admin.roles.permissionUnit }}</span>
                    </span>
                    <span v-else class="text-ink-subtle">—</span>
                </UiTd>

                <!-- Dimensi kosong berarti "semua" untuk role ini, dan satu role
                     tanpa batas membuka seluruh dimensi itu (RoleScopeService). -->
                <UiTd v-for="dimension in DIMENSIONS" :key="dimension">
                    <span v-if="!role.restrict[dimension].length" class="text-xs text-ink-subtle">{{ t.admin.roles.all }}</span>
                    <div v-else class="flex max-w-[16rem] flex-wrap items-center gap-1">
                        <UiBadge v-for="name in visibleNames(role, dimension)" :key="name" tone="neutral">{{ name }}</UiBadge>
                        <button
                            v-if="role.restrict[dimension].length > PREVIEW"
                            type="button"
                            class="rounded px-1 text-xs font-semibold text-brand hover:underline"
                            :aria-expanded="expanded.has(cellKey(role, dimension))"
                            @click="toggleNames(role, dimension)"
                        >
                            {{
                                expanded.has(cellKey(role, dimension))
                                    ? t.admin.roles.showLess
                                    : tr(t.admin.roles.moreCount, { count: role.restrict[dimension].length - PREVIEW })
                            }}
                        </button>
                    </div>
                </UiTd>

                <UiTd nowrap>
                    <span v-if="role.restrict.employees" class="font-medium text-ink">{{ role.restrict.employees }}</span>
                    <span v-else class="text-xs text-ink-subtle">{{ t.admin.roles.all }}</span>
                </UiTd>

                <UiTd>{{ role.users_count }}</UiTd>

                <UiTd align="right">
                    <div class="flex items-center justify-end gap-2">
                        <UiActionButton action="assign" tone="neutral" :label="t.admin.roles.assignUsers" :href="role.urls.assign" />
                        <UiActionButton action="edit" :href="role.urls.edit" />
                        <UiActionButton action="delete" @click="remove(role)" />
                    </div>
                </UiTd>
            </tr>
        </UiTable>

        <UiListFooter v-model:per-page="perPage" :meta="meta" @page="setPage" />
    </UiCard>
</template>
