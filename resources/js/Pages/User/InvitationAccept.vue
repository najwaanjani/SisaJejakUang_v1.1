<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, Mail, ShieldCheck, XCircle } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    invitation: {
        type: Object,
        default: null,
    },
    state: {
        type: String,
        default: 'invalid',
    },
    email_mismatch: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();

function accept() {
    if (!props.invitation) return;
    router.post(`/invitations/${props.invitation.token}/accept`);
}

function decline() {
    if (!props.invitation) return;
    router.post(`/invitations/${props.invitation.token}/decline`);
}
</script>

<template>
    <Head title="Undangan Buku Tabungan Bersama" />

    <div class="max-w-xl mx-auto py-8 space-y-5">
        <div class="glass-card rounded-3xl p-6 sm:p-8 shadow-sm space-y-5">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <Mail class="w-6 h-6" />
                </div>
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600">Kolaborasi SisaJejakUang</p>
                    <h1 class="text-xl font-black text-slate-800">Undangan Buku Tabungan Bersama</h1>
                </div>
            </div>

            <div
                v-if="!invitation || state === 'invalid'"
                class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-800 flex items-start gap-2.5"
            >
                <XCircle class="w-5 h-5 text-rose-600 shrink-0" />
                <span>Tautan undangan kolaborasi tidak valid atau tidak ditemukan.</span>
            </div>

            <template v-else>
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2 text-xs">
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500 font-semibold">Buku Tabungan</span>
                        <span class="font-black text-slate-800">{{ invitation.nama_buku }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500 font-semibold">Pengundang</span>
                        <span class="font-bold text-slate-700">{{ invitation.inviter_name }} ({{ invitation.inviter_email }})</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500 font-semibold">Email Diundang</span>
                        <span class="font-bold text-indigo-700">{{ invitation.invitee_email }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500 font-semibold">Peran Akses</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-black uppercase text-[10px]">
                            {{ invitation.role }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500 font-semibold">Berlaku Hingga</span>
                        <span class="font-semibold text-slate-600">{{ invitation.expires_at }}</span>
                    </div>
                </div>

                <div
                    v-if="state !== 'pending'"
                    class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800 flex items-start gap-2.5"
                >
                    <AlertTriangle class="w-5 h-5 text-amber-600 shrink-0" />
                    <span>
                        Status undangan saat ini: <strong class="uppercase">{{ state }}</strong>.
                        Undangan yang sudah diproses atau kedaluwarsa tidak dapat digunakan kembali.
                    </span>
                </div>

                <div
                    v-else-if="email_mismatch"
                    class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-800 flex items-start gap-2.5"
                >
                    <AlertTriangle class="w-5 h-5 text-rose-600 shrink-0" />
                    <span>
                        Anda login sebagai <strong>{{ page.props.auth?.user?.email }}</strong>, sedangkan undangan ini dikirim untuk
                        <strong>{{ invitation.invitee_email }}</strong>. Login dengan email yang sesuai untuk menerima undangan.
                    </span>
                </div>

                <div v-else class="space-y-3">
                    <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800 flex items-start gap-2">
                        <ShieldCheck class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                        <span>
                            {{
                                invitation.role === 'editor'
                                    ? 'Sebagai Editor, Anda dapat mencatat pengeluaran, pemasukan, dan mengelola anggaran buku ini.'
                                    : 'Sebagai Viewer, Anda hanya dapat melihat saldo, anggaran, kalender, dan laporan buku ini.'
                            }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            class="px-4 py-2.5 rounded-2xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-xs font-black"
                            @click="decline"
                        >
                            Tolak Undangan
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100"
                            @click="accept"
                        >
                            <CheckCircle2 class="w-4 h-4" />
                            <span>Terima & Gabung ke Buku</span>
                        </button>
                    </div>
                </div>
            </template>

            <div class="pt-3 border-t border-slate-100 flex justify-between items-center">
                <Link href="/accounts" class="text-xs font-black text-indigo-600 hover:text-indigo-800">
                    ← Kembali ke Buku Tabungan
                </Link>
            </div>
        </div>
    </div>
</template>
