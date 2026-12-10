<script setup lang="ts">
import { UiCard, UiDateTime } from '@/components/ui';
import { initials } from '@/lib/format';
import { useLocale } from '@/composables/useLocale';
import type { EmployeeInfo } from '../types';

/** Pengaju ide + metadata singkat (ID, tanggal). Tanggal yang tidak dikirim tidak ditampilkan. */
defineProps<{
    submitter: EmployeeInfo & { employee_id: string | null };
    ideaId: string;
    createdAt?: string | null;
    modifiedAt?: string | null;
}>();

const { t } = useLocale();
</script>

<template>
    <UiCard flush>
        <div class="flex items-center gap-3 border-b border-line px-5 py-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-soft text-sm font-bold text-brand">
                {{ initials(submitter.name) }}
            </span>
            <div class="min-w-0">
                <p class="text-[0.6875rem] uppercase tracking-wide text-ink-subtle">{{ t.ideas.submittedBy }}</p>
                <p class="truncate text-sm font-semibold text-ink">{{ submitter.name || '-' }}</p>
                <p class="truncate text-xs text-ink-subtle">
                    {{ [submitter.employee_id, submitter.department].filter(Boolean).join(' · ') || '-' }}
                </p>
            </div>
        </div>

        <dl class="space-y-2.5 px-5 py-4 text-sm">
            <div class="flex items-center justify-between gap-3">
                <dt class="text-ink-subtle">{{ t.fields.ideaId }}</dt>
                <dd class="font-mono text-xs font-semibold text-brand">{{ ideaId }}</dd>
            </div>
            <div v-if="createdAt !== undefined" class="flex items-center justify-between gap-3">
                <dt class="text-ink-subtle">{{ t.fields.submissionDate }}</dt>
                <dd class="text-ink"><UiDateTime :value="createdAt" mode="date" /></dd>
            </div>
            <div v-if="modifiedAt !== undefined" class="flex items-center justify-between gap-3">
                <dt class="text-ink-subtle">{{ t.fields.lastUpdate }}</dt>
                <dd class="text-ink"><UiDateTime :value="modifiedAt" mode="date" /></dd>
            </div>
        </dl>
    </UiCard>
</template>
