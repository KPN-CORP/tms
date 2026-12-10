<script setup lang="ts">
import { computed } from 'vue';
import { cx } from '@/lib/format';
import { tr, useLocale } from '@/composables/useLocale';

const props = withDefaults(
    defineProps<{
        page: number;
        lastPage: number;
        /** Jumlah nomor halaman di kiri/kanan halaman aktif. */
        siblings?: number;
    }>(),
    { siblings: 1 },
);

const emit = defineEmits<{ change: [page: number] }>();

const { t } = useLocale();

const GAP = '…';

/**
 * Jendela halaman: selalu tampilkan halaman pertama & terakhir, halaman aktif
 * beserta tetangganya, dan sisipkan '…' untuk lompatan. Dibangun dari angka
 * (bukan array `links` Laravel) supaya labelnya bersih dan bisa diterjemahkan.
 */
const pages = computed<Array<number | typeof GAP>>(() => {
    const { page, lastPage, siblings } = props;

    if (lastPage <= 1) {
        return [];
    }

    const candidates = new Set<number>([1, lastPage]);

    for (let i = page - siblings; i <= page + siblings; i++) {
        if (i >= 1 && i <= lastPage) {
            candidates.add(i);
        }
    }

    const sorted = [...candidates].sort((a, b) => a - b);
    const out: Array<number | typeof GAP> = [];

    sorted.forEach((value, index) => {
        const previous = sorted[index - 1];

        if (previous !== undefined && value - previous > 1) {
            out.push(GAP);
        }

        out.push(value);
    });

    return out;
});

const go = (page: number): void => {
    if (page >= 1 && page <= props.lastPage && page !== props.page) {
        emit('change', page);
    }
};

/** Daftar kosong (tidak ada data) tetap dihitung satu halaman. */
const last = computed(() => Math.max(1, props.lastPage));

const ITEM =
    'inline-flex h-8 min-w-8 items-center justify-center rounded-control border px-2 text-sm font-medium transition-colors';
const ARROW = cx(
    ITEM,
    'border-line bg-surface text-ink-muted shadow-sm hover:border-brand/40 hover:text-brand',
    'disabled:pointer-events-none disabled:opacity-40',
);

const ICON = {
    first: 'M15.79 14.77a.75.75 0 0 1-1.06.02l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 1 1 1.04 1.08L11.832 10l3.938 3.71a.75.75 0 0 1 .02 1.06Zm-6 0a.75.75 0 0 1-1.06.02l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 1 1 1.04 1.08L5.832 10l3.938 3.71a.75.75 0 0 1 .02 1.06Z',
    previous: 'M12.79 5.23a.75.75 0 0 1 .02 1.06L8.832 10l3.978 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.02.02Z',
    next: 'M7.21 14.77a.75.75 0 0 1-.02-1.06L11.168 10 7.19 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.02-.02Z',
    last: 'M10.21 14.77a.75.75 0 0 1 .02-1.06L14.168 10 10.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Zm-6 0a.75.75 0 0 1 .02-1.06L8.168 10 4.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z',
};
</script>

<template>
    <!-- Selalu tampil -- juga saat hanya satu halaman (tombol panah nonaktif),
         supaya kaki tabel tidak berubah bentuk antar daftar. -->
    <nav class="flex items-center gap-1" :aria-label="t.pagination.label">
        <button type="button" :class="ARROW" :disabled="page <= 1" :aria-label="t.pagination.first" :title="t.pagination.first" @click="go(1)">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" :d="ICON.first" clip-rule="evenodd" /></svg>
        </button>
        <button type="button" :class="ARROW" :disabled="page <= 1" :aria-label="t.pagination.previous" :title="t.pagination.previous" @click="go(page - 1)">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" :d="ICON.previous" clip-rule="evenodd" /></svg>
        </button>

        <!-- Layar sempit: cukup "Halaman X dari Y". -->
        <span class="px-2 text-sm text-ink-subtle sm:hidden">
            {{ tr(t.pagination.pageOf, { page: Math.min(page, last), last }) }}
        </span>

        <div class="hidden items-center gap-1 sm:flex">
            <template v-if="pages.length">
                <template v-for="(item, index) in pages" :key="`${item}-${index}`">
                    <span v-if="item === GAP" class="inline-flex h-8 min-w-6 items-center justify-center text-sm text-ink-subtle" aria-hidden="true">{{ GAP }}</span>

                    <button
                        v-else
                        type="button"
                        :class="
                            cx(
                                ITEM,
                                item === page
                                    ? 'border-brand bg-brand text-white shadow-sm'
                                    : 'border-line bg-surface text-ink-muted shadow-sm hover:border-brand/40 hover:text-brand',
                            )
                        "
                        :aria-current="item === page ? 'page' : undefined"
                        :aria-label="tr(t.pagination.page, { page: item })"
                        @click="go(item)"
                    >
                        {{ item }}
                    </button>
                </template>
            </template>

            <span v-else :class="cx(ITEM, 'border-brand bg-brand text-white shadow-sm')" aria-current="page">1</span>
        </div>

        <button type="button" :class="ARROW" :disabled="page >= last" :aria-label="t.pagination.next" :title="t.pagination.next" @click="go(page + 1)">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" :d="ICON.next" clip-rule="evenodd" /></svg>
        </button>
        <button type="button" :class="ARROW" :disabled="page >= last" :aria-label="t.pagination.last" :title="t.pagination.last" @click="go(last)">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" :d="ICON.last" clip-rule="evenodd" /></svg>
        </button>
    </nav>
</template>
