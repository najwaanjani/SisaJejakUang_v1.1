<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowUpDown, ChevronDown, Image as ImageIcon, Layers, Scale, ShieldCheck, TrendingDown, Wallet } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import MonthlyExpenseChart from '../../Components/User/MonthlyExpenseChart.vue';
import ReceiptPreviewModal from '../../Components/ReceiptPreviewModal.vue';
import { formatDateID, formatIDR, getMonthNameID } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

const props = defineProps({
    overview: {
        type: Object,
        required: true,
    },
    health: {
        type: Object,
        required: true,
    },
});

const sortKey = ref('date');
const sortOrder = ref('desc');
const activeReceiptTrx = ref(null);
const showInsights = ref(true);
const showComposition = ref(true);

onMounted(() => {
    const savedInsights = localStorage.getItem('ssju_dash_show_insights');
    if (savedInsights === '0') showInsights.value = false;
    const savedComp = localStorage.getItem('ssju_dash_show_comp');
    if (savedComp === '0') showComposition.value = false;
});

function toggleInsights() {
    showInsights.value = !showInsights.value;
    localStorage.setItem('ssju_dash_show_insights', showInsights.value ? '1' : '0');
}

function toggleComposition() {
    showComposition.value = !showComposition.value;
    localStorage.setItem('ssju_dash_show_comp', showComposition.value ? '1' : '0');
}

const indicatorDefs = [
    { key: 'saldo', label: 'Ketahanan Saldo (35%)' },
    { key: 'anggaran', label: 'Kepatuhan Anggaran (40%)' },
    { key: 'komposisi', label: 'Komposisi 30 Hari (25%)' },
];

const tierPalette = ['bg-indigo-600', 'bg-amber-500', 'bg-rose-500', 'bg-teal-500', 'bg-purple-500'];

const scoreColorClass = computed(() => {
    const st = props.health?.status;
    if (st === 'Sehat') return 'text-emerald-600';
    if (st === 'Waspada') return 'text-amber-500';
    if (st === 'Kritis') return 'text-rose-600';
    return 'text-slate-400';
});

const statusBadgeClass = computed(() => {
    const st = props.health?.status;
    if (st === 'Sehat') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (st === 'Waspada') return 'bg-amber-50 text-amber-700 border-amber-200';
    if (st === 'Kritis') return 'bg-rose-50 text-rose-700 border-rose-200';
    return 'bg-slate-100 text-slate-500 border-slate-200';
});

const confidenceBadgeClass = computed(() => {
    const conf = props.health?.keyakinan;
    if (conf === 'Tinggi') return 'bg-indigo-50 text-indigo-700 border-indigo-200';
    if (conf === 'Sedang') return 'bg-slate-100 text-slate-700 border-slate-200';
    return 'bg-amber-50 text-amber-700 border-amber-200';
});

const compositionList = computed(() => props.health?.komposisi_tingkat || []);
const totalCompositionSpent = computed(() =>
    compositionList.value.reduce((sum, item) => sum + Number(item.spent || 0), 0)
);

const topPenalties = computed(() => (props.health?.penyebab_turun || []).slice(0, 3));
const topRecommendations = computed(() => (props.health?.rekomendasi || []).slice(0, 3));

const sortedRecent = computed(() => {
    const list = [...(props.overview?.recent_transactions || [])];
    list.sort((a, b) => {
        if (sortKey.value === 'amount') {
            const diff = Number(a.nominal) - Number(b.nominal);
            return sortOrder.value === 'asc' ? diff : -diff;
        }
        const cmp = String(a.tanggal_transaksi).localeCompare(String(b.tanggal_transaksi));
        if (cmp !== 0) return sortOrder.value === 'asc' ? cmp : -cmp;
        return sortOrder.value === 'asc' ? Number(a.id) - Number(b.id) : Number(b.id) - Number(a.id);
    });
    return list.slice(0, 5);
});

function toggleSort(key) {
    if (sortKey.value === key) {
        sortOrder.value = sortOrder.value === 'desc' ? 'asc' : 'desc';
    } else {
        sortKey.value = key;
        sortOrder.value = 'desc';
    }
}

function indicatorStrength(val) {
    if (val >= 70) return { text: 'Kuat', bar: 'bg-emerald-500', txt: 'text-emerald-700' };
    if (val < 50) return { text: 'Lemah', bar: 'bg-rose-500', txt: 'text-rose-600' };
    return { text: 'Cukup', bar: 'bg-amber-500', txt: 'text-amber-600' };
}
</script>

