<script setup lang="ts">
import { cx } from '@/lib/format';
import { useLocale } from '@/composables/useLocale';
import { STAGE_KEYS, type StageKey } from './types';

/**
 * Tab tahap pada Project Detail: Proposal / Implementation / Completion.
 *
 * Tahap yang belum dicapai tetap TERLIHAT tapi terkunci, supaya pengguna tahu
 * apa yang akan datang. `current` (tahap project) berbeda dari `modelValue`
 * (tab yang sedang dibuka): tahap sebelumnya boleh dibuka ulang.
 */
const props = defineProps<{ current: StageKey }>();

const active = defineModel<StageKey>({ required: true });

const { t } = useLocale();

const reached = (key: StageKey): boolean => STAGE_KEYS.indexOf(key) <= STAGE_KEYS.indexOf(props.current);

const hint = (key: StageKey): string => {
    if (!reached(key)) {
        return t.value.projects.stageTabs.locked[key];
    }

    return key === props.current ? t.value.projects.stageTabs.current : t.value.projects.stageTabs.passed;
};

/** Panah kiri/kanan berpindah di antara tab yang sudah bisa dibuka. */
const move = (event: KeyboardEvent, delta: number): void => {
    const open = STAGE_KEYS.filter(reached);
    const next = open[(open.indexOf(active.value) + delta + open.length) % open.length];

    if (next) {
        active.value = next;
        (event.currentTarget as HTMLElement).querySelector<HTMLElement>(`[data-stage="${next}"]`)?.focus();
    }
};
</script>

<template>
    <div
        role="tablist"
        :aria-label="t.projects.stage"
        class="grid grid-cols-3 gap-1 rounded-card border border-line bg-surface p-1 shadow-card"
        @keydown.left.prevent="move($event, -1)"
        @keydown.right.prevent="move($event, 1)"
    >
        <button
            v-for="key in STAGE_KEYS"
            :key="key"
            type="button"
            role="tab"
            :data-stage="key"
            :aria-selected="active === key"
            :tabindex="active === key ? 0 : -1"
            :disabled="!reached(key)"
            :title="hint(key)"
            :class="
                cx(
                    'flex min-w-0 flex-col items-center rounded-control px-2 py-2.5 text-center transition-colors',
                    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand',
                    active === key && 'bg-brand text-white',
                    active !== key && reached(key) && 'text-ink hover:bg-surface-muted',
                    !reached(key) && 'cursor-not-allowed text-ink-subtle opacity-60',
                )
            "
            @click="active = key"
        >
            <span class="flex max-w-full items-center gap-1.5 text-xs font-semibold sm:text-sm">
                <svg v-if="!reached(key)" class="h-3.5 w-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
                </svg>
                <span class="truncate">{{ t.projects.stages[key] }}</span>
            </span>
            <span :class="cx('mt-0.5 hidden max-w-full truncate text-xs sm:block', active === key ? 'text-white/80' : 'text-ink-subtle')">
                {{ hint(key) }}
            </span>
        </button>
    </div>
</template>
