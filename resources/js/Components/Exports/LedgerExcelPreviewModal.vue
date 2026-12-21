<script setup>
import { computed, ref, watch } from 'vue';
import { Download, FileSpreadsheet, FileText, X } from 'lucide-vue-next';
import { formatDateID, formatIDR } from '../../Utils/formatters';

const props = defineProps({
    open: Boolean,
    startDate: {
        type: String,
        default: '',
    },
    endDate: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close']);

const loading = ref(false);
const loadError = ref('');
const report = ref(null);

const excelUrl = computed(() => {
    const qs = new URLSearchParams({
        start_date: props.startDate || '',
        end_date: props.endDate || '',
    });
    return `/transactions/export-excel?${qs.toString()}`;
});

const csvUrl = computed(() => {
    const qs = new URLSearchParams({
        start_date: props.startDate || '',
        end_date: props.endDate || '',
    });
    return `/transactions/export-csv?${qs.toString()}`;
});

async function loadPreview() {
    if (!props.open || !props.startDate || !props.endDate) return;
    loading.value = true;
    loadError.value = '';
    try {
        const qs = new URLSearchParams({
            start_date: props.startDate,
            end_date: props.endDate,
        });
        const res = await fetch(`/transactions/ledger-preview?${qs.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
            throw new Error(json.message || 'Gagal memuat pratinjau laporan Excel.');
        }
        report.value = json.data;
    } catch (e) {
        loadError.value = e.message || 'Gagal memuat data laporan.';
    } finally {
        loading.value = false;
    }
}

watch(
    () => [props.open, props.startDate, props.endDate],
    ([isOpen]) => {
        if (isOpen) {
            loadPreview();
        }
    }
);
</script>

<template>
    <div
        v-if="open"
        id="modal-excel-preview"
        class="fixed inset-0 z-[70] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-6"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-5xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-200">
            <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-emerald-700 flex items-center gap-1.5">
                        <FileSpreadsheet class="w-4 h-4" />
                        <span>Pratinjau Laporan Keuangan Detail (Excel & CSV)</span>
                    </p>
                    <h3 class="text-base font-black text-slate-800">
                        Periode {{ formatDateID(startDate) }} s.d. {{ formatDateID(endDate) }}
                    </h3>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        :href="excelUrl"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black"
                    >
                        <Download class="w-4 h-4" />
                        <span>Unduh Excel (.xlsx)</span>
                    </a>
                    <a
                        :href="csvUrl"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black"
                    >
                        <FileText class="w-4 h-4" />
                        <span>Unduh CSV</span>
                    </a>
                    <button
                        type="button"
                        class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/70"
                        @click="emit('close')"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <div class="p-6 overflow-y-auto space-y-6 chat-scroll">
                <div v-if="loading" class="py-12 text-center text-xs font-bold text-slate-500">
                    Memuat rincian mutasi pemasukan & pengeluaran per buku tabungan...
                </div>

                <div v-else-if="loadError" class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700">
                    {{ loadError }}
                </div>

                <template v-else-if="report">
                    <!-- Grand Summary -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                            <span class="block text-[10px] font-black uppercase text-slate-400">Saldo Awal Total</span>
                            <span class="font-black text-slate-800">{{ formatIDR(report.grand_total?.saldo_awal || 0) }}</span>
                        </div>
                        <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200">
                            <span class="block text-[10px] font-black uppercase text-emerald-700">Total Pemasukan</span>
                            <span class="font-black text-emerald-700">+{{ formatIDR(report.grand_total?.total_pemasukan || 0) }}</span>
                        </div>
                        <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200">
                            <span class="block text-[10px] font-black uppercase text-rose-600">Total Pengeluaran</span>
                            <span class="font-black text-rose-700">-{{ formatIDR(report.grand_total?.total_pengeluaran || 0) }}</span>
                        </div>
                        <div class="p-3.5 rounded-2xl bg-indigo-50 border border-indigo-200">
                            <span class="block text-[10px] font-black uppercase text-indigo-600">Saldo Akhir Total</span>
                            <span class="font-black text-indigo-700">{{ formatIDR(report.grand_total?.saldo_akhir || 0) }}</span>
                        </div>
                    </div>

                    <!-- Tabel Terpecah per Buku Tabungan -->
                    <div
                        v-for="book in report.books || []"
                        :key="book.buku_tabungan_id"
                        class="border border-slate-200 rounded-2xl overflow-hidden"
                    >
                        <div class="px-4 py-3 bg-indigo-50 border-b border-indigo-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div>
                                <h4 class="font-black text-indigo-950 text-sm">{{ book.nama_buku }}</h4>
                                <p class="text-[11px] text-indigo-700 font-semibold">
                                    Peran: {{ String(book.access_role || 'owner').toUpperCase() }}
                                    · Awal {{ formatIDR(book.saldo_awal || 0) }}
                                    · Pemasukan +{{ formatIDR(book.total_pemasukan || 0) }}
                                    · Pengeluaran -{{ formatIDR(book.total_pengeluaran || 0) }}
                                </p>
                            </div>
                            <span class="font-black text-indigo-800">Akhir: {{ formatIDR(book.saldo_akhir || 0) }}</span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-[11px]">
                                <thead class="bg-slate-100 text-[10px] font-black uppercase text-slate-600">
                                    <tr>
                                        <th class="px-3 py-2">Tgl Pemasukan</th>
                                        <th class="px-3 py-2 text-right">Nominal Pemasukan</th>
                                        <th class="px-3 py-2">Tgl Pengeluaran</th>
                                        <th class="px-3 py-2">Keterangan</th>
                                        <th class="px-3 py-2">Kategori</th>
                                        <th class="px-3 py-2">Prioritas</th>
                                        <th class="px-3 py-2">Anggaran</th>
                                        <th class="px-3 py-2 text-right">Nominal Pengeluaran</th>
                                        <th class="px-3 py-2">Dicatat Oleh</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-if="!book.rows || book.rows.length === 0">
                                        <td class="px-3 py-2.5 text-slate-400">-</td>
                                        <td class="px-3 py-2.5 text-right font-bold text-slate-500">{{ formatIDR(0) }}</td>
                                        <td class="px-3 py-2.5 text-slate-400">-</td>
                                        <td class="px-3 py-2.5 italic text-slate-400">Tidak ada mutasi pada periode ini</td>
                                        <td class="px-3 py-2.5 text-slate-400">-</td>
                                        <td class="px-3 py-2.5 text-slate-400">-</td>
                                        <td class="px-3 py-2.5 text-slate-400">-</td>
                                        <td class="px-3 py-2.5 text-right font-bold text-slate-500">{{ formatIDR(0) }}</td>
                                        <td class="px-3 py-2.5 text-slate-400">-</td>
                                    </tr>
                                    <tr v-for="(r, idx) in book.rows" :key="idx" class="hover:bg-slate-50">
                                        <td class="px-3 py-2 whitespace-nowrap text-slate-600">{{ r.tanggal_pemasukan || '-' }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-emerald-700 whitespace-nowrap">
                                            {{ formatIDR(r.nominal_pemasukan ?? 0) }}
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-slate-600">{{ r.tanggal_pengeluaran || '-' }}</td>
                                        <td class="px-3 py-2 font-bold text-slate-800">{{ r.keterangan }}</td>
                                        <td class="px-3 py-2">{{ r.kategori }}</td>
                                        <td class="px-3 py-2">{{ r.prioritas }}</td>
                                        <td class="px-3 py-2">{{ r.anggaran }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-rose-600 whitespace-nowrap">
                                            {{ formatIDR(r.nominal_pengeluaran ?? 0) }}
                                        </td>
                                        <td class="px-3 py-2 text-slate-600">{{ r.dicatat_oleh || '-' }}</td>
                                    </tr>
                                </tbody>
                                <tfoot class="bg-slate-50 font-black border-t border-slate-200">
                                    <tr>
                                        <td class="px-3 py-2">Subtotal Buku</td>
                                        <td class="px-3 py-2 text-right text-emerald-700">{{ formatIDR(book.total_pemasukan || 0) }}</td>
                                        <td colspan="5" class="px-3 py-2 text-slate-500">
                                            Per Bulan: {{ (book.monthly_totals || []).map((m) => `${m.bulan} (+${formatIDR(m.total_pemasukan)} / -${formatIDR(m.total_pengeluaran)})`).join(' · ') || 'Rp 0' }}
                                        </td>
                                        <td class="px-3 py-2 text-right text-rose-600">{{ formatIDR(book.total_pengeluaran || 0) }}</td>
                                        <td class="px-3 py-2 text-slate-500">
                                            Thn: {{ (book.yearly_totals || []).map((y) => y.tahun).join(', ') || '-' }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Rekap Bulanan & Tahunan Gabungan -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="border border-slate-200 rounded-2xl overflow-hidden">
                            <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-black text-slate-700">
                                Rekapitulasi Gabungan Per Bulan
                            </div>
                            <table class="w-full text-xs">
                                <thead class="bg-slate-100 text-[10px] font-black uppercase text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Bulan</th>
                                        <th class="px-3 py-2 text-right">Pemasukan</th>
                                        <th class="px-3 py-2 text-right">Pengeluaran</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-if="!report.monthly_totals || report.monthly_totals.length === 0">
                                        <td class="px-3 py-2 text-slate-400">-</td>
                                        <td class="px-3 py-2 text-right">{{ formatIDR(0) }}</td>
                                        <td class="px-3 py-2 text-right">{{ formatIDR(0) }}</td>
                                    </tr>
                                    <tr v-for="m in report.monthly_totals" :key="m.bulan">
                                        <td class="px-3 py-2 font-bold">{{ m.bulan }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-emerald-700">{{ formatIDR(m.total_pemasukan ?? 0) }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-rose-600">{{ formatIDR(m.total_pengeluaran ?? 0) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="border border-slate-200 rounded-2xl overflow-hidden">
                            <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-black text-slate-700">
                                Rekapitulasi Gabungan Per Tahun
                            </div>
                            <table class="w-full text-xs">
                                <thead class="bg-slate-100 text-[10px] font-black uppercase text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Tahun</th>
                                        <th class="px-3 py-2 text-right">Pemasukan</th>
                                        <th class="px-3 py-2 text-right">Pengeluaran</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-if="!report.yearly_totals || report.yearly_totals.length === 0">
                                        <td class="px-3 py-2 text-slate-400">-</td>
                                        <td class="px-3 py-2 text-right">{{ formatIDR(0) }}</td>
                                        <td class="px-3 py-2 text-right">{{ formatIDR(0) }}</td>
                                    </tr>
                                    <tr v-for="y in report.yearly_totals" :key="y.tahun">
                                        <td class="px-3 py-2 font-bold">{{ y.tahun }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-emerald-700">{{ formatIDR(y.total_pemasukan ?? 0) }}</td>
                                        <td class="px-3 py-2 text-right font-bold text-rose-600">{{ formatIDR(y.total_pengeluaran ?? 0) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>
