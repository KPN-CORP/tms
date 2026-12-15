<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, type Directive } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { AppLink } from '@/components/ui';
import { tr, useLocale } from '@/composables/useLocale';
import { formatDate } from '@/lib/datetime';
import { number } from '@/lib/format';
import type { NavItem, SharedProps } from '@/types/inertia';

/**
 * Dashboard = landing page TMS. Urutan section sengaja: perkenalan + ajakan
 * (hero) → bukti angka (impact) → cara kerja → manfaat → contoh project selesai
 * → aktivitas pribadi → ajakan penutup + FAQ.
 *
 * Angka impact dikirim server untuk SELURUH organisasi (lihat DashboardController);
 * metrik terperinci ada di Report > Statistic.
 */

interface Impact {
    ideas: number;
    approvedIdeas: number;
    running: number;
    delivered: number;
    avgImprovement: number;
    businessUnits: number;
}

interface FeaturedProject {
    id: number;
    name: string;
    category: string | null;
    businessUnit: string | null;
    completedAt: string | null;
    improvement: number | null;
}

interface Mine {
    draft: number;
    inReview: number;
    approved: number;
    projects: number;
}

const props = defineProps<{
    impact: Impact;
    featured: FeaturedProject[];
    mine: Mine;
    links: {
        createIdea: string | null;
        myIdeas: string | null;
        projects: string;
        guidelines: string | null;
    };
}>();

const page = usePage<SharedProps>();
const { t } = useLocale();
const d = computed(() => t.value.dashboard);

const firstName = computed(() => (page.props.auth.user?.name ?? '').trim().split(/\s+/)[0] ?? '');

/* ---- Task Box: badge-nya sudah dihitung sidebar, tidak perlu query lagi ---- */

const taskItems = computed<NavItem[]>(() =>
    page.props.nav.groups
        .flatMap((g) => g.items)
        .filter((i) => (i.key === 'ideaTaskBox' || i.key === 'projectTaskBox') && i.badge > 0),
);
const taskCount = computed(() => taskItems.value.reduce((sum, i) => sum + i.badge, 0));

const hasActivity = computed(
    () => props.mine.draft + props.mine.inReview + props.mine.approved + props.mine.projects + taskCount.value > 0,
);

/* ---- Animasi --------------------------------------------------------------- */

const reduceMotion =
    typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/**
 * v-reveal: elemen muncul (fade + naik) saat masuk layar. Nilai opsional =
 * jeda dalam ms untuk efek berurutan. Tanpa IntersectionObserver / dengan
 * reduced-motion, elemen langsung tampil.
 */
const observers: IntersectionObserver[] = [];

const vReveal: Directive<HTMLElement, number | undefined> = {
    mounted(el, binding) {
        if (reduceMotion || typeof IntersectionObserver === 'undefined') {
            return;
        }

        el.classList.add('reveal');
        el.style.transitionDelay = `${binding.value ?? 0}ms`;

        const io = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    el.classList.add('reveal-in');
                    io.disconnect();
                }
            },
            { threshold: 0.15 },
        );
        io.observe(el);
        observers.push(io);
    },
};

/** Angka berhitung naik saat section impact terlihat. */
const impactEl = shallowRef<HTMLElement | null>(null);
const progress = ref(reduceMotion ? 1 : 0);

const counted = (value: number): string => number(Math.round(value * progress.value));

let impactObserver: IntersectionObserver | null = null;
let frame = 0;

const runCounter = (): void => {
    const duration = 1600;
    const start = performance.now();

    const tick = (now: number): void => {
        const x = Math.min(1, (now - start) / duration);
        progress.value = 1 - Math.pow(1 - x, 3); // ease-out cubic
        if (x < 1) {
            frame = requestAnimationFrame(tick);
        }
    };

    frame = requestAnimationFrame(tick);
};

onMounted(() => {
    if (progress.value === 1 || !impactEl.value || typeof IntersectionObserver === 'undefined') {
        progress.value = 1;
        return;
    }

    impactObserver = new IntersectionObserver(
        (entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                impactObserver?.disconnect();
                runCounter();
            }
        },
        { threshold: 0.3 },
    );
    impactObserver.observe(impactEl.value);
});

onBeforeUnmount(() => {
    observers.forEach((o) => o.disconnect());
    impactObserver?.disconnect();
    cancelAnimationFrame(frame);
});

const scrollTo = (id: string): void => {
    document.getElementById(id)?.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
};

