<script setup lang="ts">
import { computed } from 'vue';
import { useLabels } from '@/lib/labels';
import type { Tone } from '@/lib/status';

/**
 * Kartu hitungan per status di atas filter daftar. Angkanya diambil dari
 * `tabs` yang sudah dikirim controller (sadar search & filter), jadi tidak ada
 * query tambahan. Klik kartu = pilih tab itu; klik lagi = kembali ke "all".
 */
export interface StatusCardItem {
    key: string;
    label: string;
    count: number;
}

const props = defineProps<{
    items: StatusCardItem[];
    /** Tab aktif; kartu yang cocok diberi bingkai. */
    active: string;
    /** Nada per kunci tab -- biasanya fungsi nada badge status halaman itu. */
    toneOf: (key: string) => Tone;
}>();

const emit = defineEmits<{ select: [key: string] }>();

const { tab } = useLabels();

interface ToneStyle {
    bar: string;
    icon: string;
    ring: string;
}

const NEUTRAL: ToneStyle = { bar: 'border-l-neutral', icon: 'bg-neutral-soft text-neutral-ink', ring: 'ring-neutral' };

const TONES: Record<string, ToneStyle> = {
    neutral: NEUTRAL,
    info: { bar: 'border-l-info', icon: 'bg-info-soft text-info-ink', ring: 'ring-info' },
    warning: { bar: 'border-l-warning', icon: 'bg-warning-soft text-warning-ink', ring: 'ring-warning' },
    success: { bar: 'border-l-success', icon: 'bg-success-soft text-success-ink', ring: 'ring-success' },
    danger: { bar: 'border-l-danger', icon: 'bg-danger-soft text-danger-ink', ring: 'ring-danger' },
    brand: { bar: 'border-l-brand', icon: 'bg-brand-soft text-brand', ring: 'ring-brand' },
    accent: { bar: 'border-l-brand', icon: 'bg-brand-soft text-brand', ring: 'ring-brand' },
};

/** Ikon Heroicons outline per kunci tab (24 viewBox); kunci lain pakai ikon nadanya. */
const KEY_ICONS: Record<string, string> = {
    proposal: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    implementation: 'M13 10V3L4 14h7v7l9-11h-7z',
    completion: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
    draft: 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
    submitted: 'M12 19l9 2-9-18-9 18 9-2zm0 0v-8',
    review: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    revision: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
    approved: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
    rejected: 'M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z',
    ongoing: 'M13 10V3L4 14h7v7l9-11h-7z',
    delayed: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
    completed: 'M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2z',
    assigned: 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z',
    not_assigned: 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
    cancelled: 'M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636',
    committee_review: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    revision_required: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
    completion_review: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    project_created: 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10',
};

/** Ikon cadangan per nada. */
const ICONS: Record<string, string> = {
    neutral: 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
    info: 'M12 19l9 2-9-18-9 18 9-2zm0 0v-8',
    warning: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    success: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
    danger: 'M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z',
    brand: 'M13 10V3L4 14h7v7l9-11h-7z',
};

const cards = computed(() =>
    props.items.map((item) => {
        const tone = props.toneOf(item.key);

        return { ...item, tone, style: TONES[tone] ?? NEUTRAL, icon: KEY_ICONS[item.key] ?? ICONS[tone] ?? ICONS.neutral ?? '' };
    }),
);

/** Kolom di layar lebar: semua kartu dalam satu baris, maksimal 6 per baris. */
const columns = computed(() => {
    const count = Math.max(1, props.items.length);

    return count <= 6 ? count : Math.ceil(count / 2);
});

const choose = (key: string): void => emit('select', props.active === key ? 'all' : key);
</script>

<template>
    <!-- Kartu selalu mengisi satu baris penuh: jumlah kolom = jumlah kartu
         (2 sampai 6 per halaman). Lebih dari 6 (Report) dibagi dua baris. -->
    <div
        class="grid grid-cols-2 gap-4 sm:grid-cols-[repeat(var(--status-cards-sm),minmax(0,1fr))] lg:grid-cols-[repeat(var(--status-cards),minmax(0,1fr))]"
        :style="{ '--status-cards': columns, '--status-cards-sm': Math.min(columns, 3) }"
    >
        <button
            v-for="card in cards"
            :key="card.key"
            type="button"
            :aria-pressed="active === card.key"
            :class="[
                'group flex items-center gap-4 rounded-card border-l-4 bg-surface px-5 py-4 text-left shadow-card transition',
                'hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2',
                card.style.bar,
                active === card.key ? ['ring-2', card.style.ring] : 'ring-1 ring-line/60 hover:ring-line',
            ]"
            @click="choose(card.key)"
        >
            <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-lg', card.style.icon]">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="card.icon" />
                </svg>
            </span>
            <span class="min-w-0">
                <span class="block text-2xl font-bold leading-none tabular-nums text-ink">{{ card.count }}</span>
                <span class="mt-1 block truncate text-xs font-medium text-ink-subtle">{{ tab(card.key, card.label) }}</span>
            </span>
        </button>
    </div>
</template>
