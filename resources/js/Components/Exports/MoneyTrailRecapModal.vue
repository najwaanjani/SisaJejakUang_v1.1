<script setup>
import { ref, watch } from 'vue';
import { Award, Download, Image as ImageIcon, Sparkles, X } from 'lucide-vue-next';
import { pushToast } from '../../Composables/useToastBus';

const props = defineProps({
    open: Boolean,
    userName: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close']);

const selectedYear = ref(new Date().getFullYear());
const loading = ref(false);
const exporting = ref(false);
const recap = ref(null);
const cardRef = ref(null);

async function fetchRecap() {
    loading.value = true;
    try {
        const res = await window.axios.get('/transactions/score-recap', {
            params: { year: selectedYear.value },
        });
        recap.value = res.data?.data || null;
    } catch {
        pushToast('Gagal memuat rekapan nilai bulanan.', 'error');
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            fetchRecap();
        }
    }
);

function monthCardStyle(m) {
    if (m.score === null) {
        return {
            box: 'bg-slate-50 border-slate-200 border-dashed text-slate-500',
            badge: 'bg-slate-200/70 text-slate-600',
            score: 'text-slate-400 text-xs font-extrabold',
        };
    }
    if (m.status === 'Sehat') {
        return {
            box: 'bg-gradient-to-br from-emerald-50 to-teal-50 border-emerald-200 text-emerald-900',
            badge: 'bg-emerald-500 text-white',
            score: 'text-emerald-600 text-3xl font-black',
        };
    }
    if (m.status === 'Waspada') {
        return {
            box: 'bg-gradient-to-br from-amber-50 to-orange-50 border-amber-200 text-amber-900',
            badge: 'bg-amber-500 text-white',
            score: 'text-amber-600 text-3xl font-black',
        };
    }
    return {
        box: 'bg-gradient-to-br from-rose-50 to-pink-50 border-rose-200 text-rose-900',
        badge: 'bg-rose-500 text-white',
        score: 'text-rose-600 text-3xl font-black',
    };
}

async function downloadAsPdf() {
    if (!cardRef.value || exporting.value) return;
    exporting.value = true;
    pushToast('Menyiapkan PDF Your Money Trail...', 'info');
    try {
        const { default: html2pdf } = await import('html2pdf.js');
        await html2pdf()
            .set({
                margin: 0.3,
                filename: `Your_Money_Trail_${selectedYear.value}.pdf`,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' },
            })
            .from(cardRef.value)
            .save();
        pushToast('Kartu Your Money Trail (PDF) berhasil diunduh!', 'success');
    } catch {
        pushToast('Gagal mengekspor PDF Your Money Trail.', 'error');
    } finally {
        exporting.value = false;
    }
}

async function downloadAsPng() {
    if (!cardRef.value || exporting.value) return;
    exporting.value = true;
    pushToast('Menyiapkan gambar PNG Your Money Trail...', 'info');
    try {
        const { default: html2pdf } = await import('html2pdf.js');
        const canvas = await html2pdf()
            .set({ html2canvas: { scale: 2, useCORS: true } })
            .from(cardRef.value)
            .toCanvas()
            .get('canvas');
        const link = document.createElement('a');
        link.href = canvas.toDataURL('image/png');
        link.download = `Your_Money_Trail_${selectedYear.value}.png`;
        link.click();
        pushToast('Kartu Your Money Trail (PNG) berhasil diunduh!', 'success');
    } catch {
        pushToast('Gagal mengekspor gambar PNG.', 'error');
    } finally {
        exporting.value = false;
    }
}
</script>

<template>
    <div
        v-if="open"
        id="modal-money-trail"
        class="fixed inset-0 z-[60] bg-slate-900/65 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div>
                        <h3 class="text-lg font-black text-slate-800">Ekspor Rekapan Nilai Bulanan</h3>
                        <p class="text-xs text-slate-500">Pilih tahun dan unduh kartu pencapaian Your Money Trail.</p>
                    </div>
                    <select
                        v-model="selectedYear"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-black text-slate-700"
                        @change="fetchRecap"
                    >
                        <option
                            v-for="yr in recap?.available_years || [selectedYear]"
                            :key="yr"
                            :value="yr"
                        >
                            Tahun {{ yr }}
                        </option>
                    </select>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :disabled="loading || exporting || !recap"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-black"
                        @click="downloadAsPng"
                    >
                        <ImageIcon class="w-4 h-4" />
                        <span>Unduh PNG</span>
                    </button>
                    <button
                        type="button"
                        :disabled="loading || exporting || !recap"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-2xl bg-slate-800 hover:bg-slate-900 disabled:opacity-50 text-white text-xs font-black"
                        @click="downloadAsPdf"
                    >
                        <Download class="w-4 h-4" />
                        <span>Unduh PDF</span>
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

            <div class="p-5 sm:p-6 overflow-y-auto bg-slate-100">
                <div v-if="loading" class="py-14 text-center text-sm font-bold text-slate-400">
                    Menyusun jejak nilai tahunan...
                </div>

                <div
                    v-else-if="recap"
                    id="your-money-trail-card"
                    ref="cardRef"
                    class="bg-white rounded-3xl p-6 sm:p-8 shadow-sm border border-slate-200 space-y-6"
                >
                    <!-- Satu Kotak Judul "Your Money Trail" -->
                    <div class="rounded-3xl bg-gradient-to-r from-indigo-600 via-violet-600 to-fuchsia-600 text-white p-6 shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/20 text-[11px] font-black uppercase tracking-wider">
                                <Sparkles class="w-3.5 h-3.5" />
                                <span>Rekapan Skor Tahunan {{ recap.year }}</span>
                            </div>
                            <h2 class="text-2xl sm:text-3xl font-black tracking-tight">Your Money Trail</h2>
                            <p class="text-xs text-indigo-100 font-semibold">
                                Perjalanan Kesehatan Finansial · {{ userName }}
                            </p>
                        </div>

                        <div class="bg-white/15 backdrop-blur-sm rounded-2xl px-5 py-3 text-center sm:text-right border border-white/20 shrink-0">
                            <span class="block text-[10px] font-black uppercase tracking-wider text-indigo-100">
                                Rerata Nilai ({{ recap.recorded_count }}/12 Bln)
                            </span>
                            <span class="text-3xl font-black inline-flex items-center gap-1.5">
                                <Award class="w-6 h-6 text-amber-300" />
                                <span>{{ recap.average_score ?? '—' }}</span>
                            </span>
                        </div>
                    </div>

                    <!-- Kotak-kotak Nilai Per Bulan -->
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                        <div
                            v-for="m in recap.months"
                            :key="m.periode"
                            :class="monthCardStyle(m).box"
                            class="rounded-2xl border p-4 flex flex-col justify-between min-h-[112px] transition-transform"
                        >
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-xs font-black uppercase tracking-wider">{{ m.name }}</span>
                                <span
                                    v-if="m.status"
                                    :class="monthCardStyle(m).badge"
                                    class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase"
                                >
                                    {{ m.status }}
                                </span>
                            </div>

                            <div class="pt-3">
                                <p :class="monthCardStyle(m).score" class="leading-tight">
                                    {{ m.score !== null ? m.score : 'Belum ada nilai' }}
                                </p>
                                <p v-if="m.score !== null" class="text-[10px] font-bold opacity-70 mt-0.5">
                                    dari 100 poin
                                </p>
                            </div>
                        </div>
                    </div>

                    <p class="text-[11px] text-center text-slate-400 font-semibold">
                        SisaJejakUang · Jejak langkah finansial cerdas setiap bulan
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
