<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { AlertTriangle, Upload, X } from 'lucide-vue-next';
import { formatIDR, formatIDRInputDigits, parseIDRInput, todayJakartaYmd } from '../../Utils/formatters';
import { compressReceiptImage, formatBytesCompact } from '../../Utils/imageCompression';

const props = defineProps({
    open: Boolean,
    accounts: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    transaction: {
        type: Object,
        default: null,
    },
    prefillDate: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['close', 'submitted']);

const todayStr = todayJakartaYmd();
const currentYm = todayStr.slice(0, 7);

const form = useForm({
    buku_tabungan_id: '',
    anggaran_id: '',
    kategori_id: '',
    nominal: 0,
    keterangan: '',
    prioritas: 'Kebutuhan',
    tanggal_transaksi: todayStr,
    bukti_pengeluaran: null,
    hapus_bukti: false,
});

const displayNominal = ref('');
const clientFileError = ref('');
const previewUrl = ref('');
const compressionNote = ref('');
const compressingFile = ref(false);

function clearPreviewUrl() {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = '';
    }
}

onUnmounted(() => clearPreviewUrl());

const isEditing = computed(() => Boolean(props.transaction?.id));

const editableAccounts = computed(() =>
    (props.accounts || []).filter((a) => a.access_role !== 'viewer')
);

const selectedAccount = computed(() =>
    editableAccounts.value.find((a) => String(a.id) === String(form.buku_tabungan_id)) || null
);

const minDate = computed(() => {
    const raw = selectedAccount.value?.created_at;
    if (!raw) return '2000-01-01';
    const d = String(raw).slice(0, 10);
    return d > todayStr ? todayStr : d;
});

const selectedDateMonth = computed(() =>
    String(form.tanggal_transaksi || todayStr).slice(0, 7)
);

const isPastMonth = computed(() => selectedDateMonth.value < currentYm);

const eligibleBudgets = computed(() => {
    const list = selectedAccount.value?.budgets || [];
    const targetYm = selectedDateMonth.value;
    return list.filter((b) => !b.periode_pertama || String(b.periode_pertama) <= targetYm);
});

watch(
    () => [props.open, props.transaction, props.prefillDate],
    ([isOpen, trx, pDate]) => {
        if (!isOpen) {
            clearPreviewUrl();
            clientFileError.value = '';
            compressionNote.value = '';
            return;
        }
        form.clearErrors();
        clearPreviewUrl();
        clientFileError.value = '';
        compressionNote.value = '';
        form.bukti_pengeluaran = null;
        form.hapus_bukti = false;

        if (trx) {
            form.buku_tabungan_id = String(trx.buku_tabungan_id || '');
            form.anggaran_id = trx.anggaran_id ? String(trx.anggaran_id) : '';
            form.kategori_id = String(trx.kategori_id || '');
            const nom = Math.round(Number(trx.nominal || 0));
            form.nominal = nom;
            displayNominal.value = nom > 0 ? formatIDRInputDigits(nom) : '';
            form.keterangan = trx.keterangan || '';
            form.prioritas = trx.prioritas || 'Kebutuhan';
            form.tanggal_transaksi = String(trx.tanggal || trx.tanggal_transaksi || todayStr).slice(0, 10);
        } else {
            const lastAcc = localStorage.getItem('ssju_last_acc');
            const firstAcc = editableAccounts.value?.[0]?.id ? String(editableAccounts.value[0].id) : '';
            const hasLastAcc = lastAcc && editableAccounts.value.some((a) => String(a.id) === lastAcc);
            form.buku_tabungan_id = hasLastAcc ? lastAcc : firstAcc;

            const lastCat = localStorage.getItem('ssju_last_cat');
            const firstCat = props.categories?.[0]?.id ? String(props.categories[0].id) : '';
            const hasLastCat = lastCat && (props.categories || []).some((c) => String(c.id) === lastCat);
            form.kategori_id = hasLastCat ? lastCat : firstCat;

            form.tanggal_transaksi = pDate || todayStr;
            const lastBudget = localStorage.getItem('ssju_last_budget') || '';
            form.anggaran_id = lastBudget;

            form.nominal = 0;
            displayNominal.value = '';
            form.keterangan = '';
            form.prioritas = 'Kebutuhan';
        }
    },
    { immediate: true }
);

// Sinkronisasi tanggal minimum saat buku berganti & reset anggaran jika tidak eligible di bulan tersebut
watch([() => form.buku_tabungan_id, () => form.tanggal_transaksi], () => {
    if (form.tanggal_transaksi && form.tanggal_transaksi < minDate.value) {
        form.tanggal_transaksi = minDate.value;
    }
    if (form.tanggal_transaksi && form.tanggal_transaksi > todayStr) {
        form.tanggal_transaksi = todayStr;
    }
    if (form.anggaran_id) {
        const stillOk = eligibleBudgets.value.some((b) => String(b.id) === String(form.anggaran_id));
        if (!stillOk) {
            form.anggaran_id = '';
        }
    }
});

