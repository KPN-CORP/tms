<script setup lang="ts">
import { computed } from 'vue';
import { UiStatCard } from '@/components/ui';
import { currency } from '@/lib/format';
import { tr, useLocale } from '@/composables/useLocale';
import type { BudgetRow, ImplementationPlanRow, IndicatorRow } from '../types';

/** Angka realisasi: dipakai langkah terakhir Implementation dan tab Completion. */
const props = defineProps<{
    plans: ImplementationPlanRow[];
    indicators: IndicatorRow[];
    budgets: BudgetRow[];
}>();

const { t } = useLocale();

// Selesai = Actual End terisi. Bukan dari label status: aktivitas yang terlambat
// MULAI berlabel "Delayed" walau sudah selesai (ImplementationPlan).
const activitiesDone = computed(() => props.plans.filter((plan) => plan.actual_end !== null).length);
const measured = computed(() => props.indicators.filter((row) => row.achievement !== null).length);

/** Sama dengan AVG(improvement) di MetricScopeService: baris kosong tidak dihitung. */
const improvement = computed(() => {
    const values = props.indicators.filter((row) => row.improvement !== null).map((row) => Number(row.improvement));

    return values.length
        ? `${Math.round((values.reduce((sum, value) => sum + value, 0) / values.length) * 10) / 10}%`
        : '-';
});

const planned = computed(() => props.budgets.reduce((sum, row) => sum + (row.planned_total || 0), 0));
const spent = computed(() => props.budgets.reduce((sum, row) => sum + (row.actual_cost || 0), 0));
</script>

<template>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <UiStatCard
            :label="t.projects.results.activities"
            :value="`${activitiesDone} / ${plans.length}`"
            :caption="t.projects.results.activitiesHint"
            tone="info"
        />
        <UiStatCard
            :label="t.projects.results.indicators"
            :value="`${measured} / ${indicators.length}`"
            :caption="t.projects.results.indicatorsHint"
            tone="info"
        />
        <UiStatCard
            :label="t.projects.results.improvement"
            :value="improvement"
            :caption="t.projects.results.improvementHint"
            tone="success"
        />
        <UiStatCard
            :label="t.projects.results.spent"
            :value="currency(spent)"
            :caption="tr(t.projects.results.spentHint, { amount: currency(planned) })"
            :tone="spent > planned ? 'danger' : 'neutral'"
        />
    </div>
</template>
