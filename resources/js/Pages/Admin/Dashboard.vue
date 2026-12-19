<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Activity, Coins, ShieldCheck, Users } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import WeeklyLineChart from '../../Components/Admin/WeeklyLineChart.vue';
import { pushToast } from '../../Composables/useToastBus';
import { formatDateTimeID, formatIDR } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

const props = defineProps({
    overview: {
        type: Object,
        required: true,
    },
    recentLogs: {
        type: Array,
        default: () => [],
    },
});

const complianceTarget = ref(80);
const targetInput = ref(80);

onMounted(() => {
    const saved = localStorage.getItem('ssju_v6_compliance_target');
    const parsed = saved ? parseInt(saved, 10) : 80;
    if (!Number.isNaN(parsed) && parsed >= 1 && parsed <= 100) {
        complianceTarget.value = parsed;
        targetInput.value = parsed;
    }
});

function saveTarget() {
    const val = parseInt(String(targetInput.value), 10);
    if (Number.isNaN(val) || val < 1 || val > 100) {
        pushToast('Target harus berupa angka 1-100.', 'error');
        return;
    }
    complianceTarget.value = val;
    localStorage.setItem('ssju_v6_compliance_target', String(val));
    pushToast('Target kepatuhan berhasil disimpan.', 'success');
}

const circleRadius = 70;
const circleCircumference = 2 * Math.PI * circleRadius;

const scorePct = computed(() => {
    const s = props.overview?.average_health_score;
    if (s === null || s === undefined) return 0;
    return Math.min(100, Math.max(0, Number(s)));
});

const dashOffset = computed(() => circleCircumference * (1 - scorePct.value / 100));

const complianceRate = computed(() => Number(props.overview?.compliance_rate ?? 0));
const meetsTarget = computed(() => complianceRate.value >= complianceTarget.value);

const totalComparison = computed(() => {
    const n = Number(props.overview?.importance_comparison?.Needs || 0);
    const w = Number(props.overview?.importance_comparison?.Wants || 0);
    return n + w;
});

const needsPct = computed(() => {
    if (totalComparison.value <= 0) return 0;
    return Math.round((Number(props.overview?.importance_comparison?.Needs || 0) / totalComparison.value) * 100);
});
</script>