function onNominalInput(e) {
    const parsed = parseIDRInput(e.target.value);
    form.nominal = parsed;
    displayNominal.value = e.target.value === '' ? '' : formatIDRInputDigits(parsed);
}

async function onFileChange(e) {
    clientFileError.value = '';
    compressionNote.value = '';
    const rawFile = e.target.files?.[0] || null;
    clearPreviewUrl();

    if (!rawFile) {
        form.bukti_pengeluaran = null;
        return;
    }
    if (rawFile.size > 10 * 1024 * 1024) {
        clientFileError.value = 'Ukuran file mentah maksimal 10 MB.';
        form.bukti_pengeluaran = null;
        e.target.value = '';
        return;
    }

    compressingFile.value = true;
    try {
        const result = await compressReceiptImage(rawFile, { maxDimension: 1280, quality: 0.78 });
        if (result.finalSize > 2 * 1024 * 1024) {
            clientFileError.value = 'Ukuran file struk setelah kompresi masih melebihi 2 MB.';
            form.bukti_pengeluaran = null;
            e.target.value = '';
            return;
        }
        form.bukti_pengeluaran = result.file;
        form.hapus_bukti = false;
        previewUrl.value = URL.createObjectURL(result.file);
        compressionNote.value = result.compressed
            ? `Dikompresi: ${formatBytesCompact(result.originalSize)} → ${formatBytesCompact(result.finalSize)}`
            : `Ukuran: ${formatBytesCompact(result.finalSize)}`;
    } finally {
        compressingFile.value = false;
    }
}

function submit() {
    if (clientFileError.value) return;

    const targetMonth = selectedDateMonth.value;
    if (!isEditing.value) {
        if (form.buku_tabungan_id) localStorage.setItem('ssju_last_acc', String(form.buku_tabungan_id));
        localStorage.setItem('ssju_last_budget', form.anggaran_id ? String(form.anggaran_id) : '');
        if (form.kategori_id) localStorage.setItem('ssju_last_cat', String(form.kategori_id));
    }

    const buildPayload = (data) => {
        const payload = {
            buku_tabungan_id: Number(data.buku_tabungan_id),
            kategori_id: Number(data.kategori_id),
            anggaran_id: data.anggaran_id === '' || data.anggaran_id === null ? null : Number(data.anggaran_id),
            nominal: Number(data.nominal),
            keterangan: data.keterangan,
            prioritas: data.prioritas,
            tanggal_transaksi: data.tanggal_transaksi,
        };
        if (data.bukti_pengeluaran instanceof File) {
            payload.bukti_pengeluaran = data.bukti_pengeluaran;
        } else if (data.hapus_bukti) {
            payload.hapus_bukti = true;
        }
        if (isEditing.value) {
            payload._method = 'put';
        }
        return payload;
    };

    const url = isEditing.value ? `/transactions/${props.transaction.id}` : '/transactions';
    form.transform(buildPayload).post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            emit('submitted', targetMonth);
            emit('close');
        },
    });
}
</script>

