<script setup>
import { Image as ImageIcon, X } from 'lucide-vue-next';
import { formatDateID, formatIDR } from '../../Utils/formatters';

defineProps({
    entry: {
        type: Object,
        default: null,
    },
    startDate: {
        type: String,
        default: '',
    },
    endDate: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close', 'view-receipt']);
</script>

<template>
    <div
        v-if="entry"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full overflow-hidden border border-slate-100 max-h-[85vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600">
                        Rincian Jurnal Buku Besar ({{ formatDateID(startDate) }} s.d. {{ formatDateID(endDate) }})
                    </p>
                    <h3 class="text-lg font-black text-slate-800">{{ entry.account.nama_buku }}</h3>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-6 overflow-y-auto space-y-4">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div class="p-3 rounded-2xl bg-slate-50 border border-slate-100">
                        <span class="block text-[10px] font-black uppercase text-slate-400">Saldo Awal</span>
                        <span class="font-black text-slate-800">{{ formatIDR(entry.saldoAwal) }}</span>
                    </div>
                    <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-100">
                        <span class="block text-[10px] font-black uppercase text-emerald-600">Total Pemasukan</span>
                        <span class="font-black text-emerald-700">+{{ formatIDR(entry.totalPemasukan || 0) }}</span>
                    </div>
                    <div class="p-3 rounded-2xl bg-rose-50 border border-rose-100">
                        <span class="block text-[10px] font-black uppercase text-rose-500">Total Kredit</span>
                        <span class="font-black text-rose-600">-{{ formatIDR(entry.totalKredit) }}</span>
                    </div>
                    <div class="p-3 rounded-2xl bg-indigo-50 border border-indigo-100">
                        <span class="block text-[10px] font-black uppercase text-indigo-500">Saldo Akhir</span>
                        <span class="font-black text-indigo-700">{{ formatIDR(entry.saldoAkhir) }}</span>
                    </div>
                </div>

                <div v-if="(entry.incomes || []).length > 0" class="border border-emerald-200 rounded-2xl overflow-hidden">
                    <div class="px-4 py-2 bg-emerald-50 text-[10px] font-black uppercase text-emerald-700">
                        Mutasi Pemasukan ({{ entry.incomes.length }})
                    </div>
                    <table class="w-full text-left text-xs">
                        <tbody class="divide-y divide-emerald-100">
                            <tr v-for="inc in entry.incomes" :key="'inc-' + inc.id">
                                <td class="px-4 py-2.5 text-slate-500 font-semibold whitespace-nowrap">{{ formatDateID(inc.tanggal_pemasukan) }}</td>
                                <td class="px-4 py-2.5 font-bold text-slate-800">
                                    {{ inc.keterangan }}
                                    <span v-if="inc.creator_name" class="text-[10px] text-slate-400 font-semibold ml-1">· {{ inc.creator_name }}</span>
                                </td>
                                <td class="px-4 py-2.5 text-right font-black text-emerald-600 whitespace-nowrap">+{{ formatIDR(inc.nominal) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="entry.transactions.length === 0" class="py-8 text-center text-xs text-slate-400 italic">
                    Tidak ada transaksi dalam rentang tanggal ini.
                </div>

                <div v-else class="border border-slate-200 rounded-2xl overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Keterangan</th>
                                <th class="px-4 py-3">Kategori</th>
                                <th class="px-4 py-3 text-right">Kredit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="t in entry.transactions" :key="t.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-slate-500 font-semibold whitespace-nowrap">
                                    {{ formatDateID(t.tanggal_transaksi) }}
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-800">
                                    <div class="flex items-center gap-1.5">
                                        <span>{{ t.keterangan }}</span>
                                        <span v-if="t.creator_name" class="text-[10px] text-slate-400 font-semibold">({{ t.creator_name }})</span>
                                        <button
                                            v-if="t.bukti_pengeluaran"
                                            type="button"
                                            title="Lihat Struk"
                                            class="text-indigo-600 hover:text-indigo-800"
                                            @click="emit('view-receipt', t)"
                                        >
                                            <ImageIcon class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                        {{ t.nama_kategori }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-black text-rose-600 whitespace-nowrap">
                                    -{{ formatIDR(t.nominal) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
