<script setup>
import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from 'lucide-vue-next';
import { useToastBus } from '../Composables/useToastBus';

const page = usePage();
const { toasts, pushToast, dismissToast } = useToastBus();

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) return;
        if (flash.success) pushToast(flash.success, 'success');
        if (flash.error) pushToast(flash.error, 'error', 4500);
        if (flash.warning) pushToast(flash.warning, 'warning', 4500);
        if (flash.info) pushToast(flash.info, 'info');
        if (Array.isArray(flash.new_notifications)) {
            flash.new_notifications.forEach((n) => {
                if (n?.judul || n?.pesan) {
                    pushToast(`${n.judul ? n.judul + ': ' : ''}${n.pesan || ''}`, 'warning', 5000);
                }
            });
        }
    },
    { deep: true, immediate: true }
);

function badgeClasses(type) {
    if (type === 'success') return 'bg-emerald-600 text-white border-emerald-500';
    if (type === 'error') return 'bg-rose-600 text-white border-rose-500';
    if (type === 'warning') return 'bg-amber-500 text-white border-amber-400';
    return 'bg-slate-800 text-white border-slate-700';
}
</script>

<template>
    <div
        v-if="toasts.length > 0"
        class="fixed top-4 right-4 md:top-6 md:right-6 z-[70] flex flex-col gap-2 max-w-sm w-[calc(100vw-2rem)] pointer-events-none"
    >
        <div
            v-for="t in toasts"
            :key="t.id"
            :class="badgeClasses(t.type)"
            class="pointer-events-auto flex items-start gap-3 px-4 py-3 rounded-2xl shadow-xl border text-sm font-bold transition-all"
        >
            <CheckCircle2 v-if="t.type === 'success'" class="w-5 h-5 shrink-0 mt-0.5" />
            <AlertCircle v-else-if="t.type === 'error'" class="w-5 h-5 shrink-0 mt-0.5" />
            <AlertTriangle v-else-if="t.type === 'warning'" class="w-5 h-5 shrink-0 mt-0.5" />
            <Info v-else class="w-5 h-5 shrink-0 mt-0.5" />
            <span class="flex-1 leading-snug">{{ t.message }}</span>
            <button
                type="button"
                class="opacity-75 hover:opacity-100 p-0.5"
                @click="dismissToast(t.id)"
            >
                <X class="w-4 h-4" />
            </button>
        </div>
    </div>
</template>
