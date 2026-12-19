<script setup>
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, LogOut, Save, Trash2 } from 'lucide-vue-next';

const page = usePage();
const user = computed(() => page.props.auth?.user || {});

const form = useForm({
    name: user.value.name || '',
    email: user.value.email || '',
    password: '',
});

const confirmDeleteOpen = ref(false);
const confirmEmailText = ref('');

function submitUpdate() {
    form.put('/settings/account', {
        preserveScroll: true,
        onSuccess: () => {
            form.password = '';
        },
    });
}

function logout() {
    router.post('/logout');
}

function deleteAccount() {
    router.delete('/settings/account', {
        preserveScroll: true,
        onFinish: () => {
            confirmDeleteOpen.value = false;
            confirmEmailText.value = '';
        },
    });
}
</script>

<template>
    <div class="space-y-6">
        <div class="glass-card rounded-3xl p-6 shadow-sm">
            <h3 class="text-lg font-black text-slate-800">Profil & Keamanan Akun</h3>
            <p class="text-xs text-slate-500 mt-1">
                Perbarui nama tampilan, alamat email, atau ubah kata sandi Anda (kosongkan kata sandi jika tidak ingin mengganti).
            </p>

            <form class="mt-5 space-y-4 max-w-xl" @submit.prevent="submitUpdate">
                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Nama Lengkap
                    </label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.name" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.name }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Email
                    </label>
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.email" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.email }}
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">
                        Kata Sandi Baru (Opsional)
                    </label>
                    <input
                        v-model="form.password"
                        type="password"
                        minlength="6"
                        placeholder="Minimal 6 karakter"
                        class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.password" class="text-xs text-rose-600 font-semibold mt-1">
                        {{ form.errors.password }}
                    </p>
                </div>

                <div class="pt-2 flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-black shadow-sm"
                    >
                        <Save class="w-4 h-4" />
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold"
                        @click="logout"
                    >
                        <LogOut class="w-4 h-4" />
                        <span>Keluar Sesi</span>
                    </button>
                </div>
            </form>
        </div>

        <div class="rounded-3xl p-6 bg-rose-50/70 border border-rose-200 space-y-3">
            <div class="flex items-start gap-3">
                <AlertTriangle class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" />
                <div>
                    <h4 class="text-sm font-black text-rose-800">Zona Berbahaya — Hapus Akun Permanen</h4>
                    <p class="text-xs text-rose-700 mt-1">
                        Seluruh buku tabungan, anggaran, transaksi, skor bulanan, notifikasi, dan riwayat chat akan dihapus permanen. Super Admin terakhir tidak dapat dihapus.
                    </p>
                </div>
            </div>

            <p v-if="$page.props.errors?.form" class="text-xs text-rose-700 font-black">
                {{ $page.props.errors.form }}
            </p>

            <div v-if="!confirmDeleteOpen">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-black"
                    @click="confirmDeleteOpen = true"
                >
                    <Trash2 class="w-4 h-4" />
                    <span>Hapus Akun Permanen</span>
                </button>
            </div>

            <div v-else class="bg-white rounded-2xl p-4 border border-rose-200 space-y-3 max-w-md">
                <p class="text-xs font-bold text-slate-700">
                    Ketik email Anda (<span class="font-black text-rose-600">{{ user.email }}</span>) untuk mengonfirmasi penghapusan permanen:
                </p>
                <input
                    v-model="confirmEmailText"
                    type="email"
                    placeholder="Ketik ulang email Anda"
                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold"
                />
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600"
                        @click="confirmDeleteOpen = false; confirmEmailText = ''"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="confirmEmailText.trim() !== user.email"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-40 text-white text-xs font-black"
                        @click="deleteAccount"
                    >
                        Ya, Hapus Permanen
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
