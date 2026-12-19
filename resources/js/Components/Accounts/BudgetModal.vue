<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { formatIDRInputDigits, parseIDRInput } from '../../Utils/formatters';

const props = defineProps({
    open: Boolean,
    book: {
        type: Object,
        default: null,
    },
    budget: {
        type: Object,
        default: null,
    },
    tiers: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close']);

const form = useForm({
    buku_tabungan_id: '',
    nama_anggaran: '',
    batas_limit: 0,
    tingkat_id: '',
});

const displayLimit = ref('');

watch(
    () => [props.open, props.book, props.budget],
    ([isOpen, book, budget]) => {
        if (!isOpen) return;
        form.clearErrors();
        form.buku_tabungan_id = book?.id || budget?.buku_tabungan_id || '';
        if (budget) {
            form.nama_anggaran = budget.nama_anggaran || '';
            const lim = Math.round(Number(budget.batas_limit || 0));
            form.batas_limit = lim;
            displayLimit.value = lim > 0 ? formatIDRInputDigits(lim) : '';
            form.tingkat_id = budget.tingkat_id === null || budget.tingkat_id === undefined ? '' : String(budget.tingkat_id);
        } else {
            form.nama_anggaran = '';
            form.batas_limit = 0;
            displayLimit.value = '';
            form.tingkat_id = '';
        }
    },
    { immediate: true }
);

function onLimitInput(e) {
    const parsed = parseIDRInput(e.target.value);
    form.batas_limit = parsed;
    displayLimit.value = e.target.value === '' ? '' : formatIDRInputDigits(parsed);
}

const isEditing = computed(() => Boolean(props.budget?.id));

function submit() {
    const payloadTransform = (data) => ({
        ...data,
        tingkat_id: data.tingkat_id === '' ? null : Number(data.tingkat_id),
    });

    if (isEditing.value) {
        form.transform(payloadTransform).put(`/budgets/${props.budget.id}`, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
    } else {
        form.transform(payloadTransform).post('/budgets', {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600">
                        {{ book?.nama_buku || 'Alokasi Anggaran' }}
                    </p>
                    <h3 class="text-lg font-black text-slate-800">
                        {{ isEditing ? 'Edit Anggaran' : 'Tambah Anggaran Bulanan' }}
                    </h3>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <form class="p-6 space-y-4" @submit.prevent="submit">
                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Nama Anggaran
                    </label>
                    <input
                        v-model="form.nama_anggaran"
                        type="text"
                        required
                        placeholder="Misal: Makan & Minum / Transportasi"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.nama_anggaran" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.nama_anggaran }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Batas Limit Bulanan (Rp)
                    </label>
                    <input
                        :value="displayLimit"
                        type="text"
                        inputmode="numeric"
                        required
                        placeholder="500.000"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-black text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        @input="onLimitInput"
                    />
                    <p v-if="form.errors.batas_limit" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.batas_limit }}
                    </p>
                </div>

                <div>
                    <label
                        for="add-budget-tingkat"
                        class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5"
                    >
                        Tingkat Prioritas Anggaran
                    </label>
                    <select
                        id="add-budget-tingkat"
                        v-model="form.tingkat_id"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">
                            Otomatis (Tersier — diabaikan jika ada anggaran lebih penting)
                        </option>
                        <option v-for="t in tiers" :key="t.id" :value="String(t.id)">
                            {{ t.nama_tingkat }} (Urutan #{{ t.urutan }}{{ t.batas_porsi !== null ? `, maks ${t.batas_porsi}%` : '' }})
                        </option>
                    </select>
                    <p v-if="form.errors.tingkat_id" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.tingkat_id }}
                    </p>
                </div>

                <p v-if="form.errors.form" class="text-xs text-rose-600 font-bold">
                    {{ form.errors.form }}
                </p>

                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        class="px-4 py-2.5 rounded-2xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50"
                        @click="emit('close')"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-black shadow-sm"
                    >
                        {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Perbarui Anggaran' : 'Simpan Anggaran') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
