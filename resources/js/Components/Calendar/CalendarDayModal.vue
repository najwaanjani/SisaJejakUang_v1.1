<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { AlertTriangle, Image as ImageIcon, Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import { formatIDR } from '../../Utils/formatters';

const props = defineProps({
    day: {
        type: String,
        default: null,
    },
    calendar: {
        type: Object,
        default: () => ({}),
    },
    accounts: {
        type: Array,
        default: () => [],
    },
});

function canEditTrx(t) {
    if (!props.accounts || props.accounts.length === 0) return true;
    const acc = props.accounts.find((a) => Number(a.id) === Number(t.buku_tabungan_id));
    return !acc || acc.access_role !== 'viewer';
}

const emit = defineEmits(['close', 'add-for-day', 'edit-trx', 'view-receipt']);

const dayTransactions = computed(() => {
    if (!props.day) return [];
    return (props.calendar?.transaksi || []).filter((t) => t.tanggal === props.day);
});

const dayTotal = computed(() =>
    dayTransactions.value.reduce((sum, t) => sum + Number(t.nominal || 0), 0)
);

const fullDateTitle = computed(() => {
    if (!props.day) return '';
    const dObj = new Date(`${props.day}T00:00:00`);
    return dObj.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
});

function deleteTransaction(t) {
    if (!confirm(`Hapus transaksi "${t.keterangan}" sebesar ${formatIDR(t.nominal)}?`)) return;
    router.delete(`/transactions/${t.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <div
        v-if="day"
        id="modal-calendar-day"
        class="fixed inset-0 z-[60] flex items-end md:items-center justify-center p-0 md:p-4 bg-slate-900/60 backdrop-blur-sm"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-t-[2rem] md:rounded-[2rem] w-full max-w-lg max-h-[70vh] md:max-h-[85vh] flex flex-col overflow-hidden shadow-2xl border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-3 bg-white">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600">Rincian Pengeluaran Harian</p>
                    <h3 class="text-base sm:text-lg font-black text-slate-800">{{ fullDateTitle }}</h3>
                    <p class="text-xs font-bold text-slate-500 mt-0.5">
                        Total hari ini: <span class="text-rose-600 font-black">{{ formatIDR(dayTotal) }}</span>
                        ({{ dayTransactions.length }} transaksi)
                    </p>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 shrink-0"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-3 chat-scroll">
                <div
                    v-if="calendar.bulan_lampau"
                    id="cal-day-past-note"
                    class="flex items-start gap-2 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-2xl px-3.5 py-2.5"
                >
                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <span>Perubahan pada bulan yang sudah lewat tidak mengubah skor dan limit bulan tersebut.</span>
                </div>

                <div
                    v-if="dayTransactions.length === 0"
                    class="py-8 text-center text-xs text-slate-400 italic bg-slate-50 rounded-2xl border border-slate-100"
                >
                    Belum ada transaksi tercatat pada tanggal ini.
                </div>

                <div
                    v-for="t in dayTransactions"
                    :key="t.id"
                    class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-black text-sm text-slate-800 break-words">{{ t.keterangan }}</p>
                            <p class="text-[11px] text-slate-500 font-semibold mt-0.5">
                                {{ t.buku }} · {{ t.anggaran }} ({{ t.tingkat }})
                                <template v-if="t.creator_name"> · Oleh {{ t.creator_name }}</template>
                            </p>
                        </div>
                        <span class="font-black text-sm text-rose-600 whitespace-nowrap">
                            -{{ formatIDR(t.nominal) }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-slate-200/70">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                {{ t.kategori }}
                            </span>
                            <span
                                :class="t.prioritas === 'Kebutuhan'
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-amber-50 text-amber-700'"
                                class="px-2 py-0.5 rounded-lg text-[10px] font-bold"
                            >
                                {{ t.prioritas }}
                            </span>
                        </div>

                        <div class="flex items-center gap-1">
                            <button
                                v-if="t.ada_struk"
                                type="button"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-indigo-50 text-indigo-600 text-[11px] font-bold"
                                @click="emit('view-receipt', t)"
                            >
                                <ImageIcon class="w-3.5 h-3.5" />
                                <span>Struk</span>
                            </button>
                            <button
                                v-if="canEditTrx(t)"
                                type="button"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-bold"
                                @click="emit('edit-trx', t)"
                            >
                                <Pencil class="w-3.5 h-3.5" />
                                <span>Edit</span>
                            </button>
                            <button
                                v-if="canEditTrx(t)"
                                type="button"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-[11px] font-bold"
                                @click="deleteTransaction(t)"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="p-4 border-t border-slate-100 bg-white">
                <button
                    type="button"
                    class="w-full py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black flex items-center justify-center gap-2 shadow-sm"
                    @click="emit('add-for-day', day)"
                >
                    <Plus class="w-4 h-4" />
                    <span>Tambah Pengeluaran Tanggal Ini</span>
                </button>
            </div>
        </div>
    </div>
</template>
