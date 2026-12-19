<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AccountSettingsForm from '../../Components/AccountSettingsForm.vue';

defineOptions({ layout: AppLayout });
</script>

<template>
    <Head title="Pengaturan Akun" />

    <div class="space-y-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Pengaturan Akun</h1>
            <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                Kelola informasi profil pengguna dan keamanan sesi akun Anda.
            </p>
        </div>

        <AccountSettingsForm />
    </div>
</template>