<template>
    <Head title="Beranda Pengguna" />

    <div class="space-y-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Ringkasan Keuangan</h1>
            <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                Pantau kesehatan finansial, porsi pengeluaran 30 hari, dan transaksi terbaru Anda.
            </p>
        </div>

        <!-- Kartu Skor Kesehatan Finansial v2 -->
        <section class="glass-card rounded-3xl p-6 shadow-sm space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-6">
                <div class="space-y-2">
                    <p class="text-xs font-black text-slate-400 uppercase tracking-widest">Skor Kesehatan Finansial</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <span :class="scoreColorClass" class="text-5xl font-black leading-none">
                            {{ health.score === null ? '—' : health.score }}
                        </span>
                        <span :class="statusBadgeClass" class="px-3 py-1 rounded-full text-xs font-black uppercase border">
                            {{ health.status || 'Belum ada data' }}
                        </span>
                        <span
                            v-if="health.keyakinan && health.score !== null"
                            :class="confidenceBadgeClass"
                            class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                        >
                            Keyakinan {{ health.keyakinan }}
                        </span>
                    </div>
                    <p class="text-xs font-semibold text-slate-500">
                        Hari ke-{{ health.hari_ke }} dari {{ health.hari_total }}, {{ getMonthNameID(health.periode) }}
                    </p>
                    <p
                        v-if="health.skor_bulan_lalu && health.skor_bulan_lalu.score !== null"
                        class="text-xs font-bold text-indigo-600"
                    >
                        Bulan lalu ({{ health.skor_bulan_lalu.periode }}): {{ health.skor_bulan_lalu.score }} ({{ health.skor_bulan_lalu.status }})
                    </p>
                    <div v-if="health.dihaluskan || health.guardrail" class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 space-y-0.5">
                        <p v-if="health.dihaluskan">• Pelicinan awal bulan aktif (skor dasar {{ health.skor_dasar ?? '—' }}).</p>
                        <p v-if="health.guardrail">• Guardrail aktif: skor dibatasi karena total saldo tabungan habis/minus.</p>
                    </div>
                </div>

                <!-- 3 Indikator Berbobot -->
                <div class="flex-1 max-w-xl space-y-3">
                    <div v-for="def in indicatorDefs" :key="def.key" class="space-y-1">
                        <template v-if="health.indicators?.[def.key]?.available && health.indicators?.[def.key]?.score !== null">
                            <div class="flex justify-between text-xs font-bold gap-2">
                                <span class="text-slate-700">{{ def.label }}</span>
                                <span :class="indicatorStrength(Math.round(health.indicators[def.key].score)).txt" class="text-right">
                                    {{ Math.round(health.indicators[def.key].score) }}/100 ·
                                    {{ indicatorStrength(Math.round(health.indicators[def.key].score)).text }}
                                    <template v-if="health.indicators[def.key].kontribusi !== null && health.indicators[def.key].kontribusi !== undefined">
                                        · +{{ health.indicators[def.key].kontribusi }} poin
                                    </template>
                                </span>
                            </div>
                            <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                                <div
                                    :class="indicatorStrength(Math.round(health.indicators[def.key].score)).bar"
                                    class="h-full transition-all duration-500"
                                    :style="{ width: `${Math.min(100, Math.max(0, Math.round(health.indicators[def.key].score)))}%` }"
                                />
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex justify-between text-xs font-bold text-slate-500">
                                <span>{{ def.label }}</span>
                                <span class="text-slate-400 italic">Belum ada data</span>
                            </div>
                            <div class="w-full bg-slate-100 h-2 rounded-full" />
                        </template>
                    </div>
                </div>
            </div>

            <div v-if="topPenalties.length > 0 || topRecommendations.length > 0" class="pt-3 border-t border-slate-100 space-y-3">
                <button
                    type="button"
                    :aria-expanded="showInsights"
                    class="w-full min-h-[44px] flex items-center justify-between gap-2 text-left rounded-2xl px-3 py-2 bg-slate-50 hover:bg-slate-100 transition-colors"
                    @click="toggleInsights"
                >
                    <div>
                        <span class="text-xs font-black text-slate-700 block">
                            Analisis Skor & Rekomendasi Prioritas
                        </span>
                        <span v-if="!showInsights" class="text-[11px] text-slate-500 font-semibold">
                            {{ topPenalties.length }} penyebab skor turun · {{ topRecommendations.length }} rekomendasi — klik untuk buka
                        </span>
                    </div>
                    <ChevronDown
                        :class="showInsights ? 'rotate-180' : ''"
                        class="w-4 h-4 text-slate-500 shrink-0 transition-transform duration-200"
                    />
                </button>

                <div v-show="showInsights" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-if="topPenalties.length > 0" class="rounded-2xl bg-rose-50/70 border border-rose-100 p-4">
                        <p class="text-[11px] font-black text-rose-700 uppercase tracking-wider mb-2">
                            Penyebab Skor Turun
                        </p>
                        <ul class="space-y-1.5 text-xs text-slate-700">
                            <li v-for="(p, idx) in topPenalties" :key="idx" class="flex justify-between items-center gap-2">
                                <span>
                                    {{ p.sumber }}
                                    <span class="text-[11px] text-slate-400">({{ p.jenis }})</span>
                                </span>
                                <span class="font-black text-rose-600 shrink-0">-{{ p.poin_hilang }} poin</span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="topRecommendations.length > 0" :class="topPenalties.length === 0 ? 'md:col-span-2' : ''" class="rounded-2xl bg-indigo-50/70 border border-indigo-100 p-4">
                        <p class="text-[11px] font-black text-indigo-700 uppercase tracking-wider mb-2">
                            Rekomendasi Prioritas
                        </p>
                        <ul class="space-y-1.5 text-xs text-slate-700">
                            <li v-for="(rec, idx) in topRecommendations" :key="idx" class="flex items-start gap-2">
                                <span class="text-indigo-500 font-black mt-0.5">•</span>
                                <span>{{ rec }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- Komposisi Pengeluaran 30 Hari (Full-Width, Collapsible) -->
        <section class="glass-card rounded-3xl p-6 shadow-sm space-y-3">
            <button
                type="button"
                :aria-expanded="showComposition"
                class="w-full min-h-[44px] flex items-center justify-between gap-3 text-left"
                @click="toggleComposition"
            >
                <div>
                    <h2 class="text-base font-black text-slate-800">Komposisi Pengeluaran 30 Hari per Tingkat</h2>
                    <p class="text-xs text-slate-500">
                        {{ showComposition ? 'Distribusi aktual terhadap batas porsi tiap tingkat anggaran.' : `Total 30 hari: ${formatIDR(totalCompositionSpent)} — klik untuk rincian` }}
                    </p>
                </div>
                <ChevronDown
                    :class="showComposition ? 'rotate-180' : ''"
                    class="w-5 h-5 text-slate-500 shrink-0 transition-transform duration-200"
                />
            </button>

            <div v-show="showComposition" class="space-y-3 pt-1">
                <div v-if="compositionList.length === 0 || totalCompositionSpent <= 0" class="text-xs text-slate-400 italic py-4">
                    Belum ada pengeluaran dalam 30 hari terakhir.
                </div>
                <template v-else>
                    <div class="w-full h-4 rounded-full overflow-hidden flex bg-slate-100">
                        <template v-for="(k, idx) in compositionList" :key="k.tingkat_id || idx">
                            <div
                                v-if="Number(k.porsi) > 0"
                                :class="tierPalette[idx % tierPalette.length]"
                                class="h-full transition-all duration-500"
                                :style="{ width: `${k.porsi}%` }"
                                :title="`${k.nama || k.tingkat}: ${k.porsi}%`"
                            />
                        </template>
                    </div>

                    <div class="space-y-1.5 pt-2">
                        <div
                            v-for="(k, idx) in compositionList"
                            :key="`leg-${k.tingkat_id || idx}`"
                            class="flex flex-wrap items-center justify-between gap-2 text-xs py-1"
                        >
                            <span class="flex items-center gap-2 font-bold text-slate-700">
                                <span :class="tierPalette[idx % tierPalette.length]" class="w-2.5 h-2.5 rounded-full" />
                                <span>{{ k.nama || k.tingkat }}</span>
                                <span
                                    v-if="k.batas_porsi !== null && Number(k.porsi) > Number(k.batas_porsi)"
                                    class="bg-rose-50 text-rose-600 border border-rose-200 text-[10px] font-black px-2 py-0.5 rounded-full"
                                >
                                    Melebihi batas {{ k.batas_porsi }}%
                                </span>
                                <span v-else-if="k.batas_porsi !== null" class="text-[11px] text-slate-400 font-semibold">
                                    (maks {{ k.batas_porsi }}%)
                                </span>
                            </span>
                            <span class="font-black text-slate-800">
                                {{ k.porsi }}%
                                <span class="text-slate-400 font-semibold">({{ formatIDR(k.spent) }})</span>
                            </span>
                        </div>
                    </div>
                </template>
            </div>
        </section>

        <!-- Grafik Pengeluaran Harian Bulan Berjalan (Sumbu X = Hari Bulan Ini, Sumbu Y = Pengeluaran) -->
        <section class="glass-card rounded-3xl p-6 shadow-sm space-y-3">
            <div>
                <h2 class="text-base font-black text-slate-800">Grafik Pengeluaran Bulanan</h2>
                <p class="text-xs text-slate-500">
                    Tren pengeluaran per tanggal sepanjang bulan {{ getMonthNameID(overview.monthly_daily_trend?.periode || health.periode) }}.
                </p>
            </div>
            <MonthlyExpenseChart :trend="overview.monthly_daily_trend" />
        </section>

        <!-- 4 Kartu Statistik -->
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Saldo Tersedia</span>
                    <Wallet class="w-5 h-5 text-indigo-600" />
                </div>
                <p class="text-2xl font-black text-slate-800">{{ formatIDR(overview.total_balance) }}</p>
            </div>

            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Pengeluaran Bulan Ini</span>
                    <TrendingDown class="w-5 h-5 text-rose-500" />
                </div>
                <p class="text-2xl font-black text-rose-600">{{ formatIDR(overview.monthly_expense) }}</p>
            </div>

            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Total Batas Anggaran</span>
                    <Layers class="w-5 h-5 text-amber-500" />
                </div>
                <p class="text-2xl font-black text-slate-800">{{ formatIDR(overview.total_budget_limits) }}</p>
            </div>

            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Kebutuhan vs Keinginan</span>
                    <Scale class="w-5 h-5 text-emerald-600" />
                </div>
                <div class="space-y-1 text-xs font-bold">
                    <div class="flex justify-between">
                        <span class="text-emerald-700">Kebutuhan</span>
                        <span class="font-black text-slate-800">{{ formatIDR(overview.needs) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-amber-600">Keinginan</span>
                        <span class="font-black text-slate-800">{{ formatIDR(overview.wants) }}</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- 5 Transaksi Terakhir -->
        <section class="glass-card rounded-3xl shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-black text-slate-800">5 Transaksi Terakhir</h2>
                    <p class="text-xs text-slate-500">Klik header kolom untuk mengurutkan tanggal atau nominal.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold inline-flex items-center gap-1"
                        @click="toggleSort('date')"
                    >
                        <ArrowUpDown class="w-3.5 h-3.5" />
                        <span>Tanggal</span>
                    </button>
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold inline-flex items-center gap-1"
                        @click="toggleSort('amount')"
                    >
                        <ArrowUpDown class="w-3.5 h-3.5" />
                        <span>Nominal</span>
                    </button>
                    <Link
                        href="/transactions"
                        class="px-3 py-1.5 rounded-xl bg-indigo-50 text-indigo-700 text-xs font-black hover:bg-indigo-100"
                    >
                        Lihat Semua
                    </Link>
                </div>
            </div>

            <div v-if="sortedRecent.length === 0" class="p-8 text-center text-xs text-slate-400 font-semibold">
                Belum ada transaksi tercatat.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left">
                    <tbody class="divide-y divide-slate-100 text-sm">
                        <tr v-for="t in sortedRecent" :key="t.id" class="hover:bg-slate-50/70">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-slate-800">{{ t.keterangan }}</span>
                                    <button
                                        v-if="t.bukti_pengeluaran"
                                        type="button"
                                        title="Lihat Struk"
                                        class="text-indigo-600 hover:text-indigo-800 min-h-[36px] min-w-[36px] inline-flex items-center justify-center rounded-xl hover:bg-indigo-50"
                                        @click="activeReceiptTrx = t"
                                    >
                                        <ImageIcon class="w-4 h-4" />
                                    </button>
                                </div>
                                <p class="text-xs text-slate-400 font-semibold">
                                    {{ t.nama_buku || 'Buku Tabungan' }} ·
                                    <span class="text-indigo-500 font-bold">{{ formatDateID(t.tanggal_transaksi) }}</span>
                                    <template v-if="t.creator_name"> · Oleh {{ t.creator_name }}</template>
                                </p>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <span class="bg-indigo-50 text-indigo-700 font-bold px-2.5 py-1 rounded-lg text-[10px] mr-2">
                                    {{ t.nama_kategori }}
                                </span>
                                <span class="font-black text-rose-500">-{{ formatIDR(t.nominal) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <ReceiptPreviewModal :transaction="activeReceiptTrx" @close="activeReceiptTrx = null" />
    </div>
</template>
