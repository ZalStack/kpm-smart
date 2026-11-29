<script setup>
import { inject, ref, computed, watch, onUnmounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import UserLayout from '@/Layouts/UserLayout.vue';
import Input from '@/Components/ui/input/Input.vue';
import Select from '@/Components/ui/select/Select.vue';
import Pagination from '@/Components/shared/Pagination.vue';
import { Icon } from '@iconify/vue/offline';
import { Line, Bar, Doughnut } from 'vue-chartjs';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    ArcElement,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, BarElement, ArcElement, Tooltip, Legend, Filler);

const route = inject('route');

const props = defineProps({
    sessions: { type: Object, default: () => ({ data: [], links: [], total: 0, current_page: 1, per_page: 9 }) },
    stats: { type: Object, default: () => ({}) },
    charts: { type: Object, default: () => ({ progress: [], packages: [], grades: { labels: [], values: [] } }) },
    filterOptions: { type: Object, default: () => ({ packages: [], bidangs: [] }) },
    filters: { type: Object, default: () => ({}) },
});

/* ============================ Filter ============================ */
const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');
const bidang = ref(props.filters.bidang || '');
const paket = ref(props.filters.package || '');
const period = ref(props.filters.period || 'all');
const sort = ref(props.filters.sort || 'newest');

const periodOptions = [
    { value: 'all', label: 'Semua Waktu' },
    { value: '7', label: '7 Hari Terakhir' },
    { value: '30', label: '30 Hari Terakhir' },
    { value: '90', label: '3 Bulan Terakhir' },
    { value: '365', label: '1 Tahun Terakhir' },
];

const sortOptions = [
    { value: 'newest', label: 'Terbaru' },
    { value: 'oldest', label: 'Terlama' },
    { value: 'highest', label: 'Nilai Tertinggi' },
    { value: 'lowest', label: 'Nilai Terendah' },
    { value: 'title', label: 'Judul A - Z' },
];

const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'completed', label: 'Selesai' },
    { value: 'in_progress', label: 'Sedang Berjalan' },
];

const hasActiveFilters = computed(() =>
    search.value.trim() !== ''
    || status.value !== ''
    || bidang.value !== ''
    || paket.value !== ''
    || period.value !== 'all'
    || sort.value !== 'newest'
);

let searchTimer = null;

function applyFilters(resetPage = true) {
    const query = {
        search: search.value.trim(),
        status: status.value,
        bidang: bidang.value,
        package: paket.value,
        period: period.value,
        sort: sort.value,
    };

    if (!resetPage) query.page = props.sessions.current_page || 1;

    router.get(route('user.riwayat'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters(), 400);
});

watch([status, bidang, paket, period, sort], () => applyFilters());

onUnmounted(() => clearTimeout(searchTimer));

function resetFilters() {
    clearTimeout(searchTimer);
    search.value = '';
    status.value = '';
    bidang.value = '';
    paket.value = '';
    period.value = 'all';
    sort.value = 'newest';
    applyFilters();
}

/* ============================ Statistik ============================ */
const num = (value) => Number(value) || 0;

const totalSessions = computed(() => num(props.stats.total_sessions));
const completedCount = computed(() => num(props.stats.completed));
const inProgressCount = computed(() => num(props.stats.in_progress));
const avgScore = computed(() => num(props.stats.avg_score));
const bestScore = computed(() => num(props.stats.best_score));
const accuracy = computed(() => num(props.stats.accuracy));
const totalQuestions = computed(() => num(props.stats.total_questions));
const correctTotal = computed(() => num(props.stats.correct));
const wrongTotal = computed(() => num(props.stats.wrong));
const unansweredTotal = computed(() => num(props.stats.unanswered));
const packagesDone = computed(() => num(props.stats.packages_done));
const hasSessionData = computed(() => totalSessions.value > 0);
const hasChartData = computed(() => completedCount.value > 0);

