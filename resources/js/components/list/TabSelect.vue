<script setup lang="ts">
import { computed } from 'vue';
import UiSelect from '@/components/ui/UiSelect.vue';
import { useLocale } from '@/composables/useLocale';
import { useLabels } from '@/lib/labels';

/**
 * Pengganti TabBar: pilihan "tab" (biasanya status) sebagai satu dropdown
 * berlabel, dengan jumlah per pilihan di teksnya ("Draft (3)").
 *
 * Bentuk masukannya sama persis dengan TabBar (`tabs` + `active` + `select`),
 * jadi halaman cukup menukar komponennya. Diletakkan di slot `#extra`
 * ListToolbar supaya sebaris dengan filter lain.
 */
const props = withDefaults(
    defineProps<{
        tabs: Array<{ key: string; label: string; count: number }>;
        active: string | null | undefined;
        /** Judul field; kosong = "Status". */
        label?: string | null;
        id?: string;
        /** Lebar untuk label pilihan yang panjang (mis. jenis approval). */
        wide?: boolean;
    }>(),
    { label: null, id: 'list-tab', wide: false },
);

const emit = defineEmits<{ select: [key: string] }>();

const { t } = useLocale();
const { tab: tabLabel } = useLabels();

const options = computed(() =>
    props.tabs.map((item) => ({ value: item.key, label: `${tabLabel(item.key, item.label)} (${item.count})` })),
);

// Nilai yang tidak dikenal (mis. ?tab= kosong) jatuh ke pilihan pertama, yang
// di setiap halaman adalah "All" -- sama dengan bawaan server.
const value = computed(() =>
    props.tabs.some((item) => item.key === props.active) ? (props.active as string) : (props.tabs[0]?.key ?? null),
);

const onChange = (key: string | number | null | undefined): void => {
    if (key !== null && key !== undefined && String(key) !== value.value) {
        emit('select', String(key));
    }
};
</script>

<template>
    <div :class="wide ? 'w-full sm:w-72' : 'w-full sm:w-52 lg:w-auto'">
        <label :for="id" class="mb-1 block text-xs font-medium text-ink-label">{{ label ?? t.list.status }}</label>
        <UiSelect :id="id" :model-value="value" :options="options" :search-threshold="10" @update:model-value="onChange" />
    </div>
</template>