/* ---- Full-page scroll ---------------------------------------------------------
 * Yang menggulir adalah <main> milik AppLayout (persistent layout), bukan window.
 * Kelas `landing-snap` dipasang di <main> saat halaman ini terbuka — CSS
 * scroll-snap membuat setiap gulir berhenti tepat di awal section berikutnya —
 * dan WAJIB dilepas saat pindah halaman, karena <main> tidak di-mount ulang.
 */
const sections = computed(() => [
    { id: 'hero', label: d.value.head },
    { id: 'impact', label: d.value.impact.eyebrow },
    { id: 'how', label: d.value.how.eyebrow },
    { id: 'why', label: d.value.why.eyebrow },
    { id: 'delivered', label: d.value.featured.eyebrow },
    { id: 'activity', label: d.value.mine.eyebrow },
    { id: 'cta', label: d.value.faq.title },
]);
const activeSection = ref('hero');

let scroller: HTMLElement | null = null;
let sectionObserver: IntersectionObserver | null = null;

/**
 * Satu gerakan gulir = pindah satu section, seperti berganti halaman.
 *
 * CSS snap saja tidak cukup: gulir kecil (satu-dua tick mouse, sentuhan trackpad)
 * dipantulkan kembali ke section yang sama. Di sini roda mouse dicegat lalu
 * <main> digulir tepat ke awal section berikutnya/sebelumnya.
 *
 * - Satu "gesture" = rangkaian event wheel tanpa jeda >180ms; hanya event
 *   pertamanya yang memindah section, sisanya (momentum trackpad) diabaikan.
 * - Section yang lebih tinggi dari layar digulir biasa dulu sampai tepinya.
 * - Ctrl+wheel (zoom) dan layar kecil/pendek dibiarkan apa adanya.
 */
let lastWheelAt = 0;
let gestureUsed = false;
let lockUntil = 0;

const sectionEls = (): HTMLElement[] =>
    sections.value.map(({ id }) => document.getElementById(id)).filter((el): el is HTMLElement => el !== null);

/** Posisi awal section dalam koordinat gulir <main>. */
const startOf = (el: HTMLElement): number =>
    scroller ? scroller.scrollTop + el.getBoundingClientRect().top - scroller.getBoundingClientRect().top : 0;

const onWheel = (e: WheelEvent): void => {
    if (!scroller || e.ctrlKey || window.matchMedia('(max-width: 767px), (max-height: 640px)').matches) {
        return;
    }

    const now = performance.now();
    if (now - lastWheelAt > 180) {
        gestureUsed = false;
    }
    lastWheelAt = now;

    const els = sectionEls();
    const top = scroller.scrollTop;
    const view = scroller.clientHeight;

    // Section yang sedang menempati layar = yang awalnya paling dekat di atas posisi gulir.
    let index = 0;
    els.forEach((el, i) => {
        if (startOf(el) <= top + 4) {
            index = i;
        }
    });

    const current = els[index];
    if (current) {
        const start = startOf(current);
        const end = start + current.offsetHeight - view;
        // Section tinggi: biarkan gulir biasa sampai tepinya.
        if ((e.deltaY > 0 && top < end - 4) || (e.deltaY < 0 && top > start + 4)) {
            return;
        }
    }

    e.preventDefault();

    if (gestureUsed || now < lockUntil || Math.abs(e.deltaY) < 4) {
        return;
    }

    const target = els[index + (e.deltaY > 0 ? 1 : -1)];
    if (!target) {
        return;
    }

    gestureUsed = true;
    lockUntil = now + 700;
    scroller.scrollTo({ top: startOf(target), behavior: reduceMotion ? 'auto' : 'smooth' });
};

onMounted(() => {
    scroller = document.querySelector('main');
    scroller?.classList.add('landing-snap');
    scroller?.addEventListener('wheel', onWheel, { passive: false });

    if (typeof IntersectionObserver === 'undefined') {
        return;
    }

    sectionObserver = new IntersectionObserver(
        (entries) => {
            const visible = entries.filter((e) => e.isIntersecting).sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
            if (visible) {
                activeSection.value = visible.target.id;
            }
        },
        { root: scroller, threshold: [0.5, 0.75] },
    );
    sections.value.forEach(({ id }) => {
        const el = document.getElementById(id);
        if (el) {
            sectionObserver?.observe(el);
        }
    });
});

onBeforeUnmount(() => {
    scroller?.classList.remove('landing-snap');
    scroller?.removeEventListener('wheel', onWheel);
    sectionObserver?.disconnect();
});

