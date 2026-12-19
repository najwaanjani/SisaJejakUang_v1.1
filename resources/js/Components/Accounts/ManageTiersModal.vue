<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Lock, Pencil, Trash2, X } from 'lucide-vue-next';

defineProps({
    open: Boolean,
    tiers: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close']);

const editingId = ref(null);
const editingIsDefault = ref(false);

const form = useForm({
    nama_tingkat: '',
    urutan: 4,
    batas_porsi: '',
});

function startCreate() {
    editingId.value = null;
    editingIsDefault.value = false;
    form.clearErrors();
    form.nama_tingkat = '';
    form.urutan = 4;
    form.batas_porsi = '';
}

function startEdit(tier) {
    editingId.value = tier.id;
    editingIsDefault.value = Number(tier.is_default) === 1;
    form.clearErrors();
    form.nama_tingkat = tier.nama_tingkat;
    form.urutan = Number(tier.urutan);
    form.batas_porsi = tier.batas_porsi === null ? '' : String(tier.batas_porsi);
}

function submit() {
    const transformFn = (d) => ({
        ...d,
        urutan: Number(d.urutan),
        batas_porsi: d.batas_porsi === '' || d.batas_porsi === null ? null : Number(d.batas_porsi),
    });

    if (editingId.value) {
        form.transform(transformFn).put(`/tiers/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    } else {
        form.transform(transformFn).post('/tiers', {
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    }
}

function deleteTier(tier) {
    if (!confirm(`Hapus tingkat anggaran "${tier.nama_tingkat}"?`)) return;
    router.delete(`/tiers/${tier.id}`, { preserveScroll: true });
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full overflow-hidden border border-slate-100 max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-black text-slate-800">Kelola Tingkat Anggaran</h3>
                    <p class="text-xs text-slate-500">Atur bobot prioritas & batas porsi pengeluaran 30 hari per tingkat.</p>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-6 overflow-y-auto space-y-5">
                <div class="border border-slate-200 rounded-2xl overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 font-black uppercase">
                            <tr>
                                <th class="px-4 py-3">Urutan</th>
                                <th class="px-4 py-3">Nama Tingkat</th>
                                <th class="px-4 py-3">Batas Porsi</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="t in tiers" :key="t.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-black text-indigo-600">#{{ t.urutan }}</td>
                                <td class="px-4 py-3 font-bold text-slate-800">
                                    {{ t.nama_tingkat }}
                                    <span
                                        v-if="Number(t.is_default) === 1"
                                        class="ml-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold"
                                    >
                                        <Lock class="w-3 h-3" /> Default
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-semibold text-slate-600">
                                    {{ t.batas_porsi !== null ? `${t.batas_porsi}%` : 'Tanpa batas' }}
                                </td>
                                <td class="px-4 py-3 text-right space-x-1">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 font-bold"
                                        @click="startEdit(t)"
                                    >
                                        <Pencil class="w-3.5 h-3.5" />
                                        Edit
                                    </button>
                                    <button
                                        v-if="Number(t.is_default) !== 1"
                                        type="button"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold"
                                        @click="deleteTier(t)"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <form class="bg-slate-50 rounded-2xl p-4 border border-slate-200 space-y-3" @submit.prevent="submit">
                    <div class="flex items-center justify-between">
                        <h4 class="text-xs font-black uppercase tracking-wider text-slate-700">
                            {{ editingId ? 'Edit Tingkat Terpilih' : 'Tambah Tingkat Kustom' }}
                        </h4>
                        <button
                            v-if="editingId"
                            type="button"
                            class="text-xs font-bold text-indigo-600 hover:underline"
                            @click="startCreate"
                        >
                            + Mode Tambah Baru
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Nama Tingkat</label>
                            <input
                                v-model="form.nama_tingkat"
                                type="text"
                                required
                                :disabled="editingIsDefault"
                                placeholder="Contoh: Investasi"
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white disabled:bg-slate-100 disabled:text-slate-500"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Urutan Prioritas</label>
                            <input
                                v-model="form.urutan"
                                type="number"
                                min="1"
                                required
                                :disabled="editingIsDefault"
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white disabled:bg-slate-100 disabled:text-slate-500"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Batas Porsi (% opsional)</label>
                            <input
                                v-model="form.batas_porsi"
                                type="number"
                                min="0"
                                max="100"
                                step="0.1"
                                placeholder="Misal: 25"
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white"
                            />
                        </div>
                    </div>

                    <p v-if="form.errors.form || form.errors.nama_tingkat || form.errors.urutan" class="text-xs text-rose-600 font-bold">
                        {{ form.errors.form || form.errors.nama_tingkat || form.errors.urutan }}
                    </p>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-black"
                        >
                            {{ form.processing ? 'Menyimpan...' : (editingId ? 'Simpan Perubahan' : 'Tambah Tingkat') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
