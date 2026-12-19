<script setup>
import { computed } from 'vue';
import { Lock, X } from 'lucide-vue-next';
import { getMonthNameID } from '../../Utils/formatters';

const props = defineProps({
    open: Boolean,
    periode: {
        type: String,
        default: '',
    },
    skorBulan: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);

const statusClass = computed(() => {
    const st = props.skorBulan?.status;
    if (st === 'Sehat') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (st === 'Waspada') return 'bg-amber-50 text-amber-700 border-amber-200';
    if (st === 'Kritis') return 'bg-rose-50 text-rose-700 border-rose-200';
    return 'bg-slate-100 text-slate-600 border-slate-200';
});

const indicatorDefs = [
    { key: 'saldo', label: 'Ketahanan Saldo (35%)' },
    { key: 'anggaran', label: 'Kepatuhan Anggaran (40%)' },
    { key: 'komposisi', label: 'Komposisi 30 Hari (25%)' },
];

const indicators = computed(() => props.skorBulan?.rincian?.indicators || {});
const penalties = computed(() => (props.skorBulan?.rincian?.penyebab_turun || []).slice(0, 3));
</script>

<template>
    <div
        v-if="open && skorBulan && skorBulan.tersedia"
        id="modal-snapshot-summary"
        class="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black text-indigo-600 uppercase tracking-wider">
                        Snapshot Skor Bulan Lampau
                    </p>
                    <h3 class="text-lg font-black text-slate-800">{{ getMonthNameID(periode) }}</h3>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-6 space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="text-5xl font-black text-slate-800 leading-none">
                            {{ skorBulan.skor ?? '—' }}
                        </span>
                        <span :class="statusClass" class="px-3 py-1 rounded-full text-xs font-black uppercase border">
                            {{ skorBulan.status }}
                        </span>
                    </div>
                    <span
                        v-if="skorBulan.keyakinan"
                        class="px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold"
                    >
                        Keyakinan {{ skorBulan.keyakinan }}
                    </span>
                </div>

                <div class="space-y-2.5">
                    <div v-for="def in indicatorDefs" :key="def.key" class="space-y-1">
                        <div class="flex justify-between text-xs font-bold">
                            <span class="text-slate-700">{{ def.label }}</span>
                            <span v-if="indicators[def.key]?.available" class="text-indigo-700">
                                {{ Math.round(indicators[def.key].score) }}/100
                            </span>
                            <span v-else class="text-slate-400 italic">Tanpa data</span>
                        </div>
                        <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                            <div
                                v-if="indicators[def.key]?.available"
                                class="h-full bg-indigo-600"
                                :style="{ width: `${Math.min(100, Math.max(0, Math.round(indicators[def.key].score)))}%` }"
                            />
                        </div>
                    </div>
                </div>

                <div v-if="penalties.length > 0" class="rounded-2xl bg-rose-50/70 border border-rose-100 p-3.5 space-y-1.5">
                    <p class="text-[11px] font-black uppercase tracking-wider text-rose-700">Penyebab Skor Turun</p>
                    <ul class="space-y-1 text-xs text-slate-700">
                        <li v-for="(p, idx) in penalties" :key="idx" class="flex justify-between gap-2">
                            <span>{{ p.sumber }} ({{ p.jenis }})</span>
                            <span class="font-black text-rose-600">-{{ p.poin_hilang }} poin</span>
                        </li>
                    </ul>
                </div>

                <div class="flex items-start gap-2 rounded-2xl bg-slate-50 border border-slate-200 p-3 text-[11px] font-semibold text-slate-600">
                    <Lock class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
                    <span>
                        Snapshot ini dibekukan pada akhir bulan tersebut dan tidak berubah oleh pencatatan transaksi backdate.
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