/* ---- Konten statis ---------------------------------------------------------- */

const ICONS = {
    idea: 'M9.663 17h4.673M12 3v1m6.364 1.636-.707.707M21 12h-1M4 12H3m3.343-5.657-.707-.707m2.828 9.9a5 5 0 1 1 7.072 0l-.548.547A3.374 3.374 0 0 0 14 18.469V19a2 2 0 1 1-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z',
    review: 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0 1 12 2.944a11.955 11.955 0 0 1-8.618 3.04A12.02 12.02 0 0 0 3 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z',
    project: 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4',
    impact: 'M13 7h8m0 0v8m0-8-8 8-4-4-6 6',
    eye: 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0zm-3-7C7.523 5 3.732 7.943 2.458 12c1.274 4.057 5.065 7 9.542 7s8.268-2.943 9.542-7C20.268 7.943 16.477 5 12 5z',
    star: 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 0 0 .95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 0 0-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 0 0-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 0 0-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 0 0 .951-.69l1.519-4.674z',
    team: 'M17 20h5v-2a3 3 0 0 0-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 0 1 5.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 0 1 9.288 0M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0zm6 3a2 2 0 1 1-4 0 2 2 0 0 1 4 0zM7 10a2 2 0 1 1-4 0 2 2 0 0 1 4 0z',
    arrow: 'M17 8l4 4m0 0-4 4m4-4H3',
    plus: 'M12 4v16m8-8H4',
    down: 'M19 14l-7 7m0 0-7-7m7 7V3',
    book: 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
    chevron: 'M19 9l-7 7-7-7',
} as const;

type IconName = keyof typeof ICONS;

const flow = computed<{ icon: IconName; label: string }[]>(() => [
    { icon: 'idea', label: d.value.hero.flowIdea },
    { icon: 'review', label: d.value.hero.flowReview },
    { icon: 'project', label: d.value.hero.flowProject },
    { icon: 'impact', label: d.value.hero.flowImpact },
]);

const steps = computed<{ icon: IconName; title: string; body: string }[]>(() => [
    { icon: 'idea', title: d.value.how.submitTitle, body: d.value.how.submitBody },
    { icon: 'review', title: d.value.how.reviewTitle, body: d.value.how.reviewBody },
    { icon: 'project', title: d.value.how.projectTitle, body: d.value.how.projectBody },
    { icon: 'impact', title: d.value.how.deliverTitle, body: d.value.how.deliverBody },
]);

const benefits = computed<{ icon: IconName; title: string; body: string }[]>(() => [
    { icon: 'review', title: d.value.why.heardTitle, body: d.value.why.heardBody },
    { icon: 'eye', title: d.value.why.transparentTitle, body: d.value.why.transparentBody },
    { icon: 'star', title: d.value.why.recognisedTitle, body: d.value.why.recognisedBody },
    { icon: 'team', title: d.value.why.collaborateTitle, body: d.value.why.collaborateBody },
]);

const faqs = computed(() => [
    { q: d.value.faq.q1, a: d.value.faq.a1 },
    { q: d.value.faq.q2, a: d.value.faq.a2 },
    { q: d.value.faq.q3, a: d.value.faq.a3 },
    { q: d.value.faq.q4, a: d.value.faq.a4 },
]);
const openFaq = ref<number | null>(0);

const stats = computed<{ label: string; value: number; caption: string; icon: IconName; tone: 'brand' | 'info' | 'success' }[]>(() => [
    {
        label: d.value.impact.ideas,
        value: props.impact.ideas,
        caption: tr(d.value.impact.ideasCaption, { count: number(props.impact.businessUnits) }),
        icon: 'idea',
        tone: 'brand',
    },
    { label: d.value.impact.running, value: props.impact.running, caption: d.value.impact.runningCaption, icon: 'project', tone: 'info' },
    { label: d.value.impact.delivered, value: props.impact.delivered, caption: deliveredCaption.value, icon: 'impact', tone: 'success' },
]);

const activity = computed(() => [
    { label: d.value.mine.drafts, value: props.mine.draft, cls: 'text-neutral-ink' },
    { label: d.value.mine.inReview, value: props.mine.inReview, cls: 'text-info-ink' },
    { label: d.value.mine.approved, value: props.mine.approved, cls: 'text-success-ink' },
    { label: d.value.mine.projects, value: props.mine.projects, cls: 'text-brand-ink' },
    { label: d.value.mine.tasks, value: taskCount.value, cls: taskCount.value > 0 ? 'text-warning-ink' : 'text-neutral-ink' },
]);

