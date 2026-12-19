<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, BookOpen, Database, MessageSquare, ShieldCheck, Users } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });
</script>

<template>
    <Head title="Panduan Admin" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Panduan Penggunaan Administrator</h1>
                <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                    Referensi operasional sistem SisaJejakUang v2 (Laravel + Inertia Vue 3).
                </p>
            </div>
            <Link
                href="/admin/dashboard"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-2xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-black text-slate-700"
            >
                <ArrowLeft class="w-4 h-4" />
                <span>Kembali ke Dashboard</span>
            </Link>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="glass-card rounded-3xl p-6 space-y-2.5">
                <div class="flex items-center gap-2.5 text-indigo-600">
                    <ShieldCheck class="w-5 h-5" />
                    <h2 class="font-black text-base text-slate-800">1. Skor Kesehatan Finansial v2</h2>
                </div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    <b>Skor Kesehatan Finansial</b> (0–100) dihitung terpusat dari tiga indikator berbobot:
                    <b>Ketahanan Saldo (35%)</b>, <b>Kepatuhan Anggaran (40%)</b>, dan <b>Komposisi 30 Hari (25%)</b>, dilengkapi pelicinan awal bulan, guardrail saldo habis/minus, serta snapshot bulanan beku pada <code>tb_skor_bulanan</code>.
                </p>
            </div>

            <div class="glass-card rounded-3xl p-6 space-y-2.5">
                <div class="flex items-center gap-2.5 text-purple-600">
                    <Users class="w-5 h-5" />
                    <h2 class="font-black text-base text-slate-800">2. Audit Pengguna & Promosi Peran</h2>
                </div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Tabel <b>Audit Pengguna</b> menampilkan lencana peran (<b>Super Admin</b>, <b>Admin</b>, <b>User</b>). Admin biasa dapat melihat ringkasan finansial agregat pengguna, sementara hanya <b>Super Admin</b> yang dapat mengangkat User menjadi Admin.
                </p>
            </div>

            <div class="glass-card rounded-3xl p-6 space-y-2.5">
                <div class="flex items-center gap-2.5 text-emerald-600">
                    <MessageSquare class="w-5 h-5" />
                    <h2 class="font-black text-base text-slate-800">3. Layanan Chat & Dual-Mode</h2>
                </div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Melalui menu <b>Chat Pengguna</b>, admin menerima dan membalas pesan pengguna secara real-time (polling 5 detik). Admin juga dapat beralih ke <b>Mode Pengguna</b> via tombol sakelar di sidebar atau header mobile untuk mencatat transaksi pribadinya sendiri.
                </p>
            </div>

            <div class="glass-card rounded-3xl p-6 space-y-2.5">
                <div class="flex items-center gap-2.5 text-amber-600">
                    <Database class="w-5 h-5" />
                    <h2 class="font-black text-base text-slate-800">4. Ekspor SQL & Kategori Master</h2>
                </div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Tombol <b>Ekspor SQL</b> menghasilkan berkas <code>.sql</code> lengkap dari seluruh <b>11 tabel</b> sistem (termasuk <code>tb_skor_bulanan</code> dan <code>tb_chat_messages</code>). Gunakan menu <b>Kategori Master</b> untuk mengelola kategori bawaan bagi seluruh pengguna.
                </p>
            </div>
        </div>
    </div>
</template>