<template>
    <Head title="Dashboard Admin" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Dashboard Ekosistem</h1>
                <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                    Pemantauan makro kesehatan finansial, tren 7 hari, kepatuhan anggaran, dan log sistem.
                </p>
            </div>
            <Link
                href="/admin/guide"
                class="px-4 py-2 rounded-2xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-black"
            >
                Panduan Admin
            </Link>
        </div>

        <!-- 4 KPI Cards -->
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Transaksi Hari Ini</span>
                    <Activity class="w-5 h-5 text-indigo-600" />
                </div>
                <p class="text-2xl font-black text-slate-800">{{ overview.today_trx_count }}</p>
                <p class="text-[11px] text-slate-400 font-semibold mt-1">Total keseluruhan: {{ overview.total_trx }}</p>
            </div>

            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Total Pengguna</span>
                    <Users class="w-5 h-5 text-emerald-600" />
                </div>
                <p class="text-2xl font-black text-slate-800">{{ overview.total_users }}</p>
            </div>

            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Saldo Ekosistem</span>
                    <Coins class="w-5 h-5 text-amber-500" />
                </div>
                <p class="text-2xl font-black text-slate-800">{{ formatIDR(overview.total_eco_balance) }}</p>
            </div>

            <div class="glass-card rounded-3xl p-5 shadow-sm">
                <div class="flex items-center justify-between text-slate-400 mb-2">
                    <span class="text-xs font-black uppercase tracking-wider">Skor Rata-Rata</span>
                    <ShieldCheck class="w-5 h-5 text-indigo-600" />
                </div>
                <p class="text-2xl font-black text-indigo-600">
                    {{ overview.average_health_score === null ? '—' : `${overview.average_health_score}/100` }}
                </p>
            </div>
        </section>

        <!-- Skor Ekosistem + Kepatuhan + Komparasi -->
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <!-- Lingkaran SVG Skor Ekosistem -->
            <div class="glass-card rounded-3xl p-6 shadow-sm flex flex-col items-center justify-center text-center">
                <p class="text-xs font-black uppercase tracking-widest text-slate-400 mb-4">Skor Kesehatan Ekosistem</p>
                <div class="relative w-40 h-40 flex items-center justify-center">
                    <svg class="w-40 h-40 -rotate-90" viewBox="0 0 160 160">
                        <circle
                            cx="80"
                            cy="80"
                            :r="circleRadius"
                            stroke="#e2e8f0"
                            stroke-width="12"
                            fill="transparent"
                        />
                        <circle
                            id="admin-health-circle"
                            cx="80"
                            cy="80"
                            :r="circleRadius"
                            class="text-indigo-600 transition-all duration-700"
                            stroke="currentColor"
                            stroke-width="12"
                            stroke-linecap="round"
                            fill="transparent"
                            :stroke-dasharray="circleCircumference"
                            :stroke-dashoffset="dashOffset"
                        />
                    </svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center">
                        <span class="text-3xl font-black text-slate-800">
                            {{ overview.average_health_score === null ? '—' : overview.average_health_score }}
                        </span>
                        <span class="text-[11px] text-slate-400 font-bold uppercase tracking-wider">Rerata User</span>
                    </div>
                </div>
            </div>

            <!-- Bar Kepatuhan & Komparasi Needs vs Wants -->
            <div class="lg:col-span-2 glass-card rounded-3xl p-6 shadow-sm space-y-6">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-black text-slate-800">Rasio Kepatuhan Anggaran</h3>
                            <p class="text-xs text-slate-500">
                                Persentase anggaran user aktif dengan pemakaian ≤ batas limit efektif.
                            </p>
                        </div>
                        <span
                            :class="meetsTarget ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                            class="px-3 py-1 rounded-full text-xs font-black border"
                        >
                            {{ complianceRate }}% (Target {{ complianceTarget }}%)
                        </span>
                    </div>

                    <div class="relative w-full h-3.5 bg-slate-100 rounded-full overflow-hidden">
                        <div
                            :class="meetsTarget ? 'bg-emerald-500' : 'bg-amber-500'"
                            class="h-full transition-all duration-500"
                            :style="{ width: `${Math.min(100, Math.max(0, complianceRate))}%` }"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <label for="admin-compliance-target-input" class="text-xs font-bold text-slate-500">
                            Target Lokal (%):
                        </label>
                        <input
                            id="admin-compliance-target-input"
                            v-model="targetInput"
                            type="number"
                            min="1"
                            max="100"
                            class="w-20 px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold"
                        />
                        <button
                            type="button"
                            class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-black"
                            @click="saveTarget"
                        >
                            Simpan Target
                        </button>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-4 space-y-2.5">
                    <div class="flex items-center justify-between text-xs font-black">
                        <span class="text-slate-700">Komparasi Kebutuhan vs Keinginan Global</span>
                        <span class="text-slate-500">{{ needsPct }}% Kebutuhan</span>
                    </div>
                    <div class="w-full h-3 bg-amber-400 rounded-full overflow-hidden flex">
                        <div
                            class="bg-emerald-500 h-full transition-all duration-500"
                            :style="{ width: `${needsPct}%` }"
                        />
                    </div>
                    <div class="flex justify-between text-xs font-bold">
                        <span class="text-emerald-700">Kebutuhan: {{ formatIDR(overview.importance_comparison?.Needs) }}</span>
                        <span class="text-amber-700">Keinginan: {{ formatIDR(overview.importance_comparison?.Wants) }}</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Grafik SVG Tren 7 Hari Admin -->
        <section class="glass-card rounded-3xl p-6 shadow-sm space-y-3">
            <div>
                <h2 class="text-base font-black text-slate-800">Tren Pengeluaran Ekosistem 7 Hari Terakhir</h2>
                <p class="text-xs text-slate-500">Agregasi pengeluaran harian seluruh pengguna dalam 7 hari terakhir.</p>
            </div>
            <WeeklyLineChart :weekly-trend="overview.weekly_trend" />
        </section>

        <!-- 5 Log Aktivitas Terbaru -->
        <section class="glass-card rounded-3xl shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-base font-black text-slate-800">5 Log Aktivitas Terbaru</h2>
                <Link href="/admin/logs" class="text-xs font-black text-indigo-600 hover:underline">
                    Semua Log →
                </Link>
            </div>

            <div v-if="recentLogs.length === 0" class="p-6 text-center text-xs text-slate-400 font-semibold">
                Belum ada log aktivitas sistem.
            </div>
            <div v-else class="divide-y divide-slate-100 text-xs">
                <div
                    v-for="log in recentLogs"
                    :key="log.id"
                    class="px-6 py-3.5 flex flex-wrap items-center justify-between gap-2"
                >
                    <div class="space-y-0.5">
                        <p class="font-bold text-slate-800">{{ log.action }}</p>
                        <p class="text-slate-400 font-semibold">{{ log.actor }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            :class="log.status === 'failed'
                                ? 'bg-rose-50 text-rose-600 border-rose-200'
                                : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
                            class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase border"
                        >
                            {{ log.status }}
                        </span>
                        <span class="text-slate-400 font-semibold">{{ formatDateTimeID(log.created_at) }}</span>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
