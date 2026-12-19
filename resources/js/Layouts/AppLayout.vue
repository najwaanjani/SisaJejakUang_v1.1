<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Bell,
    BookOpen,
    CalendarRange,
    Download,
    FolderKanban,
    LayoutDashboard,
    LogOut,
    MessageSquare,
    Plus,
    ScrollText,
    Settings,
    Users,
    Wallet,
} from 'lucide-vue-next';
import ToastBanner from '../Components/ToastBanner.vue';
import UserChatWidget from '../Components/UserChatWidget.vue';
import { useChatPolling } from '../Composables/useChatPolling';
import { triggerQuickTransactionModal } from '../Composables/useQuickTransactionModal';

const page = usePage();
const { totalAdminUnread } = useChatPolling();

const user = computed(() => page.props.auth?.user || null);
const currentUrl = computed(() => String(page.url || '/dashboard'));
const isAdminUser = computed(() => user.value?.role === 'admin');
const isAdminRoute = computed(() => currentUrl.value.startsWith('/admin'));
const unreadNotifications = computed(() => Number(page.props.badges?.unread_notifications || 0));

const userMenu = [
    { href: '/dashboard', label: 'Beranda', mobileLabel: 'Beranda', icon: LayoutDashboard },
    { href: '/accounts', label: 'Buku Tabungan', mobileLabel: 'Anggaran', icon: Wallet },
    { href: '/transactions', label: 'Transaksi & Kalender', mobileLabel: 'Transaksi', icon: CalendarRange },
    { href: '/notifications', label: 'Notifikasi', mobileLabel: 'Notifikasi', icon: Bell, badgeKey: 'notif' },
    { href: '/settings', label: 'Pengaturan Akun', mobileLabel: 'Akun', icon: Settings },
];

const adminMenu = [
    { href: '/admin/dashboard', label: 'Dashboard Admin', mobileLabel: 'Dashboard', icon: LayoutDashboard, inMobile: true },
    { href: '/admin/chats', label: 'Chat Pengguna', mobileLabel: 'Chat', icon: MessageSquare, badgeKey: 'admin_chat', inMobile: false },
    { href: '/admin/categories', label: 'Kategori Master', mobileLabel: 'Kategori', icon: FolderKanban, inMobile: true },
    { href: '/admin/users', label: 'Audit Pengguna', mobileLabel: 'Pengguna', icon: Users, inMobile: true },
    { href: '/admin/logs', label: 'Log Sistem', mobileLabel: 'Log', icon: ScrollText, inMobile: true },
    { href: '/admin/guide', label: 'Panduan Admin', mobileLabel: 'Panduan', icon: BookOpen, inMobile: false },
    { href: '/admin/settings', label: 'Pengaturan Admin', mobileLabel: 'Akun', icon: Settings, inMobile: true },
];

const activeMenu = computed(() => (isAdminRoute.value ? adminMenu : userMenu));
const mobileNavItems = computed(() => (isAdminRoute.value ? adminMenu.filter((m) => m.inMobile) : userMenu));

function isActive(href) {
    const clean = currentUrl.value.split('?')[0];
    if (href === '/admin/settings' && clean === '/admin/guide') {
        return true;
    }
    return clean === href || clean.startsWith(href + '/');
}

