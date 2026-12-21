<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Award, BookOpen, Download, Eye, FileSpreadsheet, FileText, ChevronDown } from 'lucide-vue-next';
import LedgerDetailModal from './LedgerDetailModal.vue';
import LedgerExcelPreviewModal from '../Exports/LedgerExcelPreviewModal.vue';
import MoneyTrailRecapModal from '../Exports/MoneyTrailRecapModal.vue';
import { formatIDR, todayJakartaYmd } from '../../Utils/formatters';

const props = defineProps({
    accounts: {
        type: Array,
        default: () => [],
    },
    transactions: {
        type: Array,
        default: () => [],
    },
    incomes: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['view-receipt']);

const page = usePage();
const todayStr = todayJakartaYmd();
const ledgerStart = ref(`${todayStr.slice(0, 7)}-01`);
const ledgerEnd = ref(todayStr);

const selectedEntry = ref(null);
const excelModalOpen = ref(false);
const recapModalOpen = ref(false);
const exportMenuOpen = ref(false);

const excelExportUrl = computed(() => {
    const qs = new URLSearchParams({
        start_date: ledgerStart.value || `${todayStr.slice(0, 7)}-01`,
        end_date: ledgerEnd.value || todayStr,
    });
    return `/transactions/export-excel?${qs.toString()}`;
});

const csvExportUrl = computed(() => {
    const qs = new URLSearchParams({
        start_date: ledgerStart.value || `${todayStr.slice(0, 7)}-01`,
        end_date: ledgerEnd.value || todayStr,
    });
    return `/transactions/export-csv?${qs.toString()}`;
});

const ledgerEntries = computed(() => {
    const startVal = ledgerStart.value || `${todayStr.slice(0, 7)}-01`;
    const endVal = ledgerEnd.value || todayStr;

    return (props.accounts || []).map((acc) => {
        const expBeforeSum = (props.transactions || [])
            .filter((t) => Number(t.buku_tabungan_id) === Number(acc.id) && String(t.tanggal_transaksi) < startVal)
            .reduce((s, t) => s + Number(t.nominal || 0), 0);

        const incBeforeSum = (props.incomes || [])
            .filter((inc) => Number(inc.buku_tabungan_id) === Number(acc.id) && String(inc.tanggal_pemasukan) < startVal)
            .reduce((s, inc) => s + Number(inc.nominal || 0), 0);

        const saldoAwal = Number(acc.saldo_awal || 0) + incBeforeSum - expBeforeSum;

        const incDuring = (props.incomes || []).filter((inc) => {
            const d = String(inc.tanggal_pemasukan);
            return Number(inc.buku_tabungan_id) === Number(acc.id) && d >= startVal && d <= endVal;
        });
        const totalPemasukan = incDuring.reduce((s, inc) => s + Number(inc.nominal || 0), 0);

        const trxsDuring = (props.transactions || []).filter((t) => {
            const d = String(t.tanggal_transaksi);
            return Number(t.buku_tabungan_id) === Number(acc.id) && d >= startVal && d <= endVal;
        });

        const totalKredit = trxsDuring.reduce((s, t) => s + Number(t.nominal || 0), 0);
        const saldoAkhir = saldoAwal + totalPemasukan - totalKredit;

        return {
            account: acc,
            saldoAwal,
            totalPemasukan,
            totalKredit,
            saldoAkhir,
            transactions: trxsDuring,
            incomes: incDuring,
        };
    });
});

const cumulative = computed(() =>
    ledgerEntries.value.reduce(
        (acc, e) => ({
            saldoAwal: acc.saldoAwal + e.saldoAwal,
            totalPemasukan: acc.totalPemasukan + e.totalPemasukan,
            totalKredit: acc.totalKredit + e.totalKredit,
            saldoAkhir: acc.saldoAkhir + e.saldoAkhir,
        }),
        { saldoAwal: 0, totalPemasukan: 0, totalKredit: 0, saldoAkhir: 0 }
    )
);
</script>

<template>
    <section class="glass-card rounded-3xl p-6 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-black text-slate-800 flex items-center gap-2">
                    <BookOpen class="w-4 h-4 text-indigo-600" />
                    <span>Neraca Buku Besar</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Audit saldo awal, pemasukan, pengeluaran, dan saldo akhir per buku tabungan.
                </p>
            </div>

            <div class="relative">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black"
                    @click="exportMenuOpen = !exportMenuOpen"
                >
                    <Download class="w-4 h-4" />
                    <span>Ekspor</span>
                    <ChevronDown class="w-3.5 h-3.5" />
                </button>

                <div
                    v-if="exportMenuOpen"
                    class="absolute right-0 mt-2 w-64 bg-white rounded-2xl shadow-xl border border-slate-200 py-1.5 z-30"
                >
                    <a
                        :href="excelExportUrl"
                        class="w-full text-left px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-emerald-50 flex items-center gap-2.5"
                        @click="exportMenuOpen = false"
                    >
                        <FileSpreadsheet class="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>Unduh Excel Detail (.xlsx)</span>
                    </a>
                    <a
                        :href="csvExportUrl"
                        class="w-full text-left px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-indigo-50 flex items-center gap-2.5"
                        @click="exportMenuOpen = false"
                    >
                        <Download class="w-4 h-4 text-indigo-600 shrink-0" />
                        <span>Ekspor Data CSV</span>
                    </a>
                    <button
                        type="button"
                        class="w-full text-left px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-indigo-50 flex items-center gap-2.5"
                        @click="exportMenuOpen = false; recapModalOpen = true"
                    >
                        <Award class="w-4 h-4 text-fuchsia-600 shrink-0" />
                        <span>Rekapan Nilai (Your Money Trail)</span>
                    </button>
                    <button
                        type="button"
                        :disabled="accounts.length === 0"
                        class="w-full text-left px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-emerald-50 disabled:opacity-40 flex items-center gap-2.5 border-t border-slate-100 mt-1 pt-2.5"
                        @click="exportMenuOpen = false; excelModalOpen = true"
                    >
                        <FileText class="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>Pratinjau Laporan Excel</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-[11px] font-black uppercase tracking-wider text-slate-400 mb-1">
                    Dari Tanggal
                </label>
                <input
                    v-model="ledgerStart"
                    type="date"
                    :max="ledgerEnd"
                    class="w-full px-3.5 py-2 rounded-2xl border border-slate-200 text-xs font-bold"
                />
            </div>
            <div>
                <label class="block text-[11px] font-black uppercase tracking-wider text-slate-400 mb-1">
                    Sampai Tanggal
                </label>
                <input
                    v-model="ledgerEnd"
                    type="date"
                    :min="ledgerStart"
                    :max="todayStr"
                    class="w-full px-3.5 py-2 rounded-2xl border border-slate-200 text-xs font-bold"
                />
            </div>
        </div>

        <div v-if="ledgerEntries.length === 0" class="text-xs text-slate-400 italic py-4 text-center">
            Belum ada buku tabungan untuk dihitung dalam neraca.
        </div>

        <div v-else class="space-y-2.5 max-h-60 overflow-y-auto chat-scroll pr-1">
            <div
                v-for="entry in ledgerEntries"
                :key="entry.account.id"
                class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-wrap items-center justify-between gap-2"
            >
                <div>
                    <p class="text-xs font-black text-slate-800">{{ entry.account.nama_buku }}</p>
                    <p class="text-[11px] text-slate-500 font-semibold">
                        Awal: {{ formatIDR(entry.saldoAwal) }} · Pemasukan: <span class="text-emerald-700">+{{ formatIDR(entry.totalPemasukan) }}</span> · Kredit: <span class="text-rose-600">-{{ formatIDR(entry.totalKredit) }}</span>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs font-black text-indigo-700">{{ formatIDR(entry.saldoAkhir) }}</span>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-indigo-50 text-xs font-bold text-slate-700"
                        @click="selectedEntry = entry"
                    >
                        <Eye class="w-3.5 h-3.5 text-indigo-600" />
                        <span>Rincian</span>
                    </button>
                </div>
            </div>
        </div>

        <div v-if="ledgerEntries.length > 0" class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-bold text-slate-500">Total Saldo Akhir (Semua Buku):</span>
            <span class="font-black text-sm text-indigo-700">{{ formatIDR(cumulative.saldoAkhir) }}</span>
        </div>

        <LedgerDetailModal
            :entry="selectedEntry"
            :start-date="ledgerStart"
            :end-date="ledgerEnd"
            @close="selectedEntry = null"
            @view-receipt="(t) => emit('view-receipt', t)"
        />

        <LedgerExcelPreviewModal
            :open="excelModalOpen"
            :start-date="ledgerStart"
            :end-date="ledgerEnd"
            @close="excelModalOpen = false"
        />

        <MoneyTrailRecapModal
            :open="recapModalOpen"
            :user-name="page.props.auth?.user?.name || ''"
            @close="recapModalOpen = false"
        />
    </section>
</template>