const statCards = computed(() => [
    {
        label: 'Tugas Selesai',
        value: completedCount.value,
        note: inProgressCount.value > 0 ? `${inProgressCount.value} masih berjalan` : `${packagesDone.value} paket dikerjakan`,
        icon: 'mdi:clipboard-text',
        box: 'bg-primary/10 text-primary',
        valueClass: 'text-primary',
    },
    {
        label: 'Rata-rata Nilai',
        value: avgScore.value.toFixed(0),
        note: gradeOf(avgScore.value).label,
        icon: 'mdi:trending-up',
        box: 'bg-indigo-50 text-indigo-600',
        valueClass: gradeOf(avgScore.value).color,
    },
    {
        label: 'Nilai Tertinggi',
        value: bestScore.value.toFixed(0),
        note: 'prestasi terbaikmu',
        icon: 'mdi:trophy',
        box: 'bg-amber-50 text-amber-600',
        valueClass: 'text-amber-600',
    },
    {
        label: 'Akurasi Jawaban',
        value: `${accuracy.value.toFixed(0)}%`,
        note: `${totalQuestions.value} soal dinilai`,
        icon: 'mdi:target',
        box: 'bg-emerald-50 text-emerald-600',
        valueClass: 'text-emerald-600',
    },
]);

function gradeOf(score) {
    const s = num(score);
    if (s >= 90) return { label: 'Sangat Baik', color: 'text-emerald-600', icon: 'mdi:trophy', bg: 'bg-emerald-50', ring: 'border-emerald-200' };
    if (s >= 75) return { label: 'Baik', color: 'text-blue-600', icon: 'mdi:check-circle', bg: 'bg-blue-50', ring: 'border-blue-200' };
    if (s >= 60) return { label: 'Cukup', color: 'text-yellow-600', icon: 'mdi:chart-bar', bg: 'bg-yellow-50', ring: 'border-yellow-200' };
    return { label: 'Perlu Latihan', color: 'text-red-500', icon: 'mdi:book-open-page-variant', bg: 'bg-red-50', ring: 'border-red-200' };
}

function scoreBarColor(score) {
    const s = num(score);
    if (s >= 90) return 'bg-emerald-500';
    if (s >= 75) return 'bg-blue-500';
    if (s >= 60) return 'bg-yellow-500';
    return 'bg-red-500';
}

function formatDuration(seconds) {
    const total = num(seconds);
    if (!total) return '0 mnt';
    const m = Math.floor(total / 60);
    const s = total % 60;
    if (m >= 60) {
        const h = Math.floor(m / 60);
        return `${h} jam ${m % 60} mnt`;
    }
    return m > 0 ? `${m} mnt ${s} dtk` : `${s} dtk`;
}

function formatDate(dateStr) {
    if (!dateStr) return '-';
    return new Date(dateStr).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

const bidangColors = {
    MTK: { bg: 'bg-blue-50', text: 'text-blue-600', border: 'border-blue-200', icon: 'mdi:math-compass' },
    IPA: { bg: 'bg-emerald-50', text: 'text-emerald-600', border: 'border-emerald-200', icon: 'mdi:flask-outline' },
    IPS: { bg: 'bg-amber-50', text: 'text-amber-600', border: 'border-amber-200', icon: 'mdi:earth' },
    default: { bg: 'bg-slate-50', text: 'text-slate-600', border: 'border-slate-200', icon: 'mdi:folder-outline' },
};

function bidangMeta(bidang) {
    if (!bidang) return bidangColors.default;
    const key = Object.keys(bidangColors).find((k) => k !== 'default' && String(bidang).toUpperCase().includes(k));
    return bidangColors[key] || bidangColors.default;
}

/* ============================ Grafik ============================ */
const CHART = {
    indigo: '#4f46e5',
    indigoFill: 'rgba(79, 70, 229, 0.14)',
    palette: ['#4f46e5', '#0284c7', '#7c3aed', '#0891b2', '#6366f1', '#0ea5e9', '#8b5cf6', '#06b6d4'],
    grades: ['#10b981', '#3b82f6', '#f59e0b', '#ef4444'],
};

const progressData = computed(() => ({
    labels: props.charts.progress.map((p) => p.date),
    datasets: [
        {
            label: 'Nilai',
            data: props.charts.progress.map((p) => p.score),
            borderColor: CHART.indigo,
            backgroundColor: CHART.indigoFill,
            fill: true,
            tension: 0.4,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBackgroundColor: CHART.indigo,
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
        },
    ],
}));

const progressOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            cornerRadius: 10,
            callbacks: {
                label: (ctx) => ` Nilai: ${ctx.parsed.y}`,
                afterLabel: (ctx) => ` ${props.charts.progress[ctx.dataIndex]?.package || ''}`,
            },
        },
    },
    scales: {
        y: {
            min: 0,
            max: 100,
            ticks: { callback: (v) => v + '%', maxTicksLimit: 5, color: '#64748b', font: { size: 10 } },
            grid: { color: 'rgba(148, 163, 184, 0.15)' },
            border: { display: false },
        },
        x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8, color: '#64748b', font: { size: 10 } },
            border: { display: false },
        },
    },
};

