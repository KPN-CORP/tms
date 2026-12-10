<script setup lang="ts">
import { computed } from 'vue';
import UiPagination from './UiPagination.vue';
import UiSelect from './UiSelect.vue';
import { number } from '@/lib/format';
import { useLocale } from '@/composables/useLocale';
import type { Paginated } from '@/types/models';

/**
 * Kaki tabel: jumlah baris per halaman (kiri), keterangan rentang data, dan
 * navigasi halaman (kanan).
 *
 * Baris per halaman memakai UiSelect (dropdown kit yang sama dengan filter),
 * bukan <select> bawaan browser yang panahnya menimpa teks.
 */
const props = defineProps<{
    /** Paginator apa pun -- hanya meta-nya yang dipakai. */
    meta: Pick<Paginated<unknown>, 'current_page' | 'last_page' | 'from' | 'to' | 'total'>;
}>();

const perPage = defineModel<number | string | undefined>('perPage');

const emit = defineEmits<{ page: [page: number] }>();

const { t } = useLocale();

/** Sama dengan whitelist di Concerns\HasListQuery. */
const PER_PAGE_OPTIONS = [10, 25, 50, 100];

/** Nilai kosong berarti bawaan server (10). */
const activePerPage = computed(() => Number(perPage.value ?? 10) || 10);

const perPageOptions = PER_PAGE_OPTIONS.map((option) => ({ value: option, label: String(option) }));

const choose = (option: number): void => {
    if (option && option !== activePerPage.value) {
        perPage.value = option;
    }
};
</script>

<template>
    <div
        class="flex flex-col gap-3 border-t border-line bg-surface-muted/40 px-5 py-3 md:flex-row md:items-center md:justify-between"
    >
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
            <div class="flex items-center gap-2.5">
                <label id="rows-per-page-label" for="rows-per-page" class="text-xs font-medium text-ink-subtle">
                    {{ t.list.rowsPerPage }}
                </label>

                <UiSelect
                    id="rows-per-page"
                    class="w-20"
                    :model-value="activePerPage"
                    :options="perPageOptions"
                    :search-threshold="99"
                    @update:model-value="choose(Number($event))"
                />
            </div>

            <p class="text-sm text-ink-subtle">
                <template v-if="props.meta.total > 0">
                    {{ t.list.showing }}
                    <span class="font-semibold text-ink">{{ number(meta.from) }}–{{ number(meta.to) }}</span>
                    {{ t.list.showingOf }}
                    <span class="font-semibold text-ink">{{ number(meta.total) }}</span>
                    {{ t.pagination.results }}
                </template>
                <template v-else>{{ t.list.noResults }}</template>
            </p>
        </div>

        <UiPagination
            :page="meta.current_page"
            :last-page="meta.last_page"
            @change="emit('page', $event)"
        />
    </div>
</template>
