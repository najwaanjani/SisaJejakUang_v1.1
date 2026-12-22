<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { CalendarClock, Coins, X } from 'lucide-vue-next';
import { formatIDR, formatIDRInputDigits, parseIDRInput, todayJakartaYmd } from '../../Utils/formatters';

const props = defineProps({
    open: Boolean,
    accounts: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close']);

const todayStr = todayJakartaYmd();
const modeInput = ref('manual');
const jadwalOtomatis = ref('sekali');
const tanggalPemasukan = ref(todayStr);
const keterangan = ref('');
const processing = ref(false);
const serverError = ref('');

const editableAccounts = computed(() =>
    (props.accounts || []).filter((a) => a.access_role !== 'viewer')
);

const nominalInputs = reactive({});

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return;
        serverError.value = '';
        modeInput.value = 'manual';
        jadwalOtomatis.value = 'sekali';
        tanggalPemasukan.value = todayStr;
        keterangan.value = '';
        Object.keys(nominalInputs).forEach((k) => delete nominalInputs[k]);
        editableAccounts.value.forEach((a) => {
            nominalInputs[String(a.id)] = { raw: 0, display: '' };
        });
    },
    { immediate: true }
);

function onNominalChange(accId, e) {
    const key = String(accId);
    const val = parseIDRInput(e.target.value);
    nominalInputs[key] = {
        raw: val,
        display: e.target.value === '' ? '' : formatIDRInputDigits(val),
    };
}

const totalBatchNominal = computed(() =>
    editableAccounts.value.reduce((sum, a) => {
        const entry = nominalInputs[String(a.id)];
        return sum + Number(entry?.raw || 0);
    }, 0)
);

function submit() {
    if (editableAccounts.value.length === 0) return;

    const entries = editableAccounts.value.map((a) => ({
        buku_tabungan_id: Number(a.id),
        nominal: Number(nominalInputs[String(a.id)]?.raw || 0),
    }));

    processing.value = true;
    serverError.value = '';

    router.post(
        '/incomes/batch',
        {
            entries,
            tanggal_pemasukan: tanggalPemasukan.value || todayStr,
            mode_input: modeInput.value,
            jadwal_otomatis: modeInput.value === 'otomatis' ? jadwalOtomatis.value : 'sekali',
            keterangan: keterangan.value.trim() || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                processing.value = false;
                emit('close');
            },
            onError: (errors) => {
                processing.value = false;
                serverError.value = errors.form || errors.entries || errors.tanggal_pemasukan || 'Gagal menyimpan pemasukan.';
            },
            onFinish: () => {
                processing.value = false;
            },
        }
    );
}
</script>

