<script setup lang="ts">
import { computed, toRef, useSlots } from 'vue';
import { route } from 'ziggy-js';
import { tr, useLocale } from '@/composables/useLocale';
import UiInput from '../ui/UiInput.vue';
import UiSelect from '../ui/UiSelect.vue';
import { useRemoteOptions } from '@/composables/useRemoteOptions';
import type { ListQuery, SelectOption } from '@/types/models';

/**
 * Kartu filter untuk semua halaman daftar: pencarian + Business Unit + Unit
 * (+ Status opsional, + slot `#extra` untuk TabSelect). Kartu hitungan per
 * status (StatusCards) sengaja di LUAR kartu ini, di atasnya.
 *
 * Berdiri SENDIRI di atas kartu tabel (bukan header tabel), supaya bisa
 * dipakai ulang dan tabelnya tetap bersih. Bila ada filter aktif, muncul
 * baris bawah "N filter aktif" + tombol hapus semua filter.
 *
 * Dua keluarga filter hidup berdampingan di aplikasi ini:
 *  - berbasis NAMA (`bu` / `unit`, snapshot dari Darwinbox) — My Ideas,
 *    My Project, Dashboard;
 *  - berbasis FK lokal (`business_unit_id` / `department_id`) — halaman admin.
 *
 * Keduanya ditangani di sini lewat `buField`/`unitField` dan `units`, supaya
 * perilaku filter (debounce, cascade, reset) hanya punya satu implementasi.
 */
const props = withDefaults(
    defineProps<{
        filters: ListQuery;
        businessUnits?: SelectOption[] | null;
        /**
         * Daftar Unit yang sudah ada di klien. Bila dibiarkan kosong dan
         * `buField` memakai nama, Unit diambil dari endpoint hcis sesuai BU
         * terpilih — daftarnya terlalu besar untuk dikirim seluruhnya.
         */
        units?: SelectOption[] | null;
        statuses?: SelectOption[] | null;
        buField?: 'bu' | 'business_unit_id';
        unitField?: 'unit' | 'department_id';
        /** Dibiarkan kosong berarti pakai teks bawaan dari kamus. */
        searchPlaceholder?: string | null;
        active?: boolean;
    }>(),
    {
        businessUnits: null,
        units: null,
        statuses: null,
        buField: 'bu',
        unitField: 'unit',
        searchPlaceholder: null,
        active: false,
    },
);

const emit = defineEmits<{ reset: [] }>();

const filled = (value: unknown): boolean => value !== undefined && value !== null && value !== '';

/** Jumlah filter yang sedang dipakai; tab "all" bukan filter. */
const activeCount = computed(() => {
    const f = props.filters;
    const count = [f.q, f[props.buField], f[props.unitField], f.status].filter(filled).length;

    return count + (filled(f.tab) && f.tab !== 'all' ? 1 : 0);
});

const slots = useSlots();
const { t } = useLocale();

const placeholder = computed(() => props.searchPlaceholder ?? t.value.list.searchPlaceholder);

const selectedBu = computed(() => props.filters[props.buField] as string | number | undefined);

/** Hanya untuk filter berbasis nama; FK lokal selalu memakai daftar `units`. */
const remote = useRemoteOptions(route('org.unit-names'), toRef(() => (props.units ? undefined : selectedBu.value)));

const unitOptions = computed<SelectOption[]>(() => {
    if (!props.units) {
        return remote.options.value;
    }

    const bu = selectedBu.value;

    return bu ? props.units.filter((option) => String(option.parent ?? '') === String(bu)) : props.units;
});

/** Ganti Business Unit mengosongkan Unit agar kombinasinya tidak tertinggal. */
const onBuChange = (value: string | number | null | undefined): void => {
    props.filters[props.buField] = value ?? undefined;
    props.filters[props.unitField] = undefined;
};
</script>

<template>
    <section class="mb-5 rounded-card border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-3 p-4 lg:flex-row lg:items-end">
            <!-- Pencarian mengambil sisa lebar: ini filter yang paling sering dipakai. -->
            <div class="min-w-0 lg:flex-1">
                <label for="list-search" class="mb-1 block text-xs font-medium text-ink-label">{{ t.list.search }}</label>
                <UiInput id="list-search" v-model="filters.q" type="search" :placeholder="placeholder">
                    <template #leading>
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 3.383 9.838l3.89 3.889a.75.75 0 1 0 1.06-1.06l-3.889-3.89A5.5 5.5 0 0 0 9 3.5ZM5 9a4 4 0 1 1 8 0 4 4 0 0 1-8 0Z" clip-rule="evenodd" />
                        </svg>
                    </template>
                </UiInput>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:flex lg:items-end [&>*]:lg:w-52">
                <div v-if="businessUnits">
                    <label class="mb-1 block text-xs font-medium text-ink-label">{{ t.list.businessUnit }}</label>
                    <UiSelect
                        :model-value="filters[buField] as string | number | null"
                        :options="businessUnits"
                        :placeholder="t.list.allBusinessUnits"
                        @update:model-value="onBuChange"
                    />
                </div>

                <div v-if="businessUnits">
                    <label class="mb-1 block text-xs font-medium text-ink-label">{{ t.list.unit }}</label>
                    <UiSelect
                        :model-value="filters[unitField] as string | number | null"
                        :options="unitOptions"
                        :disabled="remote.loading.value"
                        :placeholder="t.list.allUnits"
                        @update:model-value="filters[unitField] = $event ?? undefined"
                    />
                </div>

                <div v-if="statuses">
                    <label class="mb-1 block text-xs font-medium text-ink-label">{{ t.list.status }}</label>
                    <UiSelect v-model="filters.status" :options="statuses" :placeholder="t.list.allStatuses" />
                </div>

                <slot name="extra" />
            </div>

            <div v-if="slots.actions" class="flex items-end gap-2 lg:ml-auto">
                <slot name="actions" />
            </div>
        </div>

        <!-- Ringkasan filter aktif + hapus semua. -->
        <div
            v-if="active && activeCount"
            class="flex items-center justify-between gap-3 rounded-b-card border-t border-line bg-surface-muted/60 px-4 py-2"
        >
            <p class="flex items-center gap-2 text-xs text-ink-subtle">
                <svg class="h-3.5 w-3.5 text-brand" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M2.628 1.601C5.028 1.206 7.49 1 10 1s4.973.206 7.372.601a.75.75 0 0 1 .628.74v2.288a2.25 2.25 0 0 1-.659 1.59l-4.682 4.683a2.25 2.25 0 0 0-.659 1.59v3.037c0 .684-.31 1.33-.844 1.757l-1.937 1.55A.75.75 0 0 1 8 18.25v-5.757a2.25 2.25 0 0 0-.659-1.591L2.659 6.22A2.25 2.25 0 0 1 2 4.629V2.34a.75.75 0 0 1 .628-.74Z" clip-rule="evenodd" />
                </svg>
                {{ tr(t.list.filtersApplied, { count: activeCount }) }}
            </p>

            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-control px-2 py-1 text-xs font-semibold text-brand transition-colors hover:bg-brand-soft"
                @click="emit('reset')"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                </svg>
                {{ t.list.clearFilters }}
            </button>
        </div>
    </section>
</template>
