<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    UiBadge,
    UiActionButton,
    UiButton,
    UiCard,
    UiField,
    UiInput,
    UiListFooter,
    UiModal,
    UiPageHeader,
    UiTable,
    UiTd,
    UiTh,
} from '@/components/ui';
import { useClientTable } from '@/composables/useClientTable';
import { useConfirm } from '@/composables/useConfirm';
import { tr, useLocale } from '@/composables/useLocale';

interface RequiredRole {
    role: string;
    total: number;
}

interface Category {
    id: number;
    code: string;
    name: string;
    leader_grade_min: number | null;
    leader_grade_max: number | null;
    sponsor_grade_min: number | null;
    sponsor_grade_max: number | null;
    max_team_members: number | null;
    required_roles: RequiredRole[];
    is_active: boolean;
    urls: { edit: string; update: string; toggle: string; destroy: string };
}

const props = defineProps<{
    categories: Category[];
    editing: {
        id: number;
        name: string;
        code: string;
        leader_grade_min: number | null;
        leader_grade_max: number | null;
        sponsor_grade_min: number | null;
        sponsor_grade_max: number | null;
        max_team_members: number | null;
        required_roles: RequiredRole[];
    } | null;
    urls: { index: string; store: string; update: string | null };
}>();

const { confirm } = useConfirm();
const { t } = useLocale();

const {
    rows: pageCategories,
    sort,
    dir,
    perPage,
    meta,
    sortBy,
    setPage,
} = useClientTable({
    rows: () => props.categories,
    columns: {
        code: (category) => category.code,
        name: (category) => category.name,
        // Rentang grade diurutkan dari batas bawahnya — itu yang menentukan
        // siapa yang mulai memenuhi syarat.
        leader_grade: (category) => category.leader_grade_min,
        sponsor_grade: (category) => category.sponsor_grade_min,
        max_team: (category) => category.max_team_members,
        required_roles: (category) => category.required_roles.length,
    },
    defaultSort: 'code',
});

/**
 * Satu form untuk tambah & ubah, di dalam POPUP. Tombol Edit membuka popup
 * langsung dari data baris (tanpa request); `editing` dari server (`?edit=`,
 * tautan lama) tetap dihormati dengan membuka popup saat halaman dimuat.
 */
interface Values {
    name: string;
    code: string;
    leader_grade_min: string;
    leader_grade_max: string;
    sponsor_grade_min: string;
    sponsor_grade_max: string;
    max_team_members: string;
    roles: string[];
    totals: string[];
}

const asText = (value: number | null | undefined): string => (value === null || value === undefined ? '' : String(value));

type Editable = NonNullable<typeof props.editing>;

const valuesOf = (source: Editable | null): Values => ({
    name: source?.name ?? '',
    code: source?.code ?? '',
    leader_grade_min: asText(source?.leader_grade_min),
    leader_grade_max: asText(source?.leader_grade_max),
    sponsor_grade_min: asText(source?.sponsor_grade_min),
    sponsor_grade_max: asText(source?.sponsor_grade_max),
    max_team_members: asText(source?.max_team_members),
    roles: (source?.required_roles ?? []).map((r) => r.role),
    totals: (source?.required_roles ?? []).map((r) => String(r.total)),
});

const form = useForm<Values>(valuesOf(null));

const modalOpen = ref(false);
/** Kategori yang sedang diubah (null = tambah baru) dan URL update-nya. */
const editingCode = ref<string | null>(null);
const updateUrl = ref<string | null>(null);

// Baris role dikelola terpisah lalu disalin ke roles[]/totals[] saat submit,
// karena server menerimanya sebagai dua array sejajar.
const roleRows = reactive<RequiredRole[]>([]);

const openForm = (source: Editable | null, url: string | null): void => {
    form.defaults(valuesOf(source));
    form.reset();
    form.clearErrors();
    roleRows.splice(0, roleRows.length, ...(source?.required_roles ?? []).map((r) => ({ ...r })));

    if (!roleRows.length) {
        roleRows.push({ role: '', total: 1 });
    }

    editingCode.value = source?.code ?? null;
    updateUrl.value = url;
    modalOpen.value = true;
};

