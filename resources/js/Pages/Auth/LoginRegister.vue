<script setup>
import { ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft, LogIn, UserPlus, Wallet } from 'lucide-vue-next';
import ToastBanner from '../../Components/ToastBanner.vue';

const props = defineProps({
    initialTab: {
        type: String,
        default: 'login',
    },
});

const activeTab = ref(props.initialTab === 'register' ? 'register' : 'login');

watch(
    () => props.initialTab,
    (val) => {
        activeTab.value = val === 'register' ? 'register' : 'login';
    }
);

const loginForm = useForm({
    email: '',
    password: '',
});

const registerForm = useForm({
    name: '',
    email: '',
    password: '',
});

function submitLogin() {
    loginForm.post('/login', {
        onFinish: () => loginForm.reset('password'),
    });
}

function submitRegister() {
    registerForm.post('/register', {
        onSuccess: () => {
            registerForm.reset('password');
            activeTab.value = 'login';
        },
    });
}
</script>

<template>
    <Head :title="activeTab === 'login' ? 'Masuk' : 'Daftar'" />

    <div class="min-h-screen bg-gradient-to-br from-indigo-50 via-white to-slate-100 flex items-center justify-center p-4">
        <div class="w-full max-w-md space-y-6">
            <div class="text-center space-y-2">
                <a
                    href="/"
                    class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 hover:text-indigo-800 mb-2"
                >
                    <ArrowLeft class="w-3.5 h-3.5" />
                    <span>Kembali ke Beranda</span>
                </a>
                <div class="mx-auto w-14 h-14 rounded-3xl bg-indigo-600 text-white shadow-xl shadow-indigo-200 flex items-center justify-center">
                    <Wallet class="w-7 h-7" />
                </div>
                <h1 class="text-2xl font-black text-slate-800 tracking-tight">SisaJejakUang</h1>
                <p class="text-xs font-semibold text-slate-500">
                    Kelola buku tabungan, anggaran bertingkat, dan skor kesehatan finansial Anda.
                </p>
            </div>

            <div class="bg-white rounded-3xl shadow-xl border border-slate-100 overflow-hidden">
                <div class="grid grid-cols-2 bg-slate-100 p-1.5 m-5 rounded-2xl">
                    <button
                        type="button"
                        :class="activeTab === 'login'
                            ? 'bg-white text-indigo-700 shadow-sm font-black'
                            : 'text-slate-500 font-bold hover:text-slate-700'"
                        class="py-2.5 rounded-xl text-xs transition-all"
                        @click="activeTab = 'login'"
                    >
                        Masuk
                    </button>
                    <button
                        type="button"
                        :class="activeTab === 'register'
                            ? 'bg-white text-indigo-700 shadow-sm font-black'
                            : 'text-slate-500 font-bold hover:text-slate-700'"
                        class="py-2.5 rounded-xl text-xs transition-all"
                        @click="activeTab = 'register'"
                    >
                        Daftar Baru
                    </button>
                </div>

                <!-- Login Tab -->
                <form v-if="activeTab === 'login'" class="px-6 pb-6 space-y-4" @submit.prevent="submitLogin">
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Email</label>
                        <input
                            v-model="loginForm.email"
                            type="email"
                            required
                            autofocus
                            placeholder="nama@email.com"
                            class="w-full px-4 py-3 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <p v-if="loginForm.errors.email" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ loginForm.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Password</label>
                        <input
                            v-model="loginForm.password"
                            type="password"
                            required
                            placeholder="••••••••"
                            class="w-full px-4 py-3 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <p v-if="loginForm.errors.password" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ loginForm.errors.password }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="loginForm.processing"
                        class="w-full py-3.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-sm font-black shadow-lg shadow-indigo-100 flex items-center justify-center gap-2 transition-all"
                    >
                        <LogIn class="w-4 h-4" />
                        <span>{{ loginForm.processing ? 'Memproses...' : 'Masuk Sekarang' }}</span>
                    </button>
                </form>

                <!-- Register Tab -->
                <form v-else class="px-6 pb-6 space-y-4" @submit.prevent="submitRegister">
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Nama Lengkap</label>
                        <input
                            v-model="registerForm.name"
                            type="text"
                            required
                            placeholder="Nama Anda"
                            class="w-full px-4 py-3 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <p v-if="registerForm.errors.name" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ registerForm.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Email</label>
                        <input
                            v-model="registerForm.email"
                            type="email"
                            required
                            placeholder="nama@email.com"
                            class="w-full px-4 py-3 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <p v-if="registerForm.errors.email" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ registerForm.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Password</label>
                        <input
                            v-model="registerForm.password"
                            type="password"
                            required
                            minlength="6"
                            placeholder="Minimal 6 karakter"
                            class="w-full px-4 py-3 rounded-2xl border border-slate-200 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <p v-if="registerForm.errors.password" class="text-xs text-rose-600 font-semibold mt-1">
                            {{ registerForm.errors.password }}
                        </p>
                    </div>

                    <p v-if="registerForm.errors.form" class="text-xs text-rose-600 font-bold">
                        {{ registerForm.errors.form }}
                    </p>

                    <button
                        type="submit"
                        :disabled="registerForm.processing"
                        class="w-full py-3.5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-sm font-black shadow-lg shadow-indigo-100 flex items-center justify-center gap-2 transition-all"
                    >
                        <UserPlus class="w-4 h-4" />
                        <span>{{ registerForm.processing ? 'Mendaftarkan...' : 'Buat Akun Pengguna' }}</span>
                    </button>
                </form>
            </div>
        </div>

        <ToastBanner />
    </div>
</template>
