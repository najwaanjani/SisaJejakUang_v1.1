<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { FolderKanban, Plus, Trash2 } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
});

const form = useForm({
    nama_kategori: '',
});

function submit() {
    form.post('/admin/categories', {
        preserveScroll: true,
        onSuccess: () => form.reset('nama_kategori'),
    });
}

function removeCategory(c) {
    if (!confirm(`Hapus kategori "${c.nama_kategori}"?`)) return;
    router.delete(`/admin/categories/${c.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Kategori Master" />

    <div class="space-y-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Manajemen Kategori Master</h1>
            <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                Tambah kategori global untuk semua pengguna atau kelola daftar kategori yang ada.
            </p>
        </div>

        <form class="glass-card rounded-3xl p-6 shadow-sm flex flex-col sm:flex-row gap-3 items-stretch sm:items-end" @submit.prevent="submit">
            <div class="flex-1">
                <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                    Nama Kategori Master Baru
                </label>
                <input
                    v-model="form.nama_kategori"
                    type="text"
                    required
                    placeholder="Contoh: Pendidikan / Asuransi"
                    class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
                <p v-if="form.errors.nama_kategori" class="text-xs text-rose-600 font-semibold mt-1">
                    {{ form.errors.nama_kategori }}
                </p>
            </div>
            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-black h-[42px]"
            >
                <Plus class="w-4 h-4" />
                <span>Tambah Master</span>
            </button>
        </form>

        <div class="glass-card rounded-3xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-[11px] font-black uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-4">Nama Kategori</th>
                            <th class="px-6 py-4">Jenis</th>
                            <th class="px-6 py-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="categories.length === 0">
                            <td colspan="3" class="px-6 py-8 text-center text-xs text-slate-400">
                                Belum ada kategori.
                            </td>
                        </tr>
                        <tr v-for="c in categories" :key="c.id" class="hover:bg-slate-50/70">
                            <td class="px-6 py-3.5 font-bold text-slate-800 flex items-center gap-2">
                                <FolderKanban class="w-4 h-4 text-indigo-500" />
                                <span>{{ c.nama_kategori }}</span>
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    :class="c.jenis_kategori === 'master'
                                        ? 'bg-indigo-100 text-indigo-700'
                                        : 'bg-slate-100 text-slate-600'"
                                    class="category-tag"
                                >
                                    {{ c.jenis_kategori }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold"
                                    @click="removeCategory(c)"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                    <span>Hapus</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