const openCreate = (): void => openForm(null, null);
const openEdit = (category: Category): void => openForm(category, category.urls.update);

if (props.editing) {
    openForm(props.editing, props.urls.update);
}

const submitting = ref(false);

const submit = (): void => {
    form.roles = roleRows.map((row) => row.role);
    form.totals = roleRows.map((row) => String(row.total));
    submitting.value = true;

    // Popup ditutup hanya bila tersimpan; error validasi tetap tampil di popup.
    const done = {
        preserveScroll: true,
        onSuccess: () => (modalOpen.value = false),
        onFinish: () => (submitting.value = false),
    };

    if (updateUrl.value) {
        form.put(updateUrl.value, done);
    } else {
        form.post(props.urls.store, done);
    }
};

const toggle = (category: Category): void => {
    router.post(category.urls.toggle, {}, { preserveScroll: true });
};

const remove = async (category: Category): Promise<void> => {
    const ok = await confirm({
        title: t.value.admin.category.deleteTitle,
        message: tr(t.value.admin.category.deleteMessage, { name: category.name }),
        confirmLabel: t.value.common.yesDelete,
        tone: 'danger',
    });

    if (ok) {
        router.delete(category.urls.destroy, { preserveScroll: true });
    }
};

const grade = (min: number | null, max: number | null): string =>
    min === null && max === null ? '—' : `${min ?? '—'} – ${max ?? '—'}`;
</script>