const deliveredCaption = computed(() =>
    props.impact.avgImprovement > 0
        ? tr(d.value.impact.deliveredCaption, { value: number(props.impact.avgImprovement) })
        : d.value.impact.deliveredCaptionEmpty,
);
</script>

<template>
    <Head :title="d.head" />

    <!-- Lepas dari padding <main> supaya section bisa selebar layar. -->
    <div class="-m-4 sm:-m-6 lg:-m-8">
        <!-- Titik navigasi section (desktop). -->
        <nav class="fixed right-5 top-1/2 z-20 hidden -translate-y-1/2 flex-col gap-3 md:flex" :aria-label="d.head">
            <button
                v-for="sec in sections"
                :key="sec.id"
                type="button"
                class="group relative flex h-3 w-3 items-center justify-center"
                :aria-label="sec.label"
                :aria-current="activeSection === sec.id ? 'true' : undefined"
                @click="scrollTo(sec.id)"
            >
                <span
                    class="block rounded-full transition-all duration-300"
                    :class="activeSection === sec.id ? 'h-3 w-3 bg-brand ring-4 ring-brand/20' : 'h-2 w-2 bg-ink-subtle/50 group-hover:bg-brand/60'"
                />
                <span
                    class="pointer-events-none absolute right-6 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-xs font-medium text-ink-inverted opacity-0 shadow-raised transition group-hover:opacity-100"
                >
                    {{ sec.label }}
                </span>
            </button>
        </nav>

        <!-- ============ 1. HERO ============ -->
        <section
            id="hero"
            class="snap-section relative isolate flex items-center overflow-hidden bg-gradient-to-br from-brand-soft via-surface to-surface-sunken px-6 py-16 sm:px-10 lg:px-16"
        >
            <!-- Dekorasi latar -->
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
                <div class="blob absolute -left-24 -top-24 h-96 w-96 rounded-full bg-brand/20 blur-3xl" />
                <div class="blob blob-slow absolute -bottom-32 right-0 h-[28rem] w-[28rem] rounded-full bg-info/10 blur-3xl" />
                <div class="grid-bg absolute inset-0 opacity-60" />
            </div>

            <div class="mx-auto grid w-full max-w-6xl items-center gap-12 lg:grid-cols-[1.15fr_1fr]">
                <div>
                    <p v-reveal class="inline-flex items-center gap-2 rounded-full border border-brand/20 bg-surface/80 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-brand-ink shadow-card backdrop-blur">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-brand opacity-60" />
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-brand" />
                        </span>
                        {{ d.hero.eyebrow }}
                    </p>

                    <p v-if="firstName" v-reveal="80" class="mt-6 text-lg font-medium text-ink-muted">
                        {{ tr(d.hero.greeting, { name: firstName }) }}
                    </p>

                    <h1 v-reveal="140" class="mt-2 text-4xl font-extrabold leading-tight tracking-tight text-ink sm:text-5xl lg:text-6xl">
                        {{ d.hero.title }}
                        <span class="text-gradient block">{{ d.hero.highlight }}</span>
                    </h1>

                    <p v-reveal="220" class="mt-5 max-w-xl text-base leading-relaxed text-ink-muted sm:text-lg">
                        {{ d.hero.subtitle }}
                    </p>

                    <div v-reveal="300" class="mt-8 flex flex-wrap gap-3">
                        <AppLink
                            v-if="links.createIdea"
                            :href="links.createIdea"
                            class="group inline-flex items-center gap-2 rounded-md bg-brand px-6 py-3 text-sm font-semibold text-white shadow-raised transition hover:-translate-y-0.5 hover:bg-brand-strong hover:shadow-overlay"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.plus" />
                            </svg>
                            {{ d.hero.createIdea }}
                        </AppLink>

                        <AppLink
                            :href="links.projects"
                            class="group inline-flex items-center gap-2 rounded-md border border-line bg-surface/90 px-6 py-3 text-sm font-semibold text-ink shadow-card backdrop-blur transition hover:-translate-y-0.5 hover:border-brand/40 hover:text-brand-ink"
                        >
                            {{ d.hero.exploreProjects }}
                            <svg class="h-4 w-4 transition group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.arrow" />
                            </svg>
                        </AppLink>
                    </div>
                </div>

                <!-- Ilustrasi alur Idea → Impact -->
                <div v-reveal="200" class="relative mx-auto w-full max-w-sm lg:max-w-none">
                    <div class="relative rounded-2xl border border-line bg-surface/80 p-6 shadow-overlay backdrop-blur">
                        <p class="text-xs font-semibold uppercase tracking-wider text-ink-subtle">{{ d.hero.flowCaption }}</p>

                        <ol class="relative mt-5 space-y-4">
                            <span aria-hidden="true" class="flow-line absolute bottom-6 left-6 top-6 w-0.5" />
                            <li
                                v-for="(node, i) in flow"
                                :key="node.icon"
                                class="flow-node relative flex items-center gap-4 rounded-xl border border-line bg-surface p-3 shadow-card"
                                :style="{ animationDelay: `${i * 0.6}s` }"
                            >
                                <span
                                    class="relative z-10 flex h-12 w-12 shrink-0 items-center justify-center rounded-xl"
                                    :class="i === flow.length - 1 ? 'bg-success text-white' : 'bg-brand-soft text-brand-ink'"
                                >
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS[node.icon]" />
                                    </svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-ink">{{ node.label }}</p>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-sunken">
                                        <div class="flow-bar h-full rounded-full" :class="i === flow.length - 1 ? 'bg-success' : 'bg-brand'" :style="{ animationDelay: `${i * 0.6}s` }" />
                                    </div>
                                </div>
                                <span class="text-xs font-bold text-ink-subtle">0{{ i + 1 }}</span>
                            </li>
                        </ol>
                    </div>
                </div>
            </div>

            <button
                type="button"
                class="absolute bottom-6 left-1/2 hidden -translate-x-1/2 flex-col items-center gap-1 text-xs font-medium text-ink-subtle transition hover:text-brand-ink sm:flex"
                @click="scrollTo('impact')"
            >
                {{ d.hero.scrollHint }}
                <svg class="h-5 w-5 animate-bounce" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.down" />
                </svg>
            </button>
        </section>

        <!-- ============ 2. IMPACT COUNTER ============ -->
        <section id="impact" ref="impactEl" class="snap-section flex flex-col justify-center bg-surface px-6 py-16 sm:px-10 lg:px-16">
            <div class="mx-auto w-full max-w-6xl">
                <div v-reveal class="mx-auto max-w-2xl text-center">
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-ink">{{ d.impact.eyebrow }}</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ d.impact.title }}</h2>
                    <p class="mt-3 text-ink-muted">{{ d.impact.subtitle }}</p>
                </div>

                <div class="mt-12 grid gap-5 md:grid-cols-3">
                    <div
                        v-for="(stat, i) in stats"
                        :key="stat.label"
                        v-reveal="i * 120"
                        class="stat-card group relative overflow-hidden rounded-2xl border border-line bg-surface p-7 shadow-card transition hover:-translate-y-1 hover:shadow-raised"
                    >
                        <div
                            aria-hidden="true"
                            class="absolute -right-10 -top-10 h-32 w-32 rounded-full opacity-60 blur-2xl transition group-hover:opacity-100"
                            :class="{ 'bg-brand/20': stat.tone === 'brand', 'bg-info/20': stat.tone === 'info', 'bg-success/20': stat.tone === 'success' }"
                        />
                        <span
                            class="flex h-11 w-11 items-center justify-center rounded-xl"
                            :class="{
                                'bg-brand-soft text-brand-ink': stat.tone === 'brand',
                                'bg-info-soft text-info-ink': stat.tone === 'info',
                                'bg-success-soft text-success-ink': stat.tone === 'success',
                            }"
                        >
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS[stat.icon]" />
                            </svg>
                        </span>
                        <p class="mt-5 text-5xl font-extrabold tabular-nums tracking-tight text-ink">{{ counted(stat.value) }}</p>
                        <p class="mt-1 text-base font-semibold text-ink">{{ stat.label }}</p>
                        <p class="mt-1 text-sm text-ink-subtle">{{ stat.caption }}</p>
                    </div>
                </div>

                <p v-if="impact.approvedIdeas > 0" v-reveal class="mt-10 text-center text-sm text-ink-muted">
                    <span class="rounded-full bg-success-soft px-3 py-1 font-medium text-success-ink">
                        {{ tr(d.impact.approvedNote, { count: number(impact.approvedIdeas) }) }}
                    </span>
                </p>
            </div>
        </section>

        <!-- ============ 3. HOW IT WORKS ============ -->
        <section id="how" class="snap-section flex flex-col justify-center bg-surface-sunken px-6 py-16 sm:px-10 lg:px-16">
            <div class="mx-auto w-full max-w-6xl">
                <div v-reveal class="mx-auto max-w-2xl text-center">
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-ink">{{ d.how.eyebrow }}</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ d.how.title }}</h2>
                </div>

                <ol class="relative mt-14 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                    <span aria-hidden="true" class="absolute left-[12.5%] right-[12.5%] top-7 hidden h-0.5 bg-gradient-to-r from-brand/10 via-brand/40 to-success/40 lg:block" />
                    <li v-for="(step, i) in steps" :key="step.title" v-reveal="i * 120" class="relative text-center">
                        <span
                            class="relative z-10 mx-auto flex h-14 w-14 items-center justify-center rounded-2xl text-white shadow-raised ring-4 ring-surface-sunken"
                            :class="i === steps.length - 1 ? 'bg-success' : 'bg-brand'"
                        >
                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS[step.icon]" />
                            </svg>
                        </span>
                        <p class="mt-4 text-xs font-bold uppercase tracking-wider text-ink-subtle">0{{ i + 1 }}</p>
                        <h3 class="mt-1 text-lg font-semibold text-ink">{{ step.title }}</h3>
                        <p class="mx-auto mt-2 max-w-xs text-sm leading-relaxed text-ink-muted">{{ step.body }}</p>
                    </li>
                </ol>
            </div>
        </section>

        <!-- ============ 4. WHY ============ -->
        <section id="why" class="snap-section flex flex-col justify-center bg-surface px-6 py-16 sm:px-10 lg:px-16">
            <div class="mx-auto grid w-full max-w-6xl gap-12 lg:grid-cols-[1fr_1.6fr] lg:items-center">
                <div v-reveal>
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-ink">{{ d.why.eyebrow }}</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ d.why.title }}</h2>
                    <AppLink
                        v-if="links.createIdea"
                        :href="links.createIdea"
                        class="group mt-6 inline-flex items-center gap-2 text-sm font-semibold text-brand-ink hover:underline"
                    >
                        {{ d.hero.createIdea }}
                        <svg class="h-4 w-4 transition group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.arrow" />
                        </svg>
                    </AppLink>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="(b, i) in benefits"
                        :key="b.title"
                        v-reveal="i * 100"
                        class="rounded-xl border border-line bg-surface-muted p-5 transition hover:-translate-y-1 hover:border-brand/30 hover:bg-surface hover:shadow-raised"
                    >
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-soft text-brand-ink">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS[b.icon]" />
                            </svg>
                        </span>
                        <h3 class="mt-4 font-semibold text-ink">{{ b.title }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-ink-muted">{{ b.body }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============ 5. RECENTLY DELIVERED ============ -->
        <section id="delivered" class="snap-section flex flex-col justify-center bg-surface-sunken px-6 py-16 sm:px-10 lg:px-16">
            <div class="mx-auto w-full max-w-6xl">
                <div v-reveal class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-brand-ink">{{ d.featured.eyebrow }}</p>
                        <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ d.featured.title }}</h2>
                        <p class="mt-2 text-ink-muted">{{ d.featured.subtitle }}</p>
                    </div>
                </div>

                <div v-if="featured.length" class="mt-10 grid gap-5 md:grid-cols-3">
                    <article
                        v-for="(p, i) in featured"
                        :key="p.id"
                        v-reveal="i * 120"
                        class="flex flex-col rounded-2xl border border-line bg-surface p-6 shadow-card transition hover:-translate-y-1 hover:shadow-raised"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span v-if="p.category" class="rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-semibold text-brand-ink">
                                {{ p.category }}
                            </span>
                            <span v-if="p.businessUnit" class="rounded-full bg-neutral-soft px-2.5 py-0.5 text-xs font-medium text-neutral-ink">
                                {{ p.businessUnit }}
                            </span>
                        </div>
                        <h3 class="mt-4 line-clamp-2 text-lg font-semibold text-ink">{{ p.name }}</h3>
                        <p class="mt-1 text-sm text-ink-subtle">{{ tr(d.featured.completed, { date: formatDate(p.completedAt) }) }}</p>

                        <div v-if="p.improvement !== null" class="mt-auto pt-6">
                            <div class="flex items-baseline gap-2">
                                <span class="text-3xl font-extrabold text-success-ink">{{ p.improvement > 0 ? '+' : '' }}{{ number(p.improvement) }}%</span>
                                <span class="text-xs text-ink-subtle">{{ d.featured.improvement }}</span>
                            </div>
                        </div>
                    </article>
                </div>

                <div
                    v-else
                    v-reveal
                    class="mt-10 rounded-2xl border border-dashed border-line-strong bg-surface p-10 text-center text-ink-muted"
                >
                    {{ d.featured.empty }}
                </div>
            </div>
        </section>

        <!-- ============ 6. YOUR ACTIVITY ============ -->
        <section id="activity" class="snap-section flex flex-col justify-center bg-surface px-6 py-16 sm:px-10 lg:px-16">
            <div class="mx-auto w-full max-w-6xl">
                <div v-reveal>
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-ink">{{ d.mine.eyebrow }}</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ d.mine.title }}</h2>
                </div>

                <div v-if="hasActivity" class="mt-10 grid grid-cols-2 gap-4 md:grid-cols-5">
                    <div
                        v-for="(item, i) in activity"
                        :key="item.label"
                        v-reveal="i * 80"
                        class="rounded-xl border border-line bg-surface-muted p-5"
                    >
                        <p class="text-3xl font-bold tabular-nums" :class="item.cls">{{ number(item.value) }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ item.label }}</p>
                    </div>
                </div>

                <div
                    v-else
                    v-reveal
                    class="mt-10 flex flex-col items-start gap-4 rounded-2xl border border-dashed border-line-strong bg-surface-muted p-8 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div>
                        <p class="text-lg font-semibold text-ink">{{ d.mine.emptyTitle }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ d.mine.emptyBody }}</p>
                    </div>
                    <AppLink
                        v-if="links.createIdea"
                        :href="links.createIdea"
                        class="inline-flex shrink-0 items-center gap-2 rounded-md bg-brand px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-strong"
                    >
                        {{ d.hero.createIdea }}
                    </AppLink>
                </div>

                <div v-if="hasActivity" class="mt-6 flex flex-wrap gap-3">
                    <AppLink
                        v-if="links.myIdeas"
                        :href="links.myIdeas"
                        class="inline-flex items-center gap-2 rounded-md border border-line bg-surface px-4 py-2 text-sm font-semibold text-ink transition hover:border-brand/40 hover:text-brand-ink"
                    >
                        {{ d.mine.viewIdeas }}
                    </AppLink>
                    <AppLink
                        v-if="taskItems[0]?.href"
                        :href="taskItems[0].href"
                        :external="taskItems[0].external"
                        class="inline-flex items-center gap-2 rounded-md border border-warning/40 bg-warning-soft px-4 py-2 text-sm font-semibold text-warning-ink transition hover:bg-warning/10"
                    >
                        {{ d.mine.openTaskBox }}
                        <span class="rounded-full bg-warning px-2 text-xs text-white">{{ taskCount }}</span>
                    </AppLink>
                </div>
            </div>
        </section>

        <!-- ============ 7. CTA + FAQ ============ -->
        <section id="cta" class="snap-section flex flex-col justify-center bg-surface-sunken px-6 py-16 sm:px-10 lg:px-16">
            <div class="mx-auto w-full max-w-6xl">
                <div
                    v-reveal
                    class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-brand to-brand-strong px-8 py-14 dark:from-brand-soft dark:to-brand/50 text-center shadow-overlay sm:px-16"
                >
                    <div aria-hidden="true" class="absolute -left-16 -top-16 -z-10 h-64 w-64 rounded-full bg-white/10 blur-2xl" />
                    <div aria-hidden="true" class="absolute -bottom-20 -right-10 -z-10 h-72 w-72 rounded-full bg-white/10 blur-2xl" />
                    <h2 class="text-3xl font-bold tracking-tight text-white sm:text-4xl">{{ d.cta.title }}</h2>
                    <p class="mx-auto mt-3 max-w-2xl text-white/85">{{ d.cta.body }}</p>
                    <div class="mt-8 flex flex-wrap justify-center gap-3">
                        <AppLink
                            v-if="links.createIdea"
                            :href="links.createIdea"
                            class="inline-flex items-center gap-2 rounded-md bg-white px-6 py-3 text-sm font-semibold text-brand shadow-raised transition hover:-translate-y-0.5"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.plus" />
                            </svg>
                            {{ d.hero.createIdea }}
                        </AppLink>
                        <AppLink
                            v-if="links.guidelines"
                            :href="links.guidelines"
                            class="inline-flex items-center gap-2 rounded-md border border-white/40 px-6 py-3 text-sm font-semibold text-white transition hover:bg-white/10"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.book" />
                            </svg>
                            {{ d.cta.guidelines }}
                        </AppLink>
                    </div>
                </div>

                <div class="mx-auto mt-16 max-w-3xl">
                    <h2 v-reveal class="text-center text-2xl font-bold tracking-tight text-ink">{{ d.faq.title }}</h2>
                    <div class="mt-8 divide-y divide-line overflow-hidden rounded-xl border border-line bg-surface shadow-card">
                        <div v-for="(f, i) in faqs" :key="i">
                            <button
                                type="button"
                                class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left text-sm font-semibold text-ink transition hover:bg-surface-muted"
                                :aria-expanded="openFaq === i"
                                @click="openFaq = openFaq === i ? null : i"
                            >
                                {{ f.q }}
                                <svg
                                    class="h-4 w-4 shrink-0 text-ink-subtle transition-transform"
                                    :class="{ 'rotate-180': openFaq === i }"
                                    fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" :d="ICONS.chevron" />
                                </svg>
                            </button>
                            <div class="faq-body grid transition-all duration-300" :class="openFaq === i ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                                <p class="overflow-hidden px-5 text-sm leading-relaxed text-ink-muted" :class="{ 'pb-4': openFaq === i }">{{ f.a }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<style>
