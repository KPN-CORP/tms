<script setup lang="ts">
import { computed } from 'vue';
import { UiCard } from '@/components/ui';
import { useLocale } from '@/composables/useLocale';

/**
 * Isi ide (Problem, Solusi, Expected Outcome) sebagai teks bacaan bernomor.
 * Dipakai halaman Detail dan Review Idea.
 */
const props = defineProps<{
    problem: string | null;
    description: string | null;
    expectedOutcome: string | null;
}>();

const { t } = useLocale();

const sections = computed(() => [
    { key: 'problem', label: t.value.ideas.problem, value: props.problem },
    { key: 'description', label: t.value.ideas.descriptionLabel, value: props.description },
    { key: 'outcome', label: t.value.ideas.expectedOutcome, value: props.expectedOutcome },
]);
</script>

<template>
    <UiCard :title="t.ideas.ideaDetail">
        <div class="space-y-6">
            <section v-for="(section, index) in sections" :key="section.key">
                <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold text-ink">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-soft text-xs font-bold text-brand">
                        {{ index + 1 }}
                    </span>
                    {{ section.label }}
                </h3>
                <p v-if="section.value" class="whitespace-pre-line pl-8 text-sm leading-relaxed text-ink-muted">{{ section.value }}</p>
                <p v-else class="pl-8 text-sm italic text-ink-subtle">-</p>
            </section>
        </div>
    </UiCard>
</template>