function getBadgeCount(badgeKey) {
    if (badgeKey === 'notif') return unreadNotifications.value;
    if (badgeKey === 'admin_chat') return totalAdminUnread.value;
    return 0;
}

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Double-Pane Sidebar Desktop & Tablet (md+) -->
        <aside class="hidden md:flex fixed inset-y-0 left-0 z-40">
            <!-- Pane 1: Dock Ikon -->
            <div class="w-16 lg:w-20 bg-indigo-600 text-white flex flex-col items-center py-5 justify-between shadow-lg">
                <div class="flex flex-col items-center gap-3 w-full">
                    <Link
                        :href="isAdminRoute ? '/admin/dashboard' : '/dashboard'"
                        class="w-11 h-11 rounded-2xl bg-white/15 hover:bg-white/25 flex items-center justify-center transition-colors mb-2"
                        title="SisaJejakUang"
                    >
                        <Wallet class="w-6 h-6" />
                    </Link>

                    <Link
                        v-for="item in activeMenu"
                        :key="item.href"
                        :href="item.href"
                        :title="item.label"
                        :class="isActive(item.href)
                            ? 'bg-white text-indigo-600 shadow-md'
                            : 'text-indigo-100 hover:bg-white/15'"
                        class="relative w-11 h-11 rounded-2xl flex items-center justify-center transition-all"
                    >
                        <component :is="item.icon" class="w-5 h-5" />
                        <span
                            v-if="item.badgeKey && getBadgeCount(item.badgeKey) > 0"
                            class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center border-2 border-indigo-600"
                        >
                            {{ getBadgeCount(item.badgeKey) > 99 ? '99+' : getBadgeCount(item.badgeKey) }}
                        </span>
                    </Link>
                </div>

                <div class="flex flex-col items-center gap-2.5 w-full">
                    <Link
                        v-if="isAdminUser"
                        :href="isAdminRoute ? '/dashboard' : '/admin/dashboard'"
                        :title="isAdminRoute ? 'Beralih ke Mode Pengguna' : 'Beralih ke Mode Admin'"
                        class="w-11 h-11 rounded-2xl bg-indigo-500/60 hover:bg-indigo-500 text-white flex items-center justify-center transition-colors"
                    >
                        <ArrowLeftRight class="w-5 h-5" />
                    </Link>

                    <button
                        type="button"
                        title="Keluar"
                        class="w-11 h-11 rounded-2xl text-indigo-100 hover:bg-rose-500 hover:text-white flex items-center justify-center transition-colors"
                        @click="logout"
                    >
                        <LogOut class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <!-- Pane 2: Sub-menu & Action Button -->
            <div class="w-60 bg-white border-r border-slate-200 flex flex-col justify-between p-5">
                <div>
                    <div class="mb-6">
                        <p class="text-[11px] font-black uppercase tracking-widest text-indigo-600">
                            {{ isAdminRoute ? 'Administrator' : 'Keuangan Pribadi' }}
                        </p>
                        <h2 class="text-lg font-black text-slate-800 mt-0.5">
                            {{ isAdminRoute ? 'Menu Admin' : 'Menu Pengguna' }}
                        </h2>
                        <p v-if="user" class="text-xs text-slate-400 font-semibold truncate mt-0.5">
                            {{ user.name }}
                        </p>
                    </div>

                    <nav class="space-y-1.5">
                        <Link
                            v-for="item in activeMenu"
                            :key="`nav-${item.href}`"
                            :href="item.href"
                            :class="isActive(item.href)
                                ? 'bg-indigo-50 text-indigo-700 font-black'
                                : 'text-slate-600 hover:bg-slate-50 font-semibold'"
                            class="flex items-center justify-between px-3.5 py-2.5 rounded-2xl text-sm transition-colors"
                        >
                            <span class="flex items-center gap-3">
                                <component :is="item.icon" class="w-4 h-4 shrink-0" />
                                <span>{{ item.label }}</span>
                            </span>
                            <span
                                v-if="item.badgeKey && getBadgeCount(item.badgeKey) > 0"
                                class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black"
                            >
                                {{ getBadgeCount(item.badgeKey) > 99 ? '99+' : getBadgeCount(item.badgeKey) }}
                            </span>
                        </Link>
                    </nav>
                </div>

                <div class="space-y-2.5 pt-4 border-t border-slate-100">
                    <Link
                        v-if="isAdminUser"
                        :href="isAdminRoute ? '/dashboard' : '/admin/dashboard'"
                        class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-2xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors"
                    >
                        <ArrowLeftRight class="w-4 h-4 text-indigo-600" />
                        <span>{{ isAdminRoute ? 'Ke Mode Pengguna' : 'Ke Mode Admin' }}</span>
                    </Link>

                    <a
                        v-if="isAdminRoute"
                        href="/admin/export-sql"
                        class="w-full flex items-center justify-center gap-2 px-4 py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100 transition-colors"
                    >
                        <Download class="w-4 h-4" />
                        <span>Ekspor SQL</span>
                    </a>

                    <button
                        v-else
                        type="button"
                        class="w-full flex items-center justify-center gap-2 px-4 py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100 transition-colors"
                        @click="triggerQuickTransactionModal"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Catat Pengeluaran</span>
                    </button>
                </div>
            </div>
        </aside>

        <!-- Header Mobile (< 768px) -->
        <header class="md:hidden sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-slate-200 px-4 py-3 flex items-center justify-between gap-2">
            <div>
                <h1 class="text-base font-black text-slate-800 leading-tight">SisaJejakUang</h1>
                <p class="text-[11px] font-bold text-indigo-600">
                    {{ isAdminRoute ? 'Mode Admin' : 'Mode Pengguna' }}
                </p>
            </div>

            <div v-if="isAdminRoute" class="flex items-center gap-1.5">
                <Link
                    href="/admin/chats"
                    class="relative min-h-[40px] px-2.5 rounded-xl bg-indigo-50 text-indigo-700 text-xs font-bold inline-flex items-center gap-1"
                >
                    <MessageSquare class="w-4 h-4" />
                    <span>Chat</span>
                    <span
                        v-if="totalAdminUnread > 0"
                        id="mobile-admin-chat-badge"
                        class="px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black leading-none"
                    >
                        {{ totalAdminUnread > 99 ? '99+' : totalAdminUnread }}
                    </span>
                </Link>
                <a
                    href="/admin/export-sql"
                    class="min-h-[40px] px-2.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold inline-flex items-center gap-1"
                >
                    <Download class="w-4 h-4" />
                    <span>SQL</span>
                </a>
                <Link
                    href="/dashboard"
                    class="min-h-[40px] px-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold inline-flex items-center"
                >
                    Ke User
                </Link>
            </div>

            <div v-else-if="isAdminUser" class="flex items-center gap-2">
                <Link
                    href="/admin/dashboard"
                    class="min-h-[40px] px-3 rounded-xl bg-indigo-600 text-white text-xs font-bold inline-flex items-center gap-1.5"
                >
                    <ArrowLeftRight class="w-3.5 h-3.5" />
                    <span>Ke Admin</span>
                </Link>
            </div>
        </header>

        <!-- Konten Utama -->
        <main class="md:pl-[19rem] lg:pl-[20rem] pb-24 md:pb-10">
            <div class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 page-content">
                <slot />
            </div>
        </main>

        <!-- Mobile FAB + (User Mode Only) -->
        <button
            v-if="!isAdminRoute"
            type="button"
            title="Catat Pengeluaran Cepat"
            class="md:hidden fixed bottom-20 right-4 z-40 w-14 h-14 min-h-[44px] rounded-full bg-indigo-600 hover:bg-indigo-700 text-white shadow-xl flex items-center justify-center active:scale-95 transition-transform"
            @click="triggerQuickTransactionModal"
        >
            <Plus class="w-6 h-6" />
        </button>

        <!-- Mobile Bottom Navigation (5 Slots) -->
        <nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-slate-200 grid grid-cols-5">
            <Link
                v-for="item in mobileNavItems"
                :key="`mob-${item.href}`"
                :href="item.href"
                :class="isActive(item.href) ? 'text-indigo-600 font-black' : 'text-slate-500 font-semibold'"
                class="relative min-h-[56px] min-w-[44px] flex flex-col items-center justify-center gap-0.5 text-[10px] py-1.5"
            >
                <div class="relative">
                    <component :is="item.icon" class="w-5 h-5" />
                    <span
                        v-if="item.badgeKey && getBadgeCount(item.badgeKey) > 0"
                        class="absolute -top-1.5 -right-2 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center"
                    >
                        {{ getBadgeCount(item.badgeKey) > 9 ? '9+' : getBadgeCount(item.badgeKey) }}
                    </span>
                </div>
                <span class="truncate max-w-[60px]">{{ item.mobileLabel }}</span>
            </Link>
        </nav>

        <ToastBanner />
        <UserChatWidget />
    </div>
</template>
