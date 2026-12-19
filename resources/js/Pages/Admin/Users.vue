<script setup>
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ArrowUpDown, Eye, Search, ShieldPlus } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import UserSummaryModal from '../../Components/Admin/UserSummaryModal.vue';
import { formatIDR } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

const props = defineProps({
    users: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const isSuperAdmin = computed(() => Boolean(page.props.auth?.user?.is_super_admin));

const searchQuery = ref('');
const sortKey = ref('balance');
const sortOrder = ref('desc');
const currentPage = ref(1);
const pageSize = 10;
const selectedUserForSummary = ref(null);

const filteredAndSorted = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const list = (props.users || []).filter(
        (u) =>
            !q ||
            String(u.email || '').toLowerCase().includes(q) ||
            String(u.name || '').toLowerCase().includes(q)
    );

    list.sort((a, b) => {
        if (sortKey.value === 'name') {
            const cmp = String(a.name || '').localeCompare(String(b.name || ''));
            return sortOrder.value === 'asc' ? cmp : -cmp;
        }
        const diff = Number(a.balance || 0) - Number(b.balance || 0);
        return sortOrder.value === 'asc' ? diff : -diff;
    });
    return list;
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredAndSorted.value.length / pageSize)));

const pagedUsers = computed(() => {
    const safePage = Math.min(currentPage.value, totalPages.value);
    const start = (safePage - 1) * pageSize;
    return filteredAndSorted.value.slice(start, start + pageSize);
});

function toggleSort(key) {
    if (sortKey.value === key) {
        sortOrder.value = sortOrder.value === 'desc' ? 'asc' : 'desc';
    } else {
        sortKey.value = key;
        sortOrder.value = key === 'name' ? 'asc' : 'desc';
    }
    currentPage.value = 1;
}

function roleBadge(u) {
    if (Number(u.is_super_admin) === 1) {
        return { label: 'Super Admin', cls: 'bg-purple-100 text-purple-700 border-purple-200' };
    }
    if (u.role === 'admin') {
        return { label: 'Admin', cls: 'bg-indigo-100 text-indigo-700 border-indigo-200' };
    }
    return { label: 'User', cls: 'bg-slate-100 text-slate-600 border-slate-200' };
}

function promoteUser(u) {
    if (!confirm(`Angkat "${u.name}" (${u.email}) menjadi Administrator?`)) return;
    router.post(`/admin/users/${u.id}/promote`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Audit Pengguna" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Audit Pengguna</h1>
                <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                    Pantau saldo, peran, dan ringkasan kesehatan finansial pengguna secara agregat.
                </p>
            </div>

            <div class="relative w-full sm:w-72">
                <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                    v-model="searchQuery"
                    type="search"
                    placeholder="Cari nama atau email..."
                    class="w-full pl-10 pr-4 py-2.5 rounded-2xl border border-slate-200 bg-white text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    @input="currentPage = 1"
                />
            </div>
        </div>

        <div class="glass-card rounded-3xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-[11px] font-black uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-4">
                                <button type="button" class="inline-flex items-center gap-1 hover:text-indigo-600" @click="toggleSort('name')">
                                    <span>Nama</span>
                                    <ArrowUpDown class="w-3.5 h-3.5" />
                                </button>
                            </th>
                            <th class="px-6 py-4">Email</th>
                            <th class="px-6 py-4 text-center">Peran</th>
                            <th class="px-6 py-4 text-right">
                                <button type="button" class="inline-flex items-center gap-1 hover:text-indigo-600" @click="toggleSort('balance')">
                                    <span>Saldo</span>
                                    <ArrowUpDown class="w-3.5 h-3.5" />
                                </button>
                            </th>
                            <th class="px-6 py-4 text-center">Skor</th>
                            <th class="px-6 py-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="pagedUsers.length === 0">
                            <td colspan="6" class="px-6 py-10 text-center text-xs text-slate-400 font-semibold">
                                Tidak ada pengguna yang cocok dengan pencarian.
                            </td>
                        </tr>
                        <tr v-for="u in pagedUsers" :key="u.id" class="hover:bg-slate-50/70">
                            <td class="px-6 py-4 font-bold text-slate-800">{{ u.name }}</td>
                            <td class="px-6 py-4 text-slate-500 font-medium">{{ u.email }}</td>
                            <td class="px-6 py-4 text-center">
                                <span :class="roleBadge(u).cls" class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase border">
                                    {{ roleBadge(u).label }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right font-black text-slate-800 whitespace-nowrap">
                                {{ formatIDR(u.balance) }}
                            </td>
                            <td class="px-6 py-4 text-center font-black">
                                <span v-if="u.health_score !== null" class="text-indigo-600">{{ u.health_score }}</span>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-6 py-4 text-right space-x-1.5 whitespace-nowrap">
                                <button
                                    v-if="u.role === 'user'"
                                    type="button"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 text-xs font-bold"
                                    @click="selectedUserForSummary = u"
                                >
                                    <Eye class="w-3.5 h-3.5" />
                                    <span>Lihat Detail</span>
                                </button>

                                <button
                                    v-if="isSuperAdmin && u.role === 'user'"
                                    type="button"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-black"
                                    @click="promoteUser(u)"
                                >
                                    <ShieldPlus class="w-3.5 h-3.5" />
                                    <span>Jadikan Admin</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="totalPages > 1" class="px-6 py-4 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-500">Halaman {{ currentPage }} dari {{ totalPages }}</span>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="currentPage <= 1"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 font-bold disabled:opacity-40"
                        @click="currentPage -= 1"
                    >
                        Sebelumnya
                    </button>
                    <button
                        type="button"
                        :disabled="currentPage >= totalPages"
                        class="px-3 py-1.5 rounded-xl border border-slate-200 font-bold disabled:opacity-40"
                        @click="currentPage += 1"
                    >
                        Berikutnya
                    </button>
                </div>
            </div>
        </div>

        <UserSummaryModal :user="selectedUserForSummary" @close="selectedUserForSummary = null" />
    </div>
</template>
