<script setup lang="ts">
import { computed } from 'vue';
import { UiCard } from '@/components/ui';
import { useLocale } from '@/composables/useLocale';

/** Organisasi tujuan ide. Company/Location yang tidak dikirim (undefined) disembunyikan. */
const props = defineProps<{
    businessUnit: string | null;
    unit: string | null;
    company?: string | null;
    location?: string | null;
}>();

const { t } = useLocale();

const entries = computed(() =>
    [
        { label: t.value.ideas.targetedBusinessUnit, value: props.businessUnit },
        { label: t.value.ideas.targetedUnit, value: props.unit },
        { label: t.value.ideas.targetedCompany, value: props.company },
        { label: t.value.ideas.targetedLocation, value: props.location },
    ].filter((entry) => entry.value !== undefined),
);
</script>

<template>
    <UiCard :title="t.ideas.form.sectionTarget">
        <dl class="space-y-3 text-sm">
            <div v-for="entry in entries" :key="entry.label">
                <dt class="text-xs text-ink-subtle">{{ entry.label }}</dt>
                <dd class="font-medium text-ink">{{ entry.value || '-' }}</dd>
            </div>
        </dl>
    </UiCard>
</template>
