<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { formatIDR, formatIDRInputDigits, parseIDRInput } from '../../Utils/formatters';

const props = defineProps({
    open: Boolean,
    account: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);

const form = useForm({
    nama_buku: '',
    saldo_awal: 0,
});

const displaySaldo = ref('');

watch(
    () => [props.open, props.account],
    ([isOpen, acc]) => {
        if (!isOpen) return;
        form.clearErrors();
        if (acc) {
            form.nama_buku = acc.nama_buku || '';
            const initial = Math.round(Number(acc.saldo_awal || 0));
            form.saldo_awal = initial;
            displaySaldo.value = initial > 0 ? formatIDRInputDigits(initial) : '0';
        } else {
            form.nama_buku = '';
            form.saldo_awal = 0;
            displaySaldo.value = '';
        }
    },
    { immediate: true }
);

function onSaldoInput(e) {
    const parsed = parseIDRInput(e.target.value);
    form.saldo_awal = parsed;
    displaySaldo.value = e.target.value === '' ? '' : formatIDRInputDigits(parsed);
}

const isEditing = computed(() => Boolean(props.account?.id));

const spentSoFar = computed(() => {
    if (!props.account) return 0;
    return Number(props.account.saldo_awal || 0) - Number(props.account.saldo_saat_ini || 0);
});

const projectedSaldo = computed(() => {
    return Number(form.saldo_awal || 0) - spentSoFar.value;
});

function submit() {
    if (isEditing.value) {
        form.put(`/accounts/${props.account.id}`, {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
    } else {
        form.post('/accounts', {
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
                <h3 class="text-lg font-black text-slate-800">
                    {{ isEditing ? 'Edit Buku Tabungan' : 'Buat Buku Tabungan Baru' }}
                </h3>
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
                        Nama Buku Tabungan
                    </label>
                    <input
                        v-model="form.nama_buku"
                        type="text"
                        required
                        placeholder="Misal: Tabungan Harian / Rekening BCA"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.nama_buku" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.nama_buku }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Saldo Awal (Rp)
                    </label>
                    <input
                        :value="displaySaldo"
                        type="text"
                        inputmode="numeric"
                        required
                        placeholder="0"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-black text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        @input="onSaldoInput"
                    />
                    <p v-if="form.errors.saldo_awal" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.saldo_awal }}
                    </p>
                </div>

                <div
                    v-if="isEditing"
                    :class="projectedSaldo < 0
                        ? 'bg-rose-50 border-rose-200 text-rose-700'
                        : 'bg-indigo-50 border-indigo-200 text-indigo-800'"
                    class="rounded-2xl border p-3.5 text-xs space-y-1"
                >
                    <div class="flex justify-between font-bold">
                        <span>Total Pengeluaran Tercatat:</span>
                        <span>{{ formatIDR(spentSoFar) }}</span>
                    </div>
                    <div class="flex justify-between font-black text-sm">
                        <span>Proyeksi Saldo Saat Ini:</span>
                        <span>{{ formatIDR(projectedSaldo) }}</span>
                    </div>
                    <p v-if="projectedSaldo < 0" class="text-[11px] font-semibold pt-1">
                        Peringatan: Saldo saat ini akan menjadi negatif karena total pengeluaran melebihi saldo awal baru.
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
                        {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Buat Buku') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
