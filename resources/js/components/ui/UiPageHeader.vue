<script setup lang="ts">
import { computed, useSlots } from 'vue';
import { route } from 'ziggy-js';
import AppLink from './AppLink.vue';
import { useLocale } from '@/composables/useLocale';

/**
 * Kepala halaman: judul (+ keterangan / baris meta) di kiri, breadcrumb di
 * kanan, tombol aksi di bawah breadcrumb.
 *
 *  - Halaman daftar: cukup `title` + `description`, tanpa breadcrumb.
 *  - Halaman anak (form, detail): beri `backHref` + `backLabel` (+ `current`).
 *    Breadcrumb dibentuk sendiri: Home › backLabel › current. Ini menggantikan
 *    tombol "Back to list" yang dulu sejajar dengan badge status.
 *  - `breadcrumbs` dipakai bila jejaknya lebih dari satu tingkat.
 *  - Slot `#meta` untuk ID, status, layer -- tampil satu baris di bawah judul.
 */
export interface Crumb {
    label: string;
    href?: string;
    /** Halaman tujuan bukan respons Inertia -- lihat AppLink. */
    external?: boolean;
}

const props = defineProps<{
    title: string;
    description?: string;
    /** Halaman induk; tanpa ini (dan tanpa `breadcrumbs`) tidak ada breadcrumb. */
    backHref?: string;
    /** Nama halaman induk; bawaannya "Back to list". */
    backLabel?: string;
    backExternal?: boolean;
    /** Nama halaman ini di breadcrumb; bawaannya "Detail". */
    current?: string;
    /** Jejak lengkap (tanpa Home); menimpa backHref/backLabel/current. */
    breadcrumbs?: Crumb[];
}>();

const slots = useSlots();
const { t } = useLocale();

const crumbs = computed<Crumb[]>(() => {
    if (props.breadcrumbs?.length) {
        return props.breadcrumbs;
    }

    if (!props.backHref) {
        return [];
    }

    return [
        { label: props.backLabel ?? t.value.common.backToList, href: props.backHref, external: props.backExternal },
        { label: props.current ?? t.value.common.detail },
    ];
});

const home = route('dashboard');
</script>

<template>
    <div class="mb-6 flex flex-col-reverse gap-3 md:flex-row md:items-start md:justify-between md:gap-6">
        <div class="min-w-0">
            <h1 class="text-xl font-bold leading-tight text-ink">{{ title }}</h1>
            <p v-if="description" class="mt-1 text-sm text-ink-subtle">{{ description }}</p>
            <div v-if="slots.meta" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                <slot name="meta" />
            </div>
        </div>

        <div v-if="crumbs.length || slots.actions" class="flex shrink-0 flex-col gap-3 md:items-end">
            <nav v-if="crumbs.length" :aria-label="t.common.breadcrumb">
                <ol class="flex flex-wrap items-center gap-1.5 text-xs">
                    <li>
                        <AppLink :href="home" class="flex items-center text-ink-subtle transition-colors hover:text-brand">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m3 12 2-2m0 0 7-7 7 7M5 10v10a1 1 0 0 0 1 1h3m10-11 2 2m-2-2v10a1 1 0 0 1-1 1h-3m-6 0a1 1 0 0 0 1-1v-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v4a1 1 0 0 0 1 1m-6 0h6" />
                            </svg>
                            <span class="sr-only">Dashboard</span>
                        </AppLink>
                    </li>

                    <li v-for="(crumb, index) in crumbs" :key="index" class="flex min-w-0 items-center gap-1.5">
                        <svg class="h-3.5 w-3.5 shrink-0 text-ink-subtle/70" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                        </svg>

                        <AppLink
                            v-if="crumb.href && index < crumbs.length - 1"
                            :href="crumb.href"
                            :external="crumb.external"
                            class="truncate font-medium text-ink-subtle transition-colors hover:text-brand"
                        >
                            {{ crumb.label }}
                        </AppLink>
                        <span v-else class="truncate font-semibold text-ink" aria-current="page">{{ crumb.label }}</span>
                    </li>
                </ol>
            </nav>

            <div v-if="slots.actions" class="flex flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </div>
    </div>
</template>
