<script setup>
import { computed, ref } from 'vue';
import { Download, X } from 'lucide-vue-next';
import { pushToast } from '../../Composables/useToastBus';
import { formatDateID, formatIDR } from '../../Utils/formatters';

const props = defineProps({
    open: Boolean,
    ledgerEntries: {
        type: Array,
        default: () => [],
    },
    cumulative: {
        type: Object,
        default: () => ({ saldoAwal: 0, totalKredit: 0, saldoAkhir: 0 }),
    },
    startDate: {
        type: String,
        default: '',
    },
    endDate: {
        type: String,
        default: '',
    },
    userName: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close']);

const printAreaRef = ref(null);
const generating = ref(false);

const printedAtText = computed(() =>
    new Date().toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    })
);

async function downloadPdf() {
    if (!printAreaRef.value || generating.value) return;
    generating.value = true;
    pushToast('Sedang merangkum laporan PDF...', 'info');

    try {
        const { default: html2pdf } = await import('html2pdf.js');
        const options = {
            margin: 0.4,
            filename: 'SisaJejakUang_Buku_Besar.pdf',
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true },
            jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' },
        };
        await html2pdf().set(options).from(printAreaRef.value).save();
        pushToast('Laporan PDF Neraca Buku Besar berhasil diunduh!', 'success');
        emit('close');
    } catch {
        pushToast('Terjadi kesalahan saat mengunduh laporan.', 'error');
    } finally {
        generating.value = false;
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 bg-slate-900/65 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-lg font-black text-slate-800">Pratinjau Cetak PDF Neraca Buku Besar</h3>
                    <p class="text-xs text-slate-500">Format Letter · Siap diunduh tanpa koneksi eksternal.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="generating"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-black"
                        @click="downloadPdf"
                    >
                        <Download class="w-4 h-4" />
                        <span>{{ generating ? 'Membuat PDF...' : 'Unduh PDF' }}</span>
                    </button>
                    <button
                        type="button"
                        class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                        @click="emit('close')"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <div class="p-6 overflow-y-auto bg-slate-100">
                <div ref="printAreaRef" id="pdf-print-area" class="bg-white p-8 rounded-2xl shadow-sm space-y-6 text-slate-900">
                    <div class="border-b-2 border-slate-900 pb-4 flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 class="text-xl font-black tracking-tight uppercase">Laporan Neraca Buku Besar</h2>
                            <p class="text-xs text-slate-600 font-semibold mt-0.5">
                                SisaJejakUang · Pemilik: {{ userName }}
                            </p>
                        </div>
                        <div class="text-right text-[11px] text-slate-600 font-semibold">
                            <p>Periode: {{ formatDateID(startDate) }} s.d. {{ formatDateID(endDate) }}</p>
                            <p>Dicetak: {{ printedAtText }}</p>
                        </div>
                    </div>

                    <div v-for="entry in ledgerEntries" :key="entry.account.id" class="space-y-2">
                        <p class="font-bold text-xs uppercase text-slate-800">
                            {{ entry.account.nama_buku }}
                            <span class="font-normal normal-case text-slate-500">
                                (Saldo Saat Ini: {{ formatIDR(entry.account.saldo_saat_ini) }})
                            </span>
                        </p>

                        <table class="w-full border-collapse text-[11px]">
                            <thead>
                                <tr class="bg-slate-50">
                                    <th class="border border-slate-900 px-2 py-1.5 text-left">Tanggal</th>
                                    <th class="border border-slate-900 px-2 py-1.5 text-left">Keterangan</th>
                                    <th class="border border-slate-900 px-2 py-1.5 text-left">Kategori</th>
                                    <th class="border border-slate-900 px-2 py-1.5 text-left">Prioritas</th>
                                    <th class="border border-slate-900 px-2 py-1.5 text-right">Pengeluaran</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="entry.transactions.length === 0">
                                    <td colspan="5" class="border border-slate-900 px-2 py-3 text-center italic text-slate-500">
                                        Tidak ada transaksi dalam periode ini.
                                    </td>
                                </tr>
                                <tr v-for="t in entry.transactions" :key="t.id">
                                    <td class="border border-slate-900 px-2 py-1 whitespace-nowrap">{{ formatDateID(t.tanggal_transaksi) }}</td>
                                    <td class="border border-slate-900 px-2 py-1">{{ t.keterangan }}</td>
                                    <td class="border border-slate-900 px-2 py-1">{{ t.nama_kategori }}</td>
                                    <td class="border border-slate-900 px-2 py-1">{{ t.prioritas }}</td>
                                    <td class="border border-slate-900 px-2 py-1 text-right">-{{ formatIDR(t.nominal) }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="font-bold bg-slate-50/70">
                                    <td colspan="4" class="border border-slate-900 px-2 py-1">Saldo Awal</td>
                                    <td class="border border-slate-900 px-2 py-1 text-right">{{ formatIDR(entry.saldoAwal) }}</td>
                                </tr>
                                <tr class="font-bold">
                                    <td colspan="4" class="border border-slate-900 px-2 py-1">Total Pengeluaran</td>
                                    <td class="border border-slate-900 px-2 py-1 text-right">-{{ formatIDR(entry.totalKredit) }}</td>
                                </tr>
                                <tr class="font-bold bg-slate-50/70">
                                    <td colspan="4" class="border border-slate-900 px-2 py-1">Saldo Akhir</td>
                                    <td class="border border-slate-900 px-2 py-1 text-right">{{ formatIDR(entry.saldoAkhir) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="bg-indigo-950 text-white rounded-2xl p-5 space-y-3">
                        <div class="border-b border-indigo-800 pb-2">
                            <h4 class="font-extrabold text-xs uppercase tracking-wider">Ringkasan Neraca Kumulatif (Semua Buku)</h4>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                            <div>
                                <span class="block text-[11px] text-indigo-200 font-bold uppercase">Total Pemasukan (Saldo Awal)</span>
                                <span class="font-black text-sm text-indigo-100">{{ formatIDR(cumulative.saldoAwal) }}</span>
                            </div>
                            <div>
                                <span class="block text-[11px] text-indigo-200 font-bold uppercase">Total Pengeluaran</span>
                                <span class="font-black text-sm text-rose-300">-{{ formatIDR(cumulative.totalKredit) }}</span>
                            </div>
                            <div class="sm:text-right">
                                <span class="block text-[11px] text-indigo-200 font-bold uppercase">Total Saldo Akhir</span>
                                <span class="font-black text-base text-white">{{ formatIDR(cumulative.saldoAkhir) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
