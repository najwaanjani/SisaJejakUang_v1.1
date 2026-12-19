<script setup>
import { Head, router } from '@inertiajs/vue3';
import { Bell, CheckCheck, Trash2 } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import { formatDateTimeID } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

defineProps({
    notifications: {
        type: Array,
        default: () => [],
    },
});

function markRead(n) {
    if (Number(n.dibaca) === 1) return;
    router.post(`/notifications/${n.id}/read`, {}, { preserveScroll: true });
}

function markAllRead() {
    router.post('/notifications/read-all', {}, { preserveScroll: true });
}

function removeNotif(n) {
    router.delete(`/notifications/${n.id}`, { preserveScroll: true });
}

function typeBadge(jenis) {
    if (jenis === 'BUDGET_100' || jenis === 'BUDGET_KRITIS') {
        return 'bg-rose-100 text-rose-700 border-rose-200';
    }
    if (jenis === 'BUDGET_80' || jenis === 'BUDGET_WASPADA') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-indigo-100 text-indigo-700 border-indigo-200';
}
</script>

<template>
    <Head title="Notifikasi" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Pusat Notifikasi</h1>
                <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                    Peringatan otomatis saat pemakaian anggaran mencapai 80%, 100%, waspada, atau kritis.
                </p>
            </div>
            <button
                v-if="notifications.length > 0"
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-sm"
                @click="markAllRead"
            >
                <CheckCheck class="w-4 h-4" />
                <span>Tandai Semua Dibaca</span>
            </button>
        </div>

        <div v-if="notifications.length === 0" class="glass-card rounded-3xl p-10 text-center space-y-2">
            <Bell class="w-10 h-10 text-slate-300 mx-auto" />
            <p class="text-sm font-black text-slate-700">Belum Ada Notifikasi</p>
            <p class="text-xs text-slate-400">Semua pemakaian anggaran Anda masih berada dalam batas aman.</p>
        </div>

        <div v-else class="space-y-3">
            <div
                v-for="n in notifications"
                :key="n.id"
                :class="Number(n.dibaca) === 0 ? 'bg-white border-indigo-200 shadow-sm' : 'bg-slate-50/80 border-slate-200 opacity-80'"
                class="rounded-3xl border p-5 flex items-start justify-between gap-4 cursor-pointer transition-all hover:shadow-md"
                @click="markRead(n)"
            >
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span :class="typeBadge(n.jenis)" class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase border">
                            {{ n.jenis }}
                        </span>
                        <span
                            v-if="Number(n.dibaca) === 0"
                            class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black uppercase"
                        >
                            Baru
                        </span>
                        <span class="text-[11px] text-slate-400 font-semibold">
                            {{ formatDateTimeID(n.created_at) }}
                        </span>
                    </div>
                    <h3 class="text-sm font-black text-slate-800">{{ n.judul }}</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">{{ n.pesan }}</p>
                </div>

                <button
                    type="button"
                    title="Hapus Notifikasi"
                    class="p-2 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 shrink-0"
                    @click.stop="removeNotif(n)"
                >
                    <Trash2 class="w-4 h-4" />
                </button>
            </div>
        </div>
    </div>
</template>
