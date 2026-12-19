<script setup>
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Tag, X } from 'lucide-vue-next';

const props = defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
});

const form = useForm({
    nama_kategori: '',
});

const customCategories = computed(() =>
    (props.categories || []).filter((c) => c.jenis_kategori === 'kustom')
);

const masterCategories = computed(() =>
    (props.categories || []).filter((c) => c.jenis_kategori !== 'kustom')
);

function submit() {
    form.post('/categories', {
        preserveScroll: true,
        onSuccess: () => form.reset('nama_kategori'),
    });
}

function removeCategory(c) {
    if (!confirm(`Hapus kategori kustom "${c.nama_kategori}"?`)) return;
    router.delete(`/categories/${c.id}`, { preserveScroll: true });
}
</script>

<template>
    <section class="glass-card rounded-3xl p-6 shadow-sm space-y-4">
        <div>
            <h2 class="text-base font-black text-slate-800 flex items-center gap-2">
                <Tag class="w-4 h-4 text-indigo-600" />
                <span>Kategori Pengeluaran</span>
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Tambahkan kategori kustom Anda sendiri selain kategori bawaan sistem.
            </p>
        </div>

        <form class="flex gap-2" @submit.prevent="submit">
            <input
                v-model="form.nama_kategori"
                type="text"
                required
                placeholder="Nama kategori baru..."
                class="flex-1 px-3.5 py-2.5 rounded-2xl border border-slate-200 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
            <button
                type="submit"
                :disabled="form.processing"
                class="px-4 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-black inline-flex items-center gap-1.5 shrink-0"
            >
                <Plus class="w-4 h-4" />
                <span>Tambah</span>
            </button>
        </form>
        <p v-if="form.errors.nama_kategori" class="text-xs text-rose-600 font-semibold">
            {{ form.errors.nama_kategori }}
        </p>

        <div class="space-y-2.5">
            <div>
                <p class="text-[11px] font-black uppercase tracking-wider text-slate-400 mb-1.5">Kategori Kustom Anda</p>
                <div v-if="customCategories.length === 0" class="text-xs text-slate-400 italic">
                    Belum ada kategori kustom.
                </div>
                <div v-else class="flex flex-wrap gap-1.5">
                    <span
                        v-for="c in customCategories"
                        :key="c.id"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold"
                    >
                        <span>{{ c.nama_kategori }}</span>
                        <button
                            type="button"
                            title="Hapus Kategori"
                            class="hover:text-rose-600 rounded-full p-0.5"
                            @click="removeCategory(c)"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </span>
                </div>
            </div>

            <div v-if="masterCategories.length > 0" class="pt-1">
                <p class="text-[11px] font-black uppercase tracking-wider text-slate-400 mb-1.5">Kategori Bawaan</p>
                <div class="flex flex-wrap gap-1.5">
                    <span
                        v-for="c in masterCategories"
                        :key="c.id"
                        class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold"
                    >
                        {{ c.nama_kategori }}
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>