const truncate = (text, max = 20) => {
    const value = String(text || '');
    return value.length > max ? value.slice(0, max - 1) + '…' : value;
};

const packageData = computed(() => ({
    labels: props.charts.packages.map((p) => truncate(p.name)),
    datasets: [
        {
            label: 'Rata-rata Nilai',
            data: props.charts.packages.map((p) => p.avg),
            backgroundColor: CHART.palette,
            borderRadius: 10,
            maxBarThickness: 44,
        },
    ],
}));

const packageOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            cornerRadius: 10,
            callbacks: {
                label: (ctx) => ` Rata-rata: ${ctx.parsed.y}`,
                afterLabel: (ctx) => ` ${props.charts.packages[ctx.dataIndex]?.attempts || 0} kali dikerjakan`,
            },
        },
    },
    scales: {
        y: {
            min: 0,
            max: 100,
            ticks: { callback: (v) => v + '%', maxTicksLimit: 5, color: '#64748b', font: { size: 10 } },
            grid: { color: 'rgba(148, 163, 184, 0.15)' },
            border: { display: false },
        },
        x: {
            grid: { display: false },
            ticks: { color: '#64748b', font: { size: 10 }, maxRotation: 0, autoSkip: false },
            border: { display: false },
        },
    },
};

const gradeData = computed(() => ({
    labels: props.charts.grades.labels,
    datasets: [
        {
            data: props.charts.grades.values,
            backgroundColor: CHART.grades,
            borderWidth: 0,
            hoverOffset: 8,
            cutout: '70%',
        },
    ],
}));

const gradeOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            cornerRadius: 10,
            callbacks: {
                label: (ctx) => ` ${ctx.label}: ${ctx.parsed} tugas`,
            },
        },
    },
};

const gradeLegend = computed(() =>
    props.charts.grades.labels.map((label, index) => ({
        label,
        value: props.charts.grades.values[index] ?? 0,
        color: CHART.grades[index],
    }))
);

const gradeTotal = computed(() => props.charts.grades.values.reduce((sum, value) => sum + num(value), 0));
const gradePercent = (value) => (gradeTotal.value > 0 ? Math.round((num(value) / gradeTotal.value) * 100) : 0);

const answerBreakdown = computed(() => [
    { label: 'Benar', value: correctTotal.value, track: 'bg-gradient-to-r from-emerald-400 to-emerald-600', text: 'text-emerald-600' },
    { label: 'Salah', value: wrongTotal.value, track: 'bg-gradient-to-r from-red-400 to-red-500', text: 'text-red-500' },
    { label: 'Kosong', value: unansweredTotal.value, track: 'bg-gradient-to-r from-slate-400 to-slate-500', text: 'text-slate-500' },
]);

const answerTotal = computed(() => correctTotal.value + wrongTotal.value + unansweredTotal.value);
const answerPercent = (value) => (answerTotal.value > 0 ? Math.round((num(value) / answerTotal.value) * 100) : 0);

