<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, Layers, Pencil, Plus, Trash2, Wallet } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import AccountModal from '../../Components/Accounts/AccountModal.vue';
import BudgetModal from '../../Components/Accounts/BudgetModal.vue';
import ManageTiersModal from '../../Components/Accounts/ManageTiersModal.vue';
import { formatDateID, formatIDR } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

defineProps({
    accounts: {
        type: Array,
        default: () => [],
    },
    tiers: {
        type: Array,
        default: () => [],
    },
});

const openDropdowns = ref([]);
const accountModalOpen = ref(false);
const editingAccount = ref(null);

const budgetModalOpen = ref(false);
const targetBookForBudget = ref(null);
const editingBudget = ref(null);

const tiersModalOpen = ref(false);

function toggleDropdown(bookId) {
    if (openDropdowns.value.includes(bookId)) {
        openDropdowns.value = openDropdowns.value.filter((id) => id !== bookId);
    } else {
        openDropdowns.value.push(bookId);
    }
}

function openCreateBook() {
    editingAccount.value = null;
    accountModalOpen.value = true;
}

function openEditBook(acc) {
    editingAccount.value = acc;
    accountModalOpen.value = true;
}

function deleteBook(acc) {
    if (!confirm(`Hapus Buku Tabungan "${acc.nama_buku}" beserta anggaran dan transaksinya?`)) return;
    router.delete(`/accounts/${acc.id}`, { preserveScroll: true });
}

function openCreateBudget(acc) {
    targetBookForBudget.value = acc;
    editingBudget.value = null;
    budgetModalOpen.value = true;
}

function openEditBudget(acc, b) {
    targetBookForBudget.value = acc;
    editingBudget.value = b;
    budgetModalOpen.value = true;
}

function deleteBudget(b) {
    if (!confirm(`Hapus anggaran "${b.nama_anggaran}"?`)) return;
    router.delete(`/budgets/${b.id}`, { preserveScroll: true });
}

function budgetStyles(b) {
    const spent = Number(b.terpakai_bulan_ini || 0);
    const limit = Number(b.limit_efektif || b.batas_limit || 0);
    const remaining = limit - spent;
    const isCritical = b.status_laju === 'Terlampaui' || b.status_laju === 'Kritis' || (limit > 0 && remaining < 0.1 * limit);
    const isWarn = !isCritical && b.status_laju === 'Waspada';
    const pct = limit > 0 ? Math.min(100, Math.round((spent / limit) * 100)) : 0;

    return {
        spent,
        limit,
        remaining,
        pct,
        card: isCritical
            ? 'bg-rose-50/75 border-rose-200 text-rose-800'
            : isWarn
              ? 'bg-amber-50/75 border-amber-200 text-amber-800'
              : 'bg-slate-50 border-slate-100 text-slate-700',
        bar: isCritical ? 'bg-rose-600' : isWarn ? 'bg-amber-500' : 'bg-indigo-600',
        badge: isCritical ? 'text-rose-600' : isWarn ? 'text-amber-700' : 'text-slate-500',
    };
}
</script>

