<script setup>
import { X } from 'lucide-vue-next';
import { formatDateID, formatIDR } from '../Utils/formatters';

defineProps({
    transaction: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);
</script>

<template>
    <div
        v-if="transaction"
        class="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-100">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-indigo-600">Bukti Struk Transaksi</p>
                    <h3 class="text-base font-black text-slate-800">{{ transaction.keterangan }}</h3>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div class="bg-slate-50 rounded-2xl p-3 flex items-center justify-center max-h-[60vh] overflow-auto border border-slate-200">
                    <img
                        :src="`/transactions/${transaction.id}/receipt`"
                        :alt="`Struk ${transaction.keterangan}`"
                        class="max-w-full max-h-[54vh] object-contain rounded-xl"
                    />
                </div>
                <div class="flex items-center justify-between text-xs text-slate-500 font-semibold">
                    <span>{{ formatDateID(transaction.tanggal_transaksi || transaction.tanggal) }}</span>
                    <span class="font-black text-rose-600 text-sm">-{{ formatIDR(transaction.nominal) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