const sessionList = computed(() => props.sessions?.data || []);
const sessionTotal = computed(() => num(props.sessions?.total));
const pageInfo = computed(() => {
    const perPage = num(props.sessions?.per_page) || 9;
    const current = num(props.sessions?.current_page) || 1;
    const from = sessionTotal.value === 0 ? 0 : (current - 1) * perPage + 1;
    const to = Math.min(current * perPage, sessionTotal.value);
    return `${from}–${to} dari ${sessionTotal.value} tugas`;
});
</script>

<template>
    <UserLayout>
        <Head title="Riwayat Tugas PR - PR KK" />

        <template #header-title>Riwayat Siswa Mengerjakan Tugas PR</template>
        <template #header-sub>Semua tugasmu: nilai, progres, filter, dan analitik pengerjaan dalam satu halaman.</template>

        <template #header-actions>
            <Link :href="route('user.packages.index')" class="btn-primary px-4 py-2.5 text-xs sm:text-sm">
                <Icon icon="mdi:book-open-page-variant" class="h-4 w-4" />
                Kerjakan Tugas PR
            </Link>
        </template>

        <!-- ============ KARTU RINGKASAN ============ -->
        <div v-if="hasSessionData" class="grid-stats anim-fade-in-up mb-6">
            <div v-for="card in statCards" :key="card.label" class="stat-tile-v2">
                <div class="flex items-start justify-between gap-2">
                    <span class="stat-label">{{ card.label }}</span>
                    <span class="icon-box-sm shrink-0" :class="card.box">
                        <Icon :icon="card.icon" class="h-5 w-5" />
                    </span>
                </div>
                <p class="stat-value mt-3" :class="card.valueClass">{{ card.value }}</p>
                <p class="mt-1 truncate text-xs text-muted-foreground">{{ card.note }}</p>
            </div>
        </div>

        <!-- ============ FILTER ============ -->
        <div class="ui-card anim-fade-in-up mb-6 p-4 sm:p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h3 class="section-title flex items-center gap-2">
                    <span class="icon-box-sm bg-primary/10 text-primary">
                        <Icon icon="mdi:filter-variant" class="h-5 w-5" />
                    </span>
                    Filter Riwayat
                </h3>
                <span class="chip bg-primary/10 text-primary">{{ sessionTotal }} tugas ditemukan</span>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <div class="relative sm:col-span-2 xl:col-span-2">
                    <Icon icon="mdi:magnify" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="search" type="search" placeholder="Cari judul tugas atau bidang studi..." class="h-11 rounded-xl border-border/60 pl-10" />
                </div>

                <Select v-model="paket" class="h-11 rounded-xl border-border/60" aria-label="Filter paket tugas">
                    <option value="">Semua Paket</option>
                    <option v-for="pkg in filterOptions.packages" :key="pkg.id" :value="String(pkg.id)">{{ pkg.title }}</option>
                </Select>

                <Select v-model="bidang" class="h-11 rounded-xl border-border/60" aria-label="Filter bidang studi">
                    <option value="">Semua Bidang</option>
                    <option v-for="b in filterOptions.bidangs" :key="b" :value="b">{{ b }}</option>
                </Select>

                <Select v-model="status" class="h-11 rounded-xl border-border/60" aria-label="Filter status">
                    <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                </Select>

                <Select v-model="period" class="h-11 rounded-xl border-border/60" aria-label="Filter rentang waktu">
                    <option v-for="opt in periodOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                </Select>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold text-muted-foreground">Urutkan:</span>
                    <Select v-model="sort" class="h-9 w-auto min-w-[150px] rounded-xl border-border/60 text-xs" aria-label="Urutkan riwayat">
                        <option v-for="opt in sortOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </Select>
                </div>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="btn-ghost gap-1.5 px-3 py-2 text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                    @click="resetFilters"
                >
                    <Icon icon="mdi:restart" class="h-4 w-4" />
                    Reset Filter
                </button>
            </div>
        </div>

        <!-- ============ KEADAAN KOSONG ============ -->
        <div v-if="!hasSessionData && !hasActiveFilters" class="empty-state anim-fade-in">
            <div class="empty-state-icon">
                <Icon icon="mdi:clipboard-text-clock-outline" class="h-8 w-8" />
            </div>
            <h3 class="text-lg font-bold text-foreground">Belum Ada Riwayat</h3>
            <p class="mt-2 max-w-sm text-sm leading-relaxed text-muted-foreground">
                Kamu belum pernah mengerjakan tugas PR. Mulai kerjakan PR pekanan, lalu pantau nilaimu di sini.
            </p>
            <Link :href="route('user.packages.index')" class="btn-primary mt-6 px-7 py-3">
                <Icon icon="mdi:package-variant" class="h-4 w-4" />
                Lihat Daftar Tugas PR
            </Link>
        </div>

        <div v-else-if="!hasSessionData" class="empty-state anim-fade-in">
            <div class="empty-state-icon">
                <Icon icon="mdi:magnify" class="h-8 w-8" />
            </div>
            <h3 class="text-lg font-bold text-foreground">Tidak Ada Data</h3>
            <p class="mt-2 max-w-sm text-sm leading-relaxed text-muted-foreground">
                Tidak ditemukan riwayat yang cocok dengan filter pilihanmu. Coba ubah kata kunci atau rentang waktu.
            </p>
            <button type="button" class="btn-outline mt-6 px-6 py-3" @click="resetFilters">
                <Icon icon="mdi:restart" class="h-4 w-4" />
                Reset Filter
            </button>
        </div>

        <!-- ============ GRAFIK ============ -->
        <template v-else>
            <div class="mb-6 grid grid-cols-1 gap-5 lg:grid-cols-3">
                <!-- Progres nilai -->
                <div class="ui-card anim-fade-in-up p-5 sm:p-6 lg:col-span-2">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <h3 class="section-title flex items-center gap-2">
                            <span class="icon-box-sm bg-indigo-50 text-indigo-600">
                                <Icon icon="mdi:chart-timeline-variant" class="h-5 w-5" />
                            </span>
                            Progres Nilai
                        </h3>
                        <span class="chip bg-muted text-muted-foreground">{{ completedCount }} tugas dinilai</span>
                    </div>

                    <div v-if="hasChartData" class="h-60 sm:h-72">
                        <Line :data="progressData" :options="progressOptions" />
                    </div>
                    <div v-else class="flex h-60 flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-muted/30 text-center sm:h-72">
                        <Icon icon="mdi:chart-line" class="mb-3 h-8 w-8 text-muted-foreground/50" />
                        <p class="text-sm font-semibold text-foreground">Belum ada nilai masuk</p>
                        <p class="mt-1 max-w-xs text-xs text-muted-foreground">Selesaikan minimal satu tugas untuk melihat grafik progresmu.</p>
                    </div>
                </div>

                <!-- Distribusi predikat -->
                <div class="ui-card anim-fade-in-up p-5 sm:p-6">
                    <h3 class="section-title mb-5 flex items-center gap-2">
                        <span class="icon-box-sm bg-amber-50 text-amber-600">
                            <Icon icon="mdi:chart-donut" class="h-5 w-5" />
                        </span>
                        Distribusi Nilai
                    </h3>

                    <div v-if="hasChartData" class="flex flex-col items-center gap-5">
                        <div class="relative h-44 w-44">
                            <Doughnut :data="gradeData" :options="gradeOptions" />
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <span class="text-2xl font-extrabold text-foreground">{{ gradeTotal }}</span>
                                <span class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">tugas</span>
                            </div>
                        </div>

                        <div class="w-full space-y-2">
                            <div v-for="item in gradeLegend" :key="item.label" class="flex items-center gap-2.5">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: item.color }"></span>
                                <span class="min-w-0 flex-1 truncate text-xs font-semibold text-foreground">{{ item.label }}</span>
                                <span class="text-xs font-bold text-muted-foreground">{{ item.value }}</span>
                                <span class="w-9 text-right text-[10px] font-bold text-muted-foreground/70">{{ gradePercent(item.value) }}%</span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="flex h-56 flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-muted/30 text-center">
                        <Icon icon="mdi:chart-donut" class="mb-3 h-8 w-8 text-muted-foreground/50" />
                        <p class="text-sm font-semibold text-foreground">Belum ada data</p>
                    </div>
                </div>
            </div>

            <div class="mb-6 grid grid-cols-1 gap-5 lg:grid-cols-3">
                <!-- Rata-rata per paket -->
                <div class="ui-card anim-fade-in-up p-5 sm:p-6 lg:col-span-2">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <h3 class="section-title flex items-center gap-2">
                            <span class="icon-box-sm bg-sky-50 text-sky-600">
                                <Icon icon="mdi:package-variant" class="h-5 w-5" />
                            </span>
                            Rata-rata Nilai per Paket
                        </h3>
                        <span class="chip bg-muted text-muted-foreground">{{ charts.packages.length }} paket</span>
                    </div>

                    <div v-if="charts.packages.length" class="h-60 sm:h-72">
                        <Bar :data="packageData" :options="packageOptions" />
                    </div>
                    <div v-else class="flex h-60 items-center justify-center rounded-2xl border border-dashed border-border bg-muted/30 text-center sm:h-72">
                        <p class="text-sm text-muted-foreground">Belum ada paket yang dinilai.</p>
                    </div>
                </div>

                <!-- Rincian jawaban -->
                <div class="ui-card anim-fade-in-up p-5 sm:p-6">
                    <h3 class="section-title mb-5 flex items-center gap-2">
                        <span class="icon-box-sm bg-emerald-50 text-emerald-600">
                            <Icon icon="mdi:check-decagram-outline" class="h-5 w-5" />
                        </span>
                        Rincian Jawaban
                    </h3>

                    <div class="space-y-4">
                        <div v-for="item in answerBreakdown" :key="item.label">
                            <div class="mb-1.5 flex items-center justify-between text-xs">
                                <span class="font-semibold text-muted-foreground">{{ item.label }}</span>
                                <span class="font-extrabold" :class="item.text">{{ item.value }} ({{ answerPercent(item.value) }}%)</span>
                            </div>
                            <div class="progress-track">
                                <div
                                    class="h-full rounded-full transition-all duration-700"
                                    :class="item.track"
                                    :style="{ width: answerPercent(item.value) + '%' }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 grid grid-cols-2 gap-3 border-t border-border/60 pt-4">
                        <div class="rounded-2xl bg-muted/40 p-3 text-center">
                            <p class="text-lg font-extrabold text-foreground">{{ totalQuestions }}</p>
                            <p class="mt-0.5 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Total Soal</p>
                        </div>
                        <div class="rounded-2xl bg-muted/40 p-3 text-center">
                            <p class="text-lg font-extrabold text-foreground">{{ formatDuration(props.stats.total_duration_seconds) }}</p>
                            <p class="mt-0.5 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Waktu Total</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ DAFTAR TUGAS ============ -->
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h3 class="section-title flex items-center gap-2">
                    <span class="icon-box-sm bg-primary/10 text-primary">
                        <Icon icon="mdi:format-list-bulleted" class="h-5 w-5" />
                    </span>
                    Daftar Tugas
                </h3>
                <span class="text-xs font-semibold text-muted-foreground">{{ pageInfo }}</span>
            </div>

            <div v-if="sessionList.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="(session, idx) in sessionList"
                    :key="session.id"
                    :style="{ animationDelay: (idx * 40) + 'ms' }"
                    class="ui-card anim-fade-in-up ui-card-hover group overflow-hidden opacity-0 [animation-fill-mode:forwards]"
                >
                    <!-- Bilah skor / status -->
                    <div class="h-1.5 w-full bg-muted/50">
                        <div
                            v-if="session.status === 'completed'"
                            class="h-full rounded-full transition-all duration-700"
                            :class="scoreBarColor(num(session.score))"
                            :style="{ width: Math.min(num(session.score), 100) + '%' }"
                        ></div>
                        <div v-else class="h-full w-1/3 animate-pulse rounded-full bg-sky-400"></div>
                    </div>

                    <div class="p-5">
                        <div class="mb-3 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <span
                                    class="chip mb-2 border"
                                    :class="[bidangMeta(session.package?.bidang).bg, bidangMeta(session.package?.bidang).text, bidangMeta(session.package?.bidang).border]"
                                >
                                    <Icon :icon="bidangMeta(session.package?.bidang).icon" class="h-3 w-3" />
                                    {{ session.package?.bidang || 'Umum' }}
                                </span>
                                <h4 class="line-clamp-2 text-sm font-bold leading-tight text-foreground transition-colors group-hover:text-primary">
                                    {{ session.package?.title || 'Tugas PR' }}
                                </h4>
                                <p v-if="session.card_title" class="mt-1 truncate text-[11px] font-semibold text-muted-foreground">
                                    <Icon icon="mdi:cards-outline" class="mr-1 inline h-3 w-3" />{{ session.card_title }}
                                </p>
                            </div>

                            <span
                                v-if="session.status === 'completed'"
                                class="score-pill ring-1 shadow-sm"
                                :class="[gradeOf(session.score).bg, gradeOf(session.score).color, gradeOf(session.score).ring]"
                            >
                                <Icon :icon="gradeOf(session.score).icon" class="h-4 w-4" />
                                {{ num(session.score).toFixed(0) }}
                            </span>
                            <span v-else class="chip border border-sky-200 bg-sky-50 text-sky-700">
                                <Icon icon="mdi:clock-outline" class="h-3.5 w-3.5" />
                                Berjalan
                            </span>
                        </div>

                        <div class="mb-4 grid grid-cols-3 gap-2">
                            <div class="rounded-xl border border-emerald-100/60 bg-emerald-50/80 p-2.5 text-center">
                                <p class="text-sm font-extrabold text-emerald-600">{{ session.correct }}</p>
                                <p class="mt-0.5 text-[10px] text-emerald-700/60">Benar</p>
                            </div>
                            <div class="rounded-xl border border-red-100/60 bg-red-50/80 p-2.5 text-center">
                                <p class="text-sm font-extrabold text-red-500">{{ session.wrong }}</p>
                                <p class="mt-0.5 text-[10px] text-red-700/60">Salah</p>
                            </div>
                            <div class="rounded-xl border border-border/40 bg-muted/50 p-2.5 text-center">
                                <p class="text-sm font-extrabold text-muted-foreground">{{ session.unanswered }}</p>
                                <p class="mt-0.5 text-[10px] text-muted-foreground/60">Kosong</p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-3">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted-foreground">
                                <span class="inline-flex items-center gap-1">
                                    <Icon icon="mdi:calendar-blank-outline" class="h-3.5 w-3.5" />
                                    {{ formatDate(session.finished_at || session.started_at) }}
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <Icon icon="mdi:clock-outline" class="h-3.5 w-3.5" />
                                    {{ formatDuration(session.duration_seconds) }}
                                </span>
                            </div>
                            <Link
                                :href="route('user.practice.show', session.id)"
                                class="inline-flex items-center gap-1.5 text-xs font-extrabold text-primary transition-all duration-300 group-hover:gap-2.5"
                            >
                                {{ session.status === 'completed' ? 'Lihat Detail' : 'Lanjutkan' }}
                                <Icon :icon="session.status === 'completed' ? 'mdi:arrow-right' : 'mdi:play'" class="h-3.5 w-3.5 transition-transform duration-300 group-hover:translate-x-1" />
                            </Link>
                        </div>
                    </div>
                </article>
            </div>

            <div v-else class="empty-state anim-fade-in">
                <div class="empty-state-icon">
                    <Icon icon="mdi:magnify" class="h-8 w-8" />
                </div>
                <p class="text-base font-bold text-foreground">Tidak Ditemukan</p>
                <p class="mt-1 text-sm text-muted-foreground">Tidak ada tugas yang cocok dengan filter pilihanmu.</p>
                <button type="button" class="btn-outline mt-5 px-5 py-2.5 text-xs" @click="resetFilters">Reset pencarian</button>
            </div>

            <Pagination v-if="sessions.links && sessions.links.length > 3" :links="sessions.links" />
        </template>
    </UserLayout>
</template>
