<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { BookOpen, Eye, FileText } from 'lucide-vue-next';
import LedgerDetailModal from './LedgerDetailModal.vue';
import LedgerPdfPreviewModal from './LedgerPdfPreviewModal.vue';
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
});

const emit = defineEmits(['view-receipt']);

const page = usePage();
const todayStr = todayJakartaYmd();
const ledgerStart = ref(`${todayStr.slice(0, 7)}-01`);
const ledgerEnd = ref(todayStr);

const selectedEntry = ref(null);
const pdfModalOpen = ref(false);

const ledgerEntries = computed(() => {
    const startVal = ledgerStart.value || `${todayStr.slice(0, 7)}-01`;
    const endVal = ledgerEnd.value || todayStr;

    return (props.accounts || []).map((acc) => {
        const beforeSum = (props.transactions || [])
            .filter((t) => Number(t.buku_tabungan_id) === Number(acc.id) && String(t.tanggal_transaksi) < startVal)
            .reduce((s, t) => s + Number(t.nominal || 0), 0);

        const saldoAwal = Number(acc.saldo_awal || 0) - beforeSum;

        const trxsDuring = (props.transactions || []).filter((t) => {
            const d = String(t.tanggal_transaksi);
            return Number(t.buku_tabungan_id) === Number(acc.id) && d >= startVal && d <= endVal;
        });

        const totalKredit = trxsDuring.reduce((s, t) => s + Number(t.nominal || 0), 0);
        const saldoAkhir = saldoAwal - totalKredit;

        return {
            account: acc,
            saldoAwal,
            totalKredit,
            saldoAkhir,
            transactions: trxsDuring,
        };
    });
});

const cumulative = computed(() =>
    ledgerEntries.value.reduce(
        (acc, e) => ({
            saldoAwal: acc.saldoAwal + e.saldoAwal,
            totalKredit: acc.totalKredit + e.totalKredit,
            saldoAkhir: acc.saldoAkhir + e.saldoAkhir,
        }),
        { saldoAwal: 0, totalKredit: 0, saldoAkhir: 0 }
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
                    Audit mutasi saldo awal, kredit pengeluaran, dan saldo akhir per buku tabungan.
                </p>
            </div>

            <button
                type="button"
                :disabled="accounts.length === 0"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-black"
                @click="pdfModalOpen = true"
            >
                <FileText class="w-4 h-4" />
                <span>Cetak PDF</span>
            </button>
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
                        Awal: {{ formatIDR(entry.saldoAwal) }} · Kredit: <span class="text-rose-600">-{{ formatIDR(entry.totalKredit) }}</span>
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

        <LedgerPdfPreviewModal
            :open="pdfModalOpen"
            :ledger-entries="ledgerEntries"
            :cumulative="cumulative"
            :start-date="ledgerStart"
            :end-date="ledgerEnd"
            :user-name="page.props.auth?.user?.name || ''"
            @close="pdfModalOpen = false"
        />
    </section>
</template>