<template>
    <Head title="Buku Tabungan & Anggaran" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Buku Tabungan & Anggaran</h1>
                <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                    Kelola sumber dana, limit anggaran bulanan dengan rollover, serta tingkat prioritasnya.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-black shadow-sm"
                    @click="tiersModalOpen = true"
                >
                    <Layers class="w-4 h-4 text-indigo-600" />
                    <span>Kelola Tingkat</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100"
                    @click="openCreateBook"
                >
                    <Plus class="w-4 h-4" />
                    <span>Buat Buku Tabungan</span>
                </button>
            </div>
        </div>

        <div v-if="accounts.length === 0" class="glass-card rounded-3xl p-10 text-center space-y-3">
            <Wallet class="w-10 h-10 text-indigo-300 mx-auto" />
            <h3 class="text-base font-black text-slate-700">Belum Ada Buku Tabungan</h3>
            <p class="text-xs text-slate-500 max-w-md mx-auto">
                Buat buku tabungan pertama Anda untuk mulai memisahkan saldo dan menetapkan alokasi anggaran bulanan.
            </p>
            <button
                type="button"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-indigo-600 text-white text-xs font-black"
                @click="openCreateBook"
            >
                <Plus class="w-4 h-4" />
                <span>Buat Sekarang</span>
            </button>
        </div>

        <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <article
                v-for="acc in accounts"
                :key="acc.id"
                class="glass-card rounded-3xl p-6 shadow-sm space-y-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-black text-slate-800">{{ acc.nama_buku }}</h3>
                        <p class="text-2xl font-black text-indigo-600 mt-1">{{ formatIDR(acc.saldo_saat_ini) }}</p>
                        <p class="text-[11px] text-slate-400 font-semibold mt-1">
                            Saldo awal {{ formatIDR(acc.saldo_awal) }} · Dibuat {{ formatDateID(acc.created_at) }}
                            <template v-if="acc.updated_at"> · Diubah {{ formatDateID(acc.updated_at) }}</template>
                        </p>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button
                            type="button"
                            title="Tambah Anggaran"
                            class="p-2.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-600"
                            @click="openCreateBudget(acc)"
                        >
                            <Plus class="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            title="Edit Buku"
                            class="p-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700"
                            @click="openEditBook(acc)"
                        >
                            <Pencil class="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            title="Hapus Buku"
                            class="p-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600"
                            @click="deleteBook(acc)"
                        >
                            <Trash2 class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <!-- Accordion Alokasi Anggaran Bulan Ini -->
                <div class="border-t border-slate-100 pt-3">
                    <button
                        type="button"
                        class="w-full flex items-center justify-between text-xs font-black uppercase tracking-wider text-slate-600 py-1.5"
                        @click="toggleDropdown(acc.id)"
                    >
                        <span>Alokasi Anggaran Bulan Ini ({{ (acc.budgets || []).length }})</span>
                        <ChevronDown
                            :class="openDropdowns.includes(acc.id) ? 'rotate-180' : ''"
                            class="w-4 h-4 transition-transform"
                        />
                    </button>

                    <div v-if="openDropdowns.includes(acc.id)" class="mt-3 space-y-2.5">
                        <p v-if="!acc.budgets || acc.budgets.length === 0" class="text-xs text-slate-400 italic py-2">
                            Belum ada anggaran di buku tabungan ini.
                        </p>

                        <div
                            v-for="b in acc.budgets"
                            :key="b.id"
                            :class="budgetStyles(b).card"
                            class="rounded-2xl border p-3.5 space-y-2"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-black text-sm">{{ b.nama_anggaran }}</span>
                                        <span
                                            :class="b.tingkat_otomatis
                                                ? 'bg-slate-200/80 text-slate-500'
                                                : 'bg-indigo-100 text-indigo-700'"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        >
                                            {{ b.tingkat_otomatis ? `${b.nama_tingkat || 'Tersier'} (otomatis)` : (b.nama_tingkat || 'Tersier') }}
                                        </span>
                                    </div>
                                    <p :class="budgetStyles(b).badge" class="text-[11px] font-bold mt-0.5">
                                        Terpakai {{ formatIDR(b.terpakai_bulan_ini) }} dari {{ formatIDR(budgetStyles(b).limit) }}
                                        <template v-if="Number(b.bawa_sisa || 0) > 0">
                                            (termasuk rollover +{{ formatIDR(b.bawa_sisa) }})
                                        </template>
                                    </p>
                                </div>

                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        class="p-1.5 rounded-lg hover:bg-white/80"
                                        title="Edit Anggaran"
                                        @click="openEditBudget(acc, b)"
                                    >
                                        <Pencil class="w-3.5 h-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        class="p-1.5 rounded-lg hover:bg-white/80 text-rose-600"
                                        title="Hapus Anggaran"
                                        @click="deleteBudget(b)"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div class="w-full bg-white/80 h-2 rounded-full overflow-hidden">
                                <div
                                    :class="budgetStyles(b).bar"
                                    class="h-full transition-all duration-300"
                                    :style="{ width: `${budgetStyles(b).pct}%` }"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <AccountModal
            :open="accountModalOpen"
            :account="editingAccount"
            @close="accountModalOpen = false"
        />

        <BudgetModal
            :open="budgetModalOpen"
            :book="targetBookForBudget"
            :budget="editingBudget"
            :tiers="tiers"
            @close="budgetModalOpen = false"
        />

        <ManageTiersModal
            :open="tiersModalOpen"
            :tiers="tiers"
            @close="tiersModalOpen = false"
        />
    </div>
</template>
