<script setup lang="ts">
import { computed } from 'vue';
import { UiCard } from '@/components/ui';
import { cx } from '@/lib/format';
import { tr, useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';
import type { IdeaStatus } from '@/types/models';

/** Progres status ide (dipakai Detail dan Review Idea). */
const props = defineProps<{
    status: IdeaStatus;
    currentLayer: number | null;
    /** Kalimat penjelas status saat ini, tampil di atas linimasa. */
    message?: string;
}>();

const { t } = useLocale();
const { ideaStatus } = useLabels();

/**
 * Progres ide: Draft -> Submitted -> Review -> Approved -> Project created.
 * Ditolak berhenti di langkah Review dengan penanda merah.
 */
const PROGRESS: IdeaStatus[] = ['draft', 'submitted', 'review', 'approved', 'project_created'];

const rejected = computed(() => props.status === 'rejected');

const progressIndex = computed(() =>
    rejected.value ? PROGRESS.indexOf('review') : Math.max(0, PROGRESS.indexOf(props.status)),
);

const progress = computed(() =>
    PROGRESS.map((code, index) => {
        const isRejectStep = rejected.value && index === progressIndex.value;

        return {
            code,
            label: isRejectStep ? ideaStatus('rejected', 'Rejected') : ideaStatus(code, code),
            hint:
                code === 'review' && props.status === 'review' && props.currentLayer
                    ? tr(t.value.ideas.currentLayer, { layer: props.currentLayer })
                    : null,
            state: isRejectStep
                ? 'rejected'
                : index < progressIndex.value || (index === progressIndex.value && code === 'project_created')
                  ? 'done'
                  : index === progressIndex.value
                    ? 'current'
                    : 'todo',
        };
    }),
);

const dotClass = (state: string): string =>
    cx(
        'relative z-10 mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2',
        state === 'done' && 'border-success bg-success text-white',
        state === 'current' && 'border-brand bg-surface ring-4 ring-brand-soft',
        state === 'rejected' && 'border-danger bg-danger text-white',
        state === 'todo' && 'border-line bg-surface',
    );
</script>

<template>
    <UiCard :title="t.ideas.progressTitle">
        <p
            v-if="message"
            :class="
                cx(
                    'mb-4 rounded-control px-3 py-2 text-xs leading-relaxed',
                    rejected ? 'bg-danger-soft text-danger-ink' : 'bg-surface-muted text-ink-muted',
                )
            "
        >
            {{ message }}
        </p>

        <ol class="space-y-4">
            <li v-for="(step, index) in progress" :key="step.code" class="relative flex gap-3">
                <span
                    v-if="index < progress.length - 1"
                    class="absolute left-[9px] top-6 h-[calc(100%-0.5rem)] w-0.5"
                    :class="step.state === 'done' ? 'bg-success' : 'bg-line'"
                    aria-hidden="true"
                />
                <span :class="dotClass(step.state)">
                    <svg v-if="step.state === 'done'" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.79 6.8-6.79a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" />
                    </svg>
                    <svg v-else-if="step.state === 'rejected'" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <p
                        :class="
                            cx(
                                'text-sm',
                                step.state === 'current' && 'font-semibold text-brand',
                                step.state === 'rejected' && 'font-semibold text-danger',
                                step.state === 'done' && 'font-medium text-ink',
                                step.state === 'todo' && 'text-ink-subtle',
                            )
                        "
                    >
                        {{ step.label }}
                    </p>
                    <p v-if="step.hint" class="text-xs text-ink-subtle">{{ step.hint }}</p>
                </div>
            </li>
        </ol>
    </UiCard>
</template>
