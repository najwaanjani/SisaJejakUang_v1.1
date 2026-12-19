<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
    appName: {
        type: String,
        default: 'SisaJejakUang',
    },
});
</script>

<template>
    <Head title="Fondasi Laravel Inertia" />
    <div class="min-h-screen flex items-center justify-center bg-slate-50 p-6">
        <div class="glass-card max-w-md w-full p-8 rounded-3xl shadow-sm text-center space-y-2">
            <h1 class="text-2xl font-black text-indigo-700">{{ appName }}</h1>
            <p class="text-sm text-slate-500">Fondasi Laravel 9 + Inertia + Vue 3 + Tailwind CSS siap.</p>
        </div>
    </div>
</template>