/* Full-page scroll: <main> (wadah gulir AppLayout) berhenti di tiap section.
   Tidak scoped karena <main> berada di luar komponen ini. */
main.landing-snap {
    scroll-snap-type: y mandatory;
    scroll-behavior: smooth;
}

main.landing-snap .snap-section {
    scroll-snap-align: start;
    scroll-snap-stop: always;
    min-height: calc(100vh - var(--topbar-height));
}

/* Layar pendek/sempit: section bisa lebih tinggi dari layar, jadi snap dibuat
   lunak supaya isinya tetap bisa dibaca sampai bawah. */
@media (max-width: 767px), (max-height: 640px) {
    main.landing-snap {
        scroll-snap-type: y proximity;
    }
}

@media (prefers-reduced-motion: reduce) {
    main.landing-snap {
        scroll-behavior: auto;
    }
}
</style>

<style scoped>
/* Teks gradasi pada kata kunci hero. */
.text-gradient {
    background-image: linear-gradient(90deg, rgb(var(--color-brand)), rgb(var(--color-brand-strong)), rgb(var(--color-warning)));
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

/* Pola grid halus di latar hero, memudar ke bawah. */
.grid-bg {
    background-image:
        linear-gradient(rgb(var(--color-line) / 0.6) 1px, transparent 1px),
        linear-gradient(90deg, rgb(var(--color-line) / 0.6) 1px, transparent 1px);
    background-size: 40px 40px;
    mask-image: radial-gradient(ellipse at 30% 20%, black 20%, transparent 70%);
}

.blob {
    animation: float 14s ease-in-out infinite;
}
.blob-slow {
    animation-duration: 20s;
    animation-direction: reverse;
}

@keyframes float {
    0%, 100% { transform: translate(0, 0) scale(1); }
    50% { transform: translate(2rem, 1.5rem) scale(1.08); }
}

/* Garis penghubung alur di ilustrasi hero. */
.flow-line {
    background-image: linear-gradient(to bottom, rgb(var(--color-brand) / 0.5), rgb(var(--color-success) / 0.6));
}

.flow-bar {
    width: 0;
    animation: fill 2.4s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

@keyframes fill {
    to { width: 100%; }
}

.flow-node {
    animation: glow 4.8s ease-in-out infinite;
}

@keyframes glow {
    0%, 15%, 100% { box-shadow: 0 1px 2px rgb(0 0 0 / 0.04); }
    7% { box-shadow: 0 0 0 3px rgb(var(--color-brand) / 0.25); }
}

/* v-reveal */
.reveal {
    opacity: 0;
    transform: translateY(1.5rem);
    transition: opacity 0.7s cubic-bezier(0.16, 1, 0.3, 1), transform 0.7s cubic-bezier(0.16, 1, 0.3, 1);
}
.reveal-in {
    opacity: 1;
    transform: none;
}

@media (prefers-reduced-motion: reduce) {
    .blob, .flow-node, .flow-bar {
        animation: none;
    }
    .flow-bar {
        width: 100%;
    }
}
</style>