<template>
    <Head :title="t.admin.category.head" />

    <UiPageHeader :title="t.admin.category.head" :description="t.admin.category.description">
        <template #actions>
            <UiButton @click="openCreate">
                <template #icon>
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                </template>
                {{ t.admin.category.addTitle }}
            </UiButton>
        </template>
    </UiPageHeader>

    <UiCard flush :title="t.admin.category.listTitle">
        <UiTable
            :empty="categories.length === 0"
            :empty-title="t.admin.category.emptyTitle"
            :empty-message="t.admin.category.emptyMessage"
        >
            <template #head>
                <UiTh sort-key="code" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.category.code }}
                </UiTh>
                <UiTh sort-key="name" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.category.name }}
                </UiTh>
                <UiTh sort-key="leader_grade" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.category.leaderGrade }}
                </UiTh>
                <UiTh sort-key="sponsor_grade" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.category.sponsorGrade }}
                </UiTh>
                <UiTh sort-key="max_team" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.category.maxTeam }}
                </UiTh>
                <UiTh sort-key="required_roles" :sort="sort" :dir="dir" @sort="sortBy">
                    {{ t.admin.category.requireRole }}
                </UiTh>
                <UiTh align="right">{{ t.admin.category.actions }}</UiTh>
            </template>

            <tr v-for="category in pageCategories" :key="category.id" class="align-top transition-colors hover:bg-surface-muted">
                <UiTd strong>{{ category.code }}</UiTd>
                <UiTd>{{ category.name }}</UiTd>
                <UiTd nowrap>{{ grade(category.leader_grade_min, category.leader_grade_max) }}</UiTd>
                <UiTd nowrap>{{ grade(category.sponsor_grade_min, category.sponsor_grade_max) }}</UiTd>
                <UiTd>{{ category.max_team_members ?? '—' }}</UiTd>

                <UiTd>
                    <span v-if="!category.required_roles.length" class="text-ink-subtle">—</span>
                    <span v-else class="flex flex-wrap gap-1">
                        <UiBadge v-for="role in category.required_roles" :key="role.role" tone="neutral">
                            {{ role.role }} × {{ role.total }}
                        </UiBadge>
                    </span>
                </UiTd>

                <UiTd align="right">
                    <div class="flex items-center justify-end gap-2">
                        <UiActionButton
                            action="toggle"
                            :tone="category.is_active ? 'success' : 'neutral'"
                            :label="category.is_active ? t.admin.category.active : t.admin.category.inactive"
                            @click="toggle(category)"
                        />
                        <UiActionButton action="edit" @click="openEdit(category)" />
                        <UiActionButton action="delete" @click="remove(category)" />
                    </div>
                </UiTd>
            </tr>
        </UiTable>

        <UiListFooter v-model:per-page="perPage" :meta="meta" @page="setPage" />
    </UiCard>

    <!-- Form tambah / ubah di popup, supaya daftar tetap menjadi isi utama halaman. -->
    <UiModal
        v-model="modalOpen"
        size="lg"
        :title="editingCode ? tr(t.admin.category.editTitle, { code: editingCode }) : t.admin.category.addTitle"
        :close-on-backdrop="false"
    >
        <form id="category-form" class="space-y-5" @submit.prevent="submit">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_10rem]">
                <UiField :label="t.admin.category.name" required :error="form.errors.name">
                    <UiInput v-model="form.name" />
                </UiField>

                <UiField :label="t.admin.category.code" required :error="form.errors.code">
                    <UiInput v-model="form.code" />
                </UiField>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <UiField :label="t.admin.category.leaderGradeMin" :error="form.errors.leader_grade_min">
                    <UiInput v-model="form.leader_grade_min" type="number" />
                </UiField>

                <UiField :label="t.admin.category.leaderGradeMax" :error="form.errors.leader_grade_max">
                    <UiInput v-model="form.leader_grade_max" type="number" />
                </UiField>

                <UiField :label="t.admin.category.sponsorGradeMin" :error="form.errors.sponsor_grade_min">
                    <UiInput v-model="form.sponsor_grade_min" type="number" />
                </UiField>

                <UiField :label="t.admin.category.sponsorGradeMax" :error="form.errors.sponsor_grade_max">
                    <UiInput v-model="form.sponsor_grade_max" type="number" />
                </UiField>

                <UiField :label="t.admin.category.maxPersonInTeam" required :error="form.errors.max_team_members">
                    <UiInput v-model="form.max_team_members" type="number" />
                </UiField>
            </div>

            <div class="border-t border-line pt-4">
                <p class="block text-xs font-medium text-ink-label">{{ t.admin.category.requireRole }}</p>
                <p class="mb-3 mt-0.5 text-xs text-ink-subtle">{{ t.admin.category.requireRoleHint }}</p>

                <!-- Judul kolom: angka di kanan = jumlah orang, bukan urutan. -->
                <div class="mb-1 flex items-center gap-2 text-[0.6875rem] font-semibold uppercase tracking-wide text-ink-subtle">
                    <span class="min-w-0 flex-1">{{ t.admin.category.roleColumn }}</span>
                    <span class="w-24 shrink-0">{{ t.admin.category.peopleColumn }}</span>
                    <span v-if="roleRows.length > 1" class="w-8 shrink-0" aria-hidden="true" />
                </div>

                <div class="space-y-2">
                    <div v-for="(row, index) in roleRows" :key="index" class="flex items-center gap-2">
                        <UiInput
                            v-model="row.role"
                            :placeholder="t.admin.category.rolePlaceholder"
                            :aria-label="t.admin.category.roleColumn"
                            class="min-w-0 flex-1"
                        />
                        <div class="w-24 shrink-0">
                            <UiInput
                                v-model.number="row.total"
                                type="number"
                                min="1"
                                :placeholder="t.admin.category.qtyPlaceholder"
                                :aria-label="t.admin.category.peopleColumn"
                            />
                        </div>
                        <button
                            v-if="roleRows.length > 1"
                            type="button"
                            class="shrink-0 rounded p-2 text-danger transition-colors hover:bg-danger-soft"
                            :aria-label="t.admin.category.removeRole"
                            @click="roleRows.splice(index, 1)"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <UiActionButton action="add" tone="neutral" :label="t.admin.category.addRole" class="mt-2" @click="roleRows.push({ role: '', total: 1 })" />
            </div>
        </form>

        <template #footer="{ close }">
            <UiButton variant="secondary" @click="close">{{ t.common.cancel }}</UiButton>
            <UiButton type="submit" form="category-form" :loading="submitting">
                {{ editingCode ? t.common.update : t.common.add }}
            </UiButton>
        </template>
    </UiModal>
</template>
