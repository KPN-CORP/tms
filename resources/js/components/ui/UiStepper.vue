<script setup lang="ts">
import { cx } from '@/lib/format';
import { tr, useLocale } from '@/composables/useLocale';

/**
 * Penunjuk langkah (wizard) horizontal. Setiap langkah bisa diklik -- ini
 * navigasi, bukan gerbang: pengguna boleh melompat ke langkah mana pun.
 *
 *  - `done`  : langkah sudah terisi (lingkaran centang hijau).
 *  - `alert` : ada yang menunggu perhatian di langkah itu (titik merah).
 *
 * Di layar sempit hanya langkah aktif yang berlabel; sisanya jadi lingkaran
 * bernomor supaya tetap muat satu baris.
 */
export interface StepItem {
    key: string;
    label: string;
    hint?: string;
    done?: boolean;
    alert?: boolean;
}

defineProps<{ steps: StepItem[] }>();

const current = defineModel<number>({ required: true });

const { t } = useLocale();

const circle = (index: number, step: StepItem): string =>
    cx(
        'relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold transition-colors',
        index === current.value
            ? 'border-brand bg-brand text-white shadow-card'
            : step.done
              ? 'border-success bg-success-soft text-success'
              : 'border-line bg-surface text-ink-subtle group-hover:border-brand/50 group-hover:text-brand',
    );
</script>

<template>
    <nav class="rounded-card border border-line bg-surface px-4 py-4 shadow-card sm:px-6" :aria-label="tr(t.common.stepOf, { current: current + 1, total: steps.length })">
        <p class="mb-3 text-xs font-medium text-ink-subtle sm:hidden">
            {{ tr(t.common.stepOf, { current: current + 1, total: steps.length }) }} ·
            <span class="font-semibold text-ink">{{ steps[current]?.label }}</span>
        </p>

        <div>
            <!-- Setiap langkah = kolom sama lebar dengan lingkaran di TENGAH-nya.
                 Garis penghubung milik tiap langkah, dari tepi lingkarannya ke
                 tepi lingkaran berikutnya -- jadi selalu pas, berapa pun jumlah
                 langkah dan panjang labelnya. Dulu satu garis progres persentase
                 dipasang di belakang, padahal lingkaran tidak berjarak sama. -->
            <ol class="flex items-start">
                <li v-for="(step, index) in steps" :key="step.key" class="relative flex min-w-0 flex-1 flex-col items-center">
                    <span
                        v-if="index < steps.length - 1"
                        class="absolute top-[17px] h-0.5 transition-colors duration-300"
                        :class="index < current ? 'bg-brand' : 'bg-line'"
                        style="left: calc(50% + 24px); right: calc(-50% + 24px)"
                        aria-hidden="true"
                    />

                    <button
                        type="button"
                        class="group flex w-full min-w-0 flex-col items-center gap-2 px-1 text-center"
                        :aria-current="index === current ? 'step' : undefined"
                        @click="current = index"
                    >
                        <span :class="circle(index, step)">
                            <svg v-if="step.done && index !== current" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.79 6.8-6.79a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" />
                            </svg>
                            <template v-else>{{ index + 1 }}</template>

                            <span
                                v-if="step.alert"
                                class="absolute -right-0.5 -top-0.5 h-3 w-3 rounded-full border-2 border-surface bg-danger"
                                aria-hidden="true"
                            />
                        </span>

                        <span class="hidden max-w-full min-w-0 sm:block">
                            <span
                                class="block truncate text-xs font-semibold"
                                :class="index === current ? 'text-brand' : 'text-ink-muted group-hover:text-brand'"
                            >
                                {{ step.label }}
                            </span>
                            <span v-if="step.hint" class="hidden truncate text-[0.6875rem] text-ink-subtle lg:block">
                                {{ step.hint }}
                            </span>
                        </span>
                    </button>
                </li>
            </ol>
        </div>
    </nav>
</template>
