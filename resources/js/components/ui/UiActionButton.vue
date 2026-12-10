<script setup lang="ts">
import { computed } from 'vue';
import AppLink from './AppLink.vue';
import UiSpinner from './UiSpinner.vue';
import { cx } from '@/lib/format';
import { useLocale } from '@/composables/useLocale';

/**
 * Tombol aksi ringkas: IKON + TEKS, satu bentuk untuk semua aksi baris/kartu
 * (Edit, Detail, Delete, Download, Review, …) di seluruh aplikasi.
 *
 *     <UiActionButton action="edit" :href="row.urls.edit" />
 *     <UiActionButton action="delete" @click="remove(row)" />
 *     <UiActionButton icon="power" :label="t.admin.sla.activate" @click="toggle(row)" />
 *
 * `action` memilih ikon, warna, DAN label bawaan dari kamus sekaligus, jadi
 * halaman cukup menyebut niatnya. `icon` / `tone` / `label` (atau slot) hanya
 * untuk menimpa bila aksinya tidak termasuk daftar.
 *
 * Tombol aksi utama halaman (Create Idea, Save, Submit) tetap UiButton; ini
 * khusus aksi kecil yang berulang per baris.
 */
export type ActionKind =
    | 'edit'
    | 'detail'
    | 'view'
    | 'delete'
    | 'download'
    | 'review'
    | 'add'
    | 'create'
    | 'toggle'
    | 'assign';

export type ActionIcon =
    | 'pencil'
    | 'eye'
    | 'trash'
    | 'download'
    | 'clipboard'
    | 'plus'
    | 'power'
    | 'userPlus'
    | 'link'
    | 'arrowRight';

export type ActionTone = 'neutral' | 'brand' | 'danger' | 'warning' | 'success' | 'primary';

const props = withDefaults(
    defineProps<{
        action?: ActionKind;
        icon?: ActionIcon;
        tone?: ActionTone;
        /** Null = pakai label bawaan `action`. */
        label?: string | null;
        href?: string;
        external?: boolean;
        method?: 'get' | 'post' | 'put' | 'patch' | 'delete';
        type?: 'button' | 'submit';
        disabled?: boolean;
        loading?: boolean;
    }>(),
    { label: null, type: 'button', method: 'get' },
);

const { t } = useLocale();

/** Path SVG 24x24 bergaya garis, sama dengan ikon sidebar. */
const ICONS: Record<ActionIcon, string[]> = {
    pencil: ['M11 5H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-5m-1.414-9.414a2 2 0 1 1 2.828 2.828L11.828 15H9v-2.828l8.586-8.586Z'],
    eye: [
        'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7Z',
    ],
    trash: ['M19 7l-.867 12.142A2 2 0 0 1 16.138 21H7.862a2 2 0 0 1-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16'],
    download: ['M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-4-4 4m0 0-4-4m4 4V4'],
    clipboard: ['M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4'],
    plus: ['M12 5v14m7-7H5'],
    power: ['M5.636 5.636a9 9 0 1 0 12.728 0M12 3v9'],
    userPlus: ['M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM3 20a6 6 0 0 1 12 0v1H3v-1Z'],
    link: ['M13.828 10.172a4 4 0 0 0-5.656 0l-4 4a4 4 0 1 0 5.656 5.656l1.102-1.101m-.758-4.899a4 4 0 0 0 5.656 0l4-4a4 4 0 0 0-5.656-5.656l-1.1 1.1'],
    arrowRight: ['M14 5l7 7m0 0-7 7m7-7H3'],
};

const ACTIONS = computed<Record<ActionKind, { icon: ActionIcon; tone: ActionTone; label: string }>>(() => ({
    edit: { icon: 'pencil', tone: 'brand', label: t.value.common.edit },
    detail: { icon: 'eye', tone: 'neutral', label: t.value.common.detail },
    view: { icon: 'eye', tone: 'neutral', label: t.value.common.view },
    delete: { icon: 'trash', tone: 'danger', label: t.value.common.delete },
    download: { icon: 'download', tone: 'neutral', label: t.value.common.download },
    review: { icon: 'clipboard', tone: 'primary', label: t.value.common.review },
    add: { icon: 'plus', tone: 'primary', label: t.value.common.add },
    create: { icon: 'plus', tone: 'primary', label: t.value.common.create },
    toggle: { icon: 'power', tone: 'neutral', label: '' },
    assign: { icon: 'userPlus', tone: 'primary', label: t.value.common.assign },
}));

const TONES: Record<ActionTone, string> = {
    neutral: 'border-line bg-surface text-ink-muted hover:bg-surface-muted hover:text-ink',
    brand: 'border-brand/40 bg-surface text-brand hover:bg-brand-soft',
    danger: 'border-danger/40 bg-surface text-danger hover:bg-danger-soft',
    warning: 'border-warning/40 bg-surface text-warning-ink hover:bg-warning-soft',
    success: 'border-success/40 bg-surface text-success hover:bg-success-soft',
    primary: 'border-brand bg-brand text-white hover:bg-brand-strong',
};

const preset = computed(() => (props.action ? ACTIONS.value[props.action] : null));

const paths = computed(() => ICONS[props.icon ?? preset.value?.icon ?? 'arrowRight']);

const text = computed(() => props.label ?? preset.value?.label ?? '');

const classes = computed(() =>
    cx(
        'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-control border px-2.5',
        'text-xs font-semibold transition-colors duration-150 select-none',
        'disabled:pointer-events-none disabled:opacity-50',
        TONES[props.tone ?? preset.value?.tone ?? 'neutral'],
    ),
);

const isInactive = computed(() => props.disabled || props.loading);
</script>

<template>
    <AppLink v-if="href && !isInactive" :href="href" :external="external" :method="method" :class="classes">
        <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path v-for="d in paths" :key="d" stroke-linecap="round" stroke-linejoin="round" :d="d" />
        </svg>
        <slot>{{ text }}</slot>
    </AppLink>

    <button v-else :type="type" :disabled="isInactive" :class="classes">
        <UiSpinner v-if="loading" class="h-3.5 w-3.5" />
        <svg v-else class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path v-for="d in paths" :key="d" stroke-linecap="round" stroke-linejoin="round" :d="d" />
        </svg>
        <slot>{{ text }}</slot>
    </button>
</template>
