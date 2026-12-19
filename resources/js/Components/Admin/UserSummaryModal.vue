<script setup>
import { ref, watch } from 'vue';
import { X } from 'lucide-vue-next';
import { formatIDR } from '../../Utils/formatters';

const props = defineProps({
    user: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);

const loading = ref(false);
const error = ref('');
const summary = ref(null);

watch(
    () => props.user,
    async (u) => {
        summary.value = null;
        error.value = '';
        if (!u?.id) return;
        loading.value = true;
        try {
            const res = await window.axios.get(`/admin/users/${u.id}/summary`);
            summary.value = res.data?.data || null;
        } catch (err) {
            error.value = err.response?.data?.message || 'Gagal memuat ringkasan pengguna.';
        } finally {
            loading.value = false;
        }
    },
    { immediate: true }
);
</script>

<template>
    <div
        v-if="user"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600">Audit Finansial Pengguna</p>
                    <h3 class="text-lg font-black text-slate-800">{{ user.name }}</h3>
                    <p class="text-xs text-slate-400 font-medium">{{ user.email }}</p>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-6">
                <div v-if="loading" class="py-10 text-center text-sm text-slate-400 font-semibold">
                    Memuat ringkasan audit...
                </div>

                <div v-else-if="error" class="p-4 rounded-2xl bg-rose-50 text-rose-600 text-xs font-bold">
                    {{ error }}
                </div>

                <div v-else-if="summary" class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100">
                            <p class="text-[11px] font-bold uppercase text-slate-400">Pengeluaran Bulan Ini</p>
                            <p class="text-base font-black text-slate-800 mt-1">{{ formatIDR(summary.total_bulan_ini) }}</p>
                        </div>
                        <div class="p-4 rounded-2xl bg-indigo-50 border border-indigo-100">
                            <p class="text-[11px] font-bold uppercase text-indigo-500">Skor Kesehatan</p>
                            <p class="text-base font-black text-indigo-700 mt-1">
                                {{ summary.health_score ?? '—' }}
                                <span class="text-xs font-bold">({{ summary.health_status }})</span>
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-100">
                            <p class="text-[11px] font-bold uppercase text-emerald-700">Kebutuhan</p>
                            <p class="text-sm font-black text-emerald-800 mt-1">{{ formatIDR(summary.needs_total) }}</p>
                        </div>
                        <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-100">
                            <p class="text-[11px] font-bold uppercase text-amber-700">Keinginan</p>
                            <p class="text-sm font-black text-amber-800 mt-1">{{ formatIDR(summary.wants_total) }}</p>
                        </div>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 flex items-center justify-between text-xs">
                        <div>
                            <p class="font-bold text-slate-500">Kategori Pengeluaran Terbesar</p>
                            <p class="font-black text-slate-800 text-sm mt-0.5">
                                {{ summary.kategori_terbesar || 'Belum ada transaksi bulan ini' }}
                            </p>
                        </div>
                        <span v-if="summary.kategori_terbesar" class="font-black text-rose-600">
                            {{ formatIDR(summary.kategori_terbesar_total) }}
                        </span>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-600">Kepatuhan Anggaran Aktif</span>
                        <span class="font-black text-indigo-700">
                            {{ summary.compliance_rate }}% ({{ summary.compliant_budgets }}/{{ summary.total_budgets }} patuh)
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
