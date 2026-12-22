<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown, Coins, Layers, Mail, Pencil, Plus, Trash2, Users, Wallet } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import AccountModal from '../../Components/Accounts/AccountModal.vue';
import BookShareModal from '../../Components/Accounts/BookShareModal.vue';
import BudgetModal from '../../Components/Accounts/BudgetModal.vue';
import IncomeBatchModal from '../../Components/Accounts/IncomeBatchModal.vue';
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
    pending_invitations: {
        type: Array,
        default: () => [],
    },
    incomes: {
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
const incomeModalOpen = ref(false);
const shareModalOpen = ref(false);
const targetBookForShare = ref(null);

function isOwner(acc) {
    return !acc?.access_role || acc.access_role === 'owner';
}

function canEditBook(acc) {
    return !acc?.access_role || acc.access_role === 'owner' || acc.access_role === 'editor';
}

function openShareModal(acc) {
    targetBookForShare.value = acc;
    shareModalOpen.value = true;
}

function respondInvite(token, action) {
    router.post(`/invitations/${token}/${action}`, {}, { preserveScroll: true });
}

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
                    :disabled="accounts.length === 0"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-xs font-black shadow-md shadow-emerald-100"
                    @click="incomeModalOpen = true"
                >
                    <Coins class="w-4 h-4" />
                    <span>+ Tambah Pemasukan</span>
                </button>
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

        <!-- Banner Undangan Kolaborasi Tertunda -->
        <section
            v-if="pending_invitations.length > 0"
            class="glass-card rounded-3xl p-5 border border-indigo-200 bg-indigo-50/70 space-y-3"
        >
            <div class="flex items-center gap-2 text-indigo-900">
                <Mail class="w-4 h-4 text-indigo-600" />
                <h2 class="text-sm font-black">Undangan Buku Tabungan Bersama ({{ pending_invitations.length }})</h2>
            </div>
            <div class="space-y-2">
                <div
                    v-for="inv in pending_invitations"
                    :key="inv.id"
                    class="p-3.5 rounded-2xl bg-white border border-indigo-100 flex flex-wrap items-center justify-between gap-3"
                >
                    <div class="text-xs">
                        <p class="font-black text-slate-800">{{ inv.nama_buku }}</p>
                        <p class="text-slate-500 font-semibold">
                            Dari: {{ inv.inviter_name }} ({{ inv.inviter_email }}) · Peran:
                            <span class="uppercase font-black text-indigo-700">{{ inv.role }}</span>
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Link
                            :href="`/invitations/${inv.token}`"
                            class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
                        >
                            Detail
                        </Link>
                        <button
                            type="button"
                            class="px-3 py-1.5 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-bold"
                            @click="respondInvite(inv.token, 'decline')"
                        >
                            Tolak
                        </button>
                        <button
                            type="button"
                            class="px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black"
                            @click="respondInvite(inv.token, 'accept')"
                        >
                            Terima
                        </button>
                    </div>
                </div>
            </div>
        </section>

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
                :class="openDropdowns.includes(acc.id) ? 'rounded-t-3xl rounded-b-none shadow-xl !bg-white' : 'rounded-3xl shadow-sm'"
                :style="openDropdowns.includes(acc.id) ? { zIndex: 25 + openDropdowns.indexOf(acc.id) } : undefined"
                class="glass-card relative p-6 flex flex-col justify-between gap-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-lg font-black text-slate-800">{{ acc.nama_buku }}</h3>
                            <span
                                v-if="!isOwner(acc)"
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-indigo-100 text-indigo-700"
                            >
                                {{ acc.access_role }} · Dari {{ acc.owner_name }}
                            </span>
                            <span
                                v-else-if="(acc.members || []).length > 1"
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-700"
                            >
                                Bersama ({{ acc.members.length }} org)
                            </span>
                        </div>
                        <p class="text-2xl font-black text-indigo-600 mt-1">{{ formatIDR(acc.saldo_saat_ini) }}</p>
                        <p class="text-[11px] text-slate-400 font-semibold mt-1">
                            Saldo awal {{ formatIDR(acc.saldo_awal) }} · Dibuat {{ formatDateID(acc.created_at) }}
                            <template v-if="acc.updated_at"> · Diubah {{ formatDateID(acc.updated_at) }}</template>
                        </p>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <!-- <button
                            type="button"
                            title="Bagikan / Anggota Buku"
                            class="p-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700"
                            @click="openShareModal(acc)"
                        >
                            <Users class="w-4 h-4" />
                        </button> -->
                        <button
                            v-if="canEditBook(acc)"
                            type="button"
                            title="Tambah Anggaran"
                            class="p-2.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-600"
                            @click="openCreateBudget(acc)"
                        >
                            <Plus class="w-4 h-4" />
                        </button>
                        <button
                            v-if="isOwner(acc)"
                            type="button"
                            title="Edit Buku"
                            class="p-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700"
                            @click="openEditBook(acc)"
                        >
                            <Pencil class="w-4 h-4" />
                        </button>
                        <button
                            v-if="isOwner(acc)"
                            type="button"
                            title="Hapus Buku"
                            class="p-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600"
                            @click="deleteBook(acc)"
                        >
                            <Trash2 class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <!-- Accordion Trigger Alokasi Anggaran Bulan Ini -->
                <div class="border-t border-slate-100 pt-3">
                    <button
                        type="button"
                        :aria-expanded="openDropdowns.includes(acc.id)"
                        class="w-full flex items-center justify-between text-xs font-black uppercase tracking-wider text-slate-600 py-1.5"
                        @click="toggleDropdown(acc.id)"
                    >
                        <span>Alokasi Anggaran Bulan Ini ({{ (acc.budgets || []).length }})</span>
                        <ChevronDown
                            :class="openDropdowns.includes(acc.id) ? 'rotate-180' : ''"
                            class="w-4 h-4 transition-transform"
                        />
                    </button>
                </div>

                <!-- Floating Dropdown Overlay (menimpa box lain tanpa mengubah tinggi box lain) -->
                <div
                    v-if="openDropdowns.includes(acc.id)"
                    class="absolute -inset-x-[1px] top-full -mt-[1px] bg-white rounded-b-3xl border border-t-0 border-slate-200 shadow-2xl px-6 pb-6 pt-2 space-y-2.5 max-h-80 overflow-y-auto chat-scroll"
                >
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

                            <div v-if="canEditBook(acc)" class="flex items-center gap-1 shrink-0">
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
            </article>
        </div>

        <section v-if="incomes.length > 0" class="glass-card rounded-3xl p-6 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-black text-slate-800 flex items-center gap-2">
                    <Coins class="w-4 h-4 text-emerald-600" />
                    <span>Riwayat Pemasukan Terbaru</span>
                </h2>
                <span class="text-[11px] font-bold text-slate-400">{{ incomes.length }} catatan</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Tanggal</th>
                            <th class="px-3 py-2">Buku Tabungan</th>
                            <th class="px-3 py-2">Mode</th>
                            <th class="px-3 py-2">Keterangan</th>
                            <th class="px-3 py-2">Oleh</th>
                            <th class="px-3 py-2 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="inc in incomes.slice(0, 10)" :key="inc.id">
                            <td class="px-3 py-2.5 whitespace-nowrap text-slate-600 font-semibold">{{ formatDateID(inc.tanggal_pemasukan) }}</td>
                            <td class="px-3 py-2.5 font-black text-slate-800">{{ inc.nama_buku }}</td>
                            <td class="px-3 py-2.5">
                                <span
                                    :class="inc.mode_input === 'otomatis' ? 'bg-indigo-100 text-indigo-700' : 'bg-emerald-100 text-emerald-700'"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase"
                                >
                                    {{ inc.mode_input === 'otomatis' ? (inc.jadwal_otomatis === 'bulanan' ? 'Otomatis Bulanan' : 'Otomatis') : 'Manual' }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">{{ inc.keterangan }}</td>
                            <td class="px-3 py-2.5 text-slate-500">{{ inc.creator_name }}</td>
                            <td class="px-3 py-2.5 text-right font-black text-emerald-600 whitespace-nowrap">+{{ formatIDR(inc.nominal) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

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

        <IncomeBatchModal
            :open="incomeModalOpen"
            :accounts="accounts"
            @close="incomeModalOpen = false"
        />

        <BookShareModal
            :open="shareModalOpen"
            :book="accounts.find((a) => a.id === targetBookForShare?.id) || targetBookForShare"
            @close="shareModalOpen = false"
        />
    </div>
</template>
