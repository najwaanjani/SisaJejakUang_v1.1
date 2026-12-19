<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ScrollText } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import { formatDateTimeID } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

defineProps({
    logs: {
        type: Object,
        required: true,
    },
});

function formatPageLabel(label) {
    const raw = String(label || '');
    if (raw.includes('Previous')) return '« Sebelumnya';
    if (raw.includes('Next')) return 'Berikutnya »';
    return raw;
}
</script>

<template>
    <Head title="Log Sistem" />

    <div class="space-y-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Log Audit Sistem</h1>
            <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                Rekam jejak autentikasi, mutasi data keuangan, chat, dan tindakan administratif.
            </p>
        </div>

        <div class="glass-card rounded-3xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-[11px] font-black uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-4">Waktu</th>
                            <th class="px-6 py-4">Aktor</th>
                            <th class="px-6 py-4">Aktivitas</th>
                            <th class="px-6 py-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!logs.data || logs.data.length === 0">
                            <td colspan="4" class="px-6 py-10 text-center text-xs text-slate-400">
                                <ScrollText class="w-8 h-8 mx-auto mb-2 text-slate-300" />
                                Belum ada log sistem tercatat.
                            </td>
                        </tr>
                        <tr v-for="log in logs.data" :key="log.id" class="hover:bg-slate-50/70">
                            <td class="px-6 py-3.5 text-xs text-slate-400 font-semibold whitespace-nowrap">
                                {{ formatDateTimeID(log.created_at) }}
                            </td>
                            <td class="px-6 py-3.5 font-bold text-slate-700">{{ log.actor }}</td>
                            <td class="px-6 py-3.5 text-slate-600 font-medium">{{ log.action }}</td>
                            <td class="px-6 py-3.5 text-center">
                                <span
                                    :class="log.status === 'failed'
                                        ? 'bg-rose-50 text-rose-600 border-rose-200'
                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase border"
                                >
                                    {{ log.status }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="logs.links && logs.links.length > 3"
                class="px-6 py-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs"
            >
                <span class="font-semibold text-slate-500">
                    Menampilkan {{ logs.from || 0 }}–{{ logs.to || 0 }} dari {{ logs.total || 0 }} log
                </span>
                <div class="flex flex-wrap items-center gap-1.5">
                    <template v-for="(link, idx) in logs.links" :key="idx">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            :class="link.active
                                ? 'bg-indigo-600 text-white border-indigo-600'
                                : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                            class="px-3 py-1.5 rounded-xl border font-bold"
                            preserve-scroll
                        >
                            {{ formatPageLabel(link.label) }}
                        </Link>
                        <span
                            v-else
                            class="px-3 py-1.5 rounded-xl border border-slate-100 text-slate-300 font-bold"
                        >
                            {{ formatPageLabel(link.label) }}
                        </span>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
