<script setup lang="ts">
import { UiBadge, UiCard, UiDateTime } from '@/components/ui';
import { cx } from '@/lib/format';
import { tr, useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';

export interface IdeaApproval {
    id: number;
    layer: number;
    decision: string;
    note: string | null;
    decided_by: string | null;
    on_behalf_of: string | null;
    created_at: string | null;
}

/** Riwayat keputusan per layer sebagai linimasa. */
defineProps<{ approvals: IdeaApproval[]; title: string }>();

const { t } = useLocale();
const { decision } = useLabels();
</script>

<template>
    <UiCard :title="title">
        <ol v-if="approvals.length" class="relative space-y-5">
            <li v-for="(approval, index) in approvals" :key="approval.id" class="relative flex gap-4">
                <span
                    v-if="index < approvals.length - 1"
                    class="absolute left-[15px] top-9 h-[calc(100%-1rem)] w-px bg-line"
                    aria-hidden="true"
                />
                <span
                    :class="
                        cx(
                            'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                            approval.decision === 'approve' ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger',
                        )
                    "
                >
                    L{{ approval.layer }}
                </span>

                <div class="min-w-0 flex-1 text-sm">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="font-semibold text-ink">{{ approval.decided_by ?? '-' }}</span>
                        <UiBadge :tone="approval.decision === 'approve' ? 'success' : 'danger'">
                            {{ decision(approval.decision) }}
                        </UiBadge>
                        <span class="text-xs text-ink-subtle"><UiDateTime :value="approval.created_at" /></span>
                    </div>

                    <!-- Keputusan lewat konteks Report dicatat atas nama pemegang layer. -->
                    <p v-if="approval.on_behalf_of" class="mt-0.5 text-xs text-ink-subtle">
                        {{ t.ideas.onBehalfOf }}
                        <span class="font-semibold text-ink-muted">{{ approval.on_behalf_of }}</span>
                        ({{ tr(t.ideas.layer, { layer: approval.layer }) }})
                    </p>

                    <p
                        v-if="approval.note"
                        class="mt-2 whitespace-pre-line rounded-control bg-surface-muted px-3 py-2 text-ink-muted"
                    >{{ approval.note }}</p>
                </div>
            </li>
        </ol>
        <p v-else class="text-sm text-ink-subtle">{{ t.ideas.noDecisionYet }}</p>
    </UiCard>
</template>