<template>
    <div
        v-if="open"
        id="modal-income-batch"
        class="fixed inset-0 z-[65] bg-slate-900/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-t-[2rem] sm:rounded-[2rem] shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-emerald-600 flex items-center gap-1.5">
                        <Coins class="w-3.5 h-3.5" />
                        <span>Tambah Saldo Buku Tabungan</span>
                    </p>
                    <h3 class="text-lg font-black text-slate-800">Tambah Pemasukan (2 Kolom)</h3>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <form class="p-6 overflow-y-auto space-y-4 chat-scroll" @submit.prevent="submit">
                <div
                    v-if="serverError"
                    class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700"
                >
                    {{ serverError }}
                </div>

                <!-- Pengaturan Mode & Tanggal -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-1">
                            Mode Pemasukan
                        </label>
                        <div class="grid grid-cols-2 gap-1.5">
                            <button
                                type="button"
                                :class="modeInput === 'manual' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-700 border-slate-200'"
                                class="py-2 rounded-xl border text-xs font-black transition-colors"
                                @click="modeInput = 'manual'"
                            >
                                Manual
                            </button>
                            <button
                                type="button"
                                :class="modeInput === 'otomatis' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200'"
                                class="py-2 rounded-xl border text-xs font-black transition-colors"
                                @click="modeInput = 'otomatis'"
                            >
                                Otomatis
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-1">
                            Tanggal Pemasukan
                        </label>
                        <input
                            v-model="tanggalPemasukan"
                            type="date"
                            :max="todayStr"
                            required
                            class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold"
                        />
                        <p class="text-[10px] text-slate-400 font-semibold mt-1">
                            Minimal pada bulan pembuatan buku tabungan
                        </p>
                    </div>
                </div>

                <div
                    v-if="modeInput === 'otomatis'"
                    class="p-3.5 rounded-2xl bg-indigo-50/70 border border-indigo-200 space-y-2"
                >
                    <p class="text-[11px] font-black text-indigo-800 flex items-center gap-1.5">
                        <CalendarClock class="w-4 h-4" />
                        <span>Jadwal Pemasukan Otomatis</span>
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer bg-white px-3 py-2 rounded-xl border border-indigo-100">
                            <input v-model="jadwalOtomatis" type="radio" value="sekali" class="accent-indigo-600" />
                            <span>Sekali (langsung masuk)</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer bg-white px-3 py-2 rounded-xl border border-indigo-100">
                            <input v-model="jadwalOtomatis" type="radio" value="bulanan" class="accent-indigo-600" />
                            <span>Otomatis Setiap Bulan</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-500 mb-1">
                        Keterangan (Opsional)
                    </label>
                    <input
                        v-model="keterangan"
                        type="text"
                        maxlength="255"
                        placeholder="Misal: Gaji Bulanan, Bonus Proyek, Top Up..."
                        class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold"
                    />
                </div>

                <!-- Tabel 2 Kolom: Buku Tabungan & Nominal -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-black uppercase tracking-wider text-slate-500">
                            Daftar Buku Tabungan & Nominal
                        </span>
                        <span class="text-[11px] font-semibold text-slate-400">
                            Kosong = Rp 0 (dilewati)
                        </span>
                    </div>

                    <div
                        v-if="editableAccounts.length === 0"
                        class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800"
                    >
                        Tidak ada buku tabungan dengan hak akses Owner/Editor untuk ditambahkan pemasukan.
                    </div>

                    <div v-else class="border border-slate-200 rounded-2xl overflow-hidden">
                        <div class="grid grid-cols-12 bg-slate-50 border-b border-slate-200 px-4 py-2.5 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <div class="col-span-6 sm:col-span-7">Buku Tabungan</div>
                            <div class="col-span-6 sm:col-span-5 text-right">Nominal Pemasukan (Rp)</div>
                        </div>

                        <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto chat-scroll">
                            <div
                                v-for="acc in editableAccounts"
                                :key="acc.id"
                                class="grid grid-cols-12 items-center gap-3 px-4 py-3 hover:bg-slate-50/70"
                            >
                                <div class="col-span-6 sm:col-span-7 min-w-0">
                                    <p class="text-xs sm:text-sm font-black text-slate-800 truncate">
                                        {{ acc.nama_buku }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 font-semibold">
                                        Saldo: {{ formatIDR(acc.saldo_saat_ini) }}
                                        <span v-if="acc.access_role === 'editor'" class="text-indigo-600 font-bold">· Editor</span>
                                    </p>
                                </div>
                                <div class="col-span-6 sm:col-span-5">
                                    <input
                                        :value="nominalInputs[String(acc.id)]?.display || ''"
                                        type="text"
                                        inputmode="numeric"
                                        placeholder="0"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-right text-xs sm:text-sm font-black text-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                        @input="(e) => onNominalChange(acc.id, e)"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="block text-[10px] font-black uppercase text-slate-400">Total Pemasukan Batch</span>
                        <span class="text-base font-black text-emerald-700">{{ formatIDR(totalBatchNominal) }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="px-4 py-2.5 rounded-2xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
                            @click="emit('close')"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="processing || editableAccounts.length === 0"
                            class="px-5 py-2.5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-black shadow-md shadow-emerald-100"
                        >
                            {{ processing ? 'Menyimpan...' : 'Simpan Pemasukan' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>