<template>
    <div
        v-if="open"
        id="modal-transaction"
        class="fixed inset-0 z-[65] bg-slate-900/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-t-[2rem] sm:rounded-[2rem] shadow-2xl max-w-lg w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600">
                        {{ isEditing ? 'Perbarui Catatan' : 'Catat Pengeluaran' }}
                    </p>
                    <h3 class="text-lg font-black text-slate-800">
                        {{ isEditing ? 'Edit Transaksi' : 'Tambah Transaksi Baru' }}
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

            <form class="p-6 overflow-y-auto space-y-4 chat-scroll" @submit.prevent="submit">
                <div
                    v-if="editableAccounts.length === 0"
                    class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800"
                >
                    Buat Buku Tabungan (atau minta akses Editor) sebelum mencatat transaksi.
                </div>

                <!-- Tanggal Transaksi -->
                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Tanggal Transaksi
                    </label>
                    <input
                        v-model="form.tanggal_transaksi"
                        type="date"
                        required
                        :min="minDate"
                        :max="todayStr"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-bold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p class="text-[11px] text-slate-400 font-semibold mt-1">
                        Rentang diizinkan: {{ minDate }} s.d. {{ todayStr }}
                    </p>
                    <p v-if="form.errors.tanggal_transaksi" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.tanggal_transaksi }}
                    </p>
                </div>

                <div
                    v-if="isPastMonth"
                    id="trx-past-month-note"
                    class="flex items-start gap-2 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-2xl px-3.5 py-2.5"
                >
                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <span>Transaksi di bulan lampau tetap memotong saldo tabungan saat ini, namun tidak mengubah snapshot skor dan limit bulan berjalan.</span>
                </div>

                <!-- Buku Tabungan & Kategori -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                            Buku Tabungan
                        </label>
                        <select
                            v-model="form.buku_tabungan_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-2xl border border-slate-200 text-xs font-bold bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option v-for="acc in editableAccounts" :key="acc.id" :value="String(acc.id)">
                                {{ acc.nama_buku }} ({{ formatIDR(acc.saldo_saat_ini) }})
                            </option>
                        </select>
                        <p v-if="form.errors.buku_tabungan_id" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ form.errors.buku_tabungan_id }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                            Kategori
                        </label>
                        <select
                            v-model="form.kategori_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-2xl border border-slate-200 text-xs font-bold bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option v-for="cat in categories" :key="cat.id" :value="String(cat.id)">
                                {{ cat.nama_kategori }}
                            </option>
                        </select>
                        <p v-if="form.errors.kategori_id" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ form.errors.kategori_id }}
                        </p>
                    </div>
                </div>

                <!-- Target Anggaran -->
                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Target Anggaran
                    </label>
                    <select
                        v-model="form.anggaran_id"
                        class="w-full px-3.5 py-2.5 rounded-2xl border border-slate-200 text-xs font-bold bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">Bebas (Tanpa Anggaran)</option>
                        <option v-for="b in eligibleBudgets" :key="b.id" :value="String(b.id)">
                            {{ b.nama_anggaran }} ({{ b.nama_tingkat || 'Tersier' }})
                        </option>
                    </select>
                    <p v-if="form.errors.anggaran_id" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.anggaran_id }}
                    </p>
                </div>

                <!-- Nominal & Prioritas -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                            Nominal (Rp)
                        </label>
                        <input
                            :value="displayNominal"
                            type="text"
                            inputmode="numeric"
                            required
                            placeholder="25.000"
                            class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-black text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            @input="onNominalInput"
                        />
                        <p v-if="form.errors.nominal" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ form.errors.nominal }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                            Prioritas
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                :class="form.prioritas === 'Kebutuhan'
                                    ? 'bg-emerald-600 text-white border-emerald-600'
                                    : 'bg-white text-slate-600 border-slate-200'"
                                class="py-2.5 rounded-2xl border text-xs font-black transition-colors"
                                @click="form.prioritas = 'Kebutuhan'"
                            >
                                Kebutuhan
                            </button>
                            <button
                                type="button"
                                :class="form.prioritas === 'Keinginan'
                                    ? 'bg-amber-500 text-white border-amber-500'
                                    : 'bg-white text-slate-600 border-slate-200'"
                                class="py-2.5 rounded-2xl border text-xs font-black transition-colors"
                                @click="form.prioritas = 'Keinginan'"
                            >
                                Keinginan
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Keterangan -->
                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Keterangan
                    </label>
                    <input
                        v-model="form.keterangan"
                        type="text"
                        required
                        placeholder="Misal: Belanja bahan pokok mingguan"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.keterangan" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.keterangan }}
                    </p>
                </div>

                <!-- Upload Struk -->
                <div class="space-y-2">
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500">
                        Foto Struk (Opsional, otomatis dikompresi maks. 2 MB)
                    </label>
                    <label class="flex items-center justify-center gap-2 px-4 py-3 rounded-2xl border-2 border-dashed border-slate-200 hover:border-indigo-400 cursor-pointer text-xs font-bold text-slate-600 bg-slate-50">
                        <Upload class="w-4 h-4 text-indigo-600" />
                        <span>{{ compressingFile ? 'Mengompresi gambar...' : (form.bukti_pengeluaran ? form.bukti_pengeluaran.name : 'Pilih Foto Struk dari Perangkat') }}</span>
                        <input type="file" accept="image/*" class="hidden" @change="onFileChange" />
                    </label>

                    <p v-if="clientFileError || form.errors.bukti_pengeluaran" class="text-xs text-rose-600 font-semibold">
                        {{ clientFileError || form.errors.bukti_pengeluaran }}
                    </p>

                    <div v-if="previewUrl" class="rounded-2xl border border-slate-200 p-2 bg-slate-50 space-y-1.5 text-center">
                        <img :src="previewUrl" alt="Pratinjau Struk" class="max-h-36 mx-auto object-contain rounded-xl" />
                        <p v-if="compressionNote" class="text-[11px] font-bold text-emerald-700">
                            {{ compressionNote }}
                        </p>
                    </div>

                    <label
                        v-else-if="isEditing && transaction?.ada_struk"
                        class="inline-flex items-center gap-2 text-xs font-semibold text-rose-600 cursor-pointer"
                    >
                        <input v-model="form.hapus_bukti" type="checkbox" class="rounded border-slate-300" />
                        <span>Hapus foto struk yang tersimpan sebelumnya</span>
                    </label>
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
                        :disabled="form.processing || compressingFile || accounts.length === 0 || Boolean(clientFileError)"
                        class="px-5 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-black shadow-sm"
                    >
                        {{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Catat Transaksi') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
