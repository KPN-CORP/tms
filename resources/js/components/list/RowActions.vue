<script setup lang="ts">
import UiActionButton from '@/components/ui/UiActionButton.vue';

/**
 * Edit = buka untuk diubah (hanya bila user berwenang pada fase ini),
 * Detail = buka untuk dilihat. Keduanya bisa muncul bersamaan atau salah satu.
 * Bentuknya UiActionButton (ikon + teks), sama dengan aksi baris di halaman lain.
 *
 * `external` menandai tujuan yang halamannya masih Blade — lihat AppLink.
 */
withDefaults(
    defineProps<{
        editHref?: string | null;
        viewHref: string;
        external?: boolean;
    }>(),
    { external: false },
);
</script>

<template>
    <div class="flex items-center justify-end gap-2">
        <UiActionButton v-if="editHref" action="edit" :href="editHref" :external="external" />
        <UiActionButton action="detail" :href="viewHref" :external="external" />
    </div>
</template>
