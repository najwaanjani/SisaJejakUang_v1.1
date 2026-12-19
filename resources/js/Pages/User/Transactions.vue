<script setup>
import { Head } from '@inertiajs/vue3';
import { CalendarRange } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

defineProps({
    calendar: {
        type: Object,
        default: () => ({}),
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
    filters: {
        type: Object,
        default: () => ({}),
    },
});
</script>

<template>
    <Head title="Transaksi & Kalender" />

    <div class="glass-card rounded-3xl p-8 text-center space-y-3">
        <CalendarRange class="w-10 h-10 text-indigo-600 mx-auto" />
        <h1 class="text-xl font-black text-slate-800">Kalender Pengeluaran & Buku Besar Transaksi</h1>
        <p class="text-xs text-slate-500 max-w-md mx-auto">
            Data backend siap ({{ transactions.length }} transaksi termuat). Antarmuka interaktif Kalender 7x6, Modal Transaksi Backdate, dan Ekspor PDF akan dilengkapi pada Tahap 4.
        </p>
    </div>
</template>
