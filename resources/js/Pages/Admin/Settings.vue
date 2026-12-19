<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeftRight, BookOpen } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import AccountSettingsForm from '../../Components/AccountSettingsForm.vue';

defineOptions({ layout: AppLayout });
</script>

<template>
    <Head title="Pengaturan Admin" />

    <div class="space-y-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Pengaturan Administrator</h1>
            <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                Kelola profil admin, akses panduan penggunaan, atau beralih ke Mode Pengguna.
            </p>
        </div>

        <div class="glass-card rounded-3xl p-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-black text-slate-800">Akses Cepat Administrasi</h3>
                <p class="text-xs text-slate-500">Buka dokumentasi operasional admin atau pindah mode tampilan.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    href="/admin/guide"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-black"
                >
                    <BookOpen class="w-4 h-4" />
                    <span>Buka Panduan Admin</span>
                </Link>
                <Link
                    href="/dashboard"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-black"
                >
                    <ArrowLeftRight class="w-4 h-4" />
                    <span>Beralih ke Mode User</span>
                </Link>
            </div>
        </div>

        <AccountSettingsForm />
    </div>
</template>
