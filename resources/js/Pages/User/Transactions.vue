<script setup>
import { onMounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import CustomCategoriesCard from '../../Components/Transactions/CustomCategoriesCard.vue';
import GeneralLedgerCard from '../../Components/Transactions/GeneralLedgerCard.vue';
import ExpenseCalendarCard from '../../Components/Calendar/ExpenseCalendarCard.vue';
import CalendarDayModal from '../../Components/Calendar/CalendarDayModal.vue';
import SnapshotSummaryModal from '../../Components/Calendar/SnapshotSummaryModal.vue';
import TransactionFormModal from '../../Components/Transactions/TransactionFormModal.vue';
import ReceiptPreviewModal from '../../Components/ReceiptPreviewModal.vue';
import { useQuickTransactionModal } from '../../Composables/useQuickTransactionModal';

defineOptions({ layout: AppLayout });

const props = defineProps({
    calendar: {
        type: Object,
        required: true,
    },
    accounts: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    transactions: {
        type: Array,
        default: () => [],
    },
    incomes: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const page = usePage();
const { openCreateNonce } = useQuickTransactionModal();

const activeDay = ref(null);
const snapshotOpen = ref(false);
const trxModalOpen = ref(false);
const editingTrx = ref(null);
const prefillDate = ref(null);
const receiptTrx = ref(null);

function openCreateModal(dateOverride = null) {
    editingTrx.value = null;
    prefillDate.value = dateOverride;
    trxModalOpen.value = true;
}

function openEditModal(trx) {
    editingTrx.value = trx;
    prefillDate.value = null;
    trxModalOpen.value = true;
}

function handleSubmitted(submittedMonth) {
    const activeMonth = props.calendar?.periode;
    if (submittedMonth && activeMonth && submittedMonth !== activeMonth) {
        router.get(
            '/transactions',
            { month: submittedMonth },
            { preserveState: true, preserveScroll: true, only: ['calendar', 'filters'] }
        );
    }
}

watch(openCreateNonce, () => {
    openCreateModal(null);
});

onMounted(() => {
    const urlStr = String(page.url || '');
    if (urlStr.includes('create=1')) {
        openCreateModal(null);
    }
});
</script>

<template>
    <Head title="Transaksi & Kalender" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Transaksi & Kalender</h1>
                <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                    Kalender pengeluaran harian interaktif, pencatatan backdate, kategori kustom, dan neraca buku besar Excel & CSV.
                </p>
            </div>

            <button
                type="button"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100"
                @click="openCreateModal(null)"
            >
                <Plus class="w-4 h-4" />
                <span>Catat Pengeluaran</span>
            </button>
        </div>

        <!-- Grid Atas: Kategori Kustom & Neraca Buku Besar -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <CustomCategoriesCard :categories="categories" />
            <GeneralLedgerCard
                :accounts="accounts"
                :transactions="transactions"
                :incomes="incomes"
                @view-receipt="(t) => (receiptTrx = t)"
            />
        </div>

        <!-- Kalender Pengeluaran Bulanan -->
        <ExpenseCalendarCard
            :calendar="calendar"
            @open-day="(d) => (activeDay = d)"
            @open-snapshot="snapshotOpen = true"
        />

        <!-- Bottom Sheet Rincian Harian -->
        <CalendarDayModal
            :day="activeDay"
            :calendar="calendar"
            :accounts="accounts"
            @close="activeDay = null"
            @add-for-day="(d) => openCreateModal(d)"
            @edit-trx="(t) => openEditModal(t)"
            @view-receipt="(t) => (receiptTrx = t)"
        />

        <!-- Snapshot Skor Bulan Lampau -->
        <SnapshotSummaryModal
            :open="snapshotOpen"
            :periode="calendar.periode"
            :skor-bulan="calendar.skor_bulan"
            @close="snapshotOpen = false"
        />

        <!-- Modal Tambah / Edit Transaksi Backdate -->
        <TransactionFormModal
            :open="trxModalOpen"
            :accounts="accounts"
            :categories="categories"
            :transaction="editingTrx"
            :prefill-date="prefillDate"
            @close="trxModalOpen = false"
            @submitted="handleSubmitted"
        />

        <!-- Modal Lihat Struk -->
        <ReceiptPreviewModal
            :transaction="receiptTrx"
            @close="receiptTrx = null"
        />
    </div>
</template>
