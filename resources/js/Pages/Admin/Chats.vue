<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { MessageSquare, Send, User } from 'lucide-vue-next';
import AppLayout from '../../Layouts/AppLayout.vue';
import { useChatPolling } from '../../Composables/useChatPolling';
import { formatDateTimeID } from '../../Utils/formatters';

defineOptions({ layout: AppLayout });

const props = defineProps({
    conversations: {
        type: Array,
        default: () => [],
    },
});

const {
    adminConversations,
    selectedAdminUserId,
    adminMessages,
    sendingMessage,
    refreshAdminChat,
    sendAdminReply,
} = useChatPolling();

const draft = ref('');
const scrollBox = ref(null);

onMounted(() => {
    if (adminConversations.value.length === 0 && props.conversations.length > 0) {
        adminConversations.value = props.conversations;
    }
    const list = adminConversations.value;
    if (list.length > 0 && !selectedAdminUserId.value) {
        refreshAdminChat(list[0].user_id);
    }
});

const displayConversations = computed(() =>
    adminConversations.value.length > 0 ? adminConversations.value : props.conversations
);

const activeUser = computed(() =>
    displayConversations.value.find((c) => Number(c.user_id) === Number(selectedAdminUserId.value)) || null
);

async function selectConversation(conv) {
    await refreshAdminChat(conv.user_id);
    await scrollToBottom();
}

async function scrollToBottom() {
    await nextTick();
    if (scrollBox.value) {
        scrollBox.value.scrollTop = scrollBox.value.scrollHeight;
    }
}

watch(
    () => adminMessages.value.length,
    () => {
        scrollToBottom();
    }
);

async function submitReply() {
    if (!selectedAdminUserId.value || !draft.value.trim()) return;
    const text = draft.value;
    draft.value = '';
    const ok = await sendAdminReply(selectedAdminUserId.value, text);
    if (!ok) {
        draft.value = text;
    } else {
        await scrollToBottom();
    }
}
</script>

<template>
    <Head title="Chat Pengguna" />

    <div class="space-y-5">
        <div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-800 tracking-tight">Inbox Chat Pengguna</h1>
            <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
                Balas pertanyaan pengguna secara langsung (diperbarui otomatis setiap 5 detik).
            </p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.7fr)] gap-5">
            <!-- Daftar Percakapan -->
            <section class="glass-card rounded-3xl overflow-hidden shadow-sm flex flex-col max-h-[70vh]">
                <div class="px-5 py-4 border-b border-slate-100">
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-500">
                        Percakapan ({{ displayConversations.length }})
                    </h2>
                </div>

                <div v-if="displayConversations.length === 0" class="p-8 text-center text-xs text-slate-400">
                    Belum ada percakapan dari pengguna.
                </div>

                <div v-else class="divide-y divide-slate-100 overflow-y-auto chat-scroll">
                    <button
                        v-for="c in displayConversations"
                        :key="c.user_id"
                        type="button"
                        :class="Number(selectedAdminUserId) === Number(c.user_id)
                            ? 'bg-indigo-50/90 border-l-4 border-indigo-600'
                            : 'hover:bg-slate-50'"
                        class="w-full text-left px-5 py-4 flex items-start justify-between gap-2 transition-colors"
                        @click="selectConversation(c)"
                    >
                        <div class="min-w-0">
                            <p class="font-black text-sm text-slate-800 truncate">{{ c.name }}</p>
                            <p class="text-[11px] text-slate-400 font-semibold truncate">{{ c.email }}</p>
                            <p class="text-xs text-slate-600 truncate mt-1">{{ c.last_message }}</p>
                        </div>

                        <span
                            v-if="Number(c.unread_count) > 0"
                            class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black shrink-0"
                        >
                            {{ c.unread_count }}
                        </span>
                    </button>
                </div>
            </section>

            <!-- Panel Pesan Aktif -->
            <section class="glass-card rounded-3xl overflow-hidden shadow-sm flex flex-col h-[70vh]">
                <div v-if="!activeUser" class="h-full flex flex-col items-center justify-center text-center p-8 text-slate-400">
                    <MessageSquare class="w-10 h-10 mb-2 text-indigo-200" />
                    <p class="text-sm font-black text-slate-600">Pilih Percakapan Pengguna</p>
                    <p class="text-xs mt-1">Klik salah satu nama pengguna di sebelah kiri untuk membuka riwayat chat.</p>
                </div>

                <template v-else>
                    <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3 bg-white">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <User class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-black text-slate-800">{{ activeUser.name }}</h3>
                            <p class="text-xs text-slate-400 font-semibold">{{ activeUser.email }}</p>
                        </div>
                    </div>

                    <div ref="scrollBox" class="flex-1 overflow-y-auto chat-scroll p-5 space-y-3 bg-slate-50">
                        <div
                            v-for="m in adminMessages"
                            :key="m.id"
                            :class="m.sender_role === 'admin' ? 'justify-end' : 'justify-start'"
                            class="flex"
                        >
                            <div
                                :class="m.sender_role === 'admin'
                                    ? 'bg-indigo-600 text-white rounded-2xl rounded-br-sm'
                                    : 'bg-white text-slate-800 border border-slate-200 rounded-2xl rounded-bl-sm'"
                                class="max-w-[78%] px-4 py-3 shadow-sm"
                            >
                                <p class="text-xs sm:text-sm font-medium whitespace-pre-wrap break-words">{{ m.message }}</p>
                                <p
                                    :class="m.sender_role === 'admin' ? 'text-indigo-200' : 'text-slate-400'"
                                    class="text-[10px] mt-1 font-semibold text-right"
                                >
                                    {{ formatDateTimeID(m.created_at) }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <form class="p-4 bg-white border-t border-slate-100 flex items-end gap-3" @submit.prevent="submitReply">
                        <textarea
                            v-model="draft"
                            rows="2"
                            maxlength="2000"
                            placeholder="Tulis balasan untuk pengguna (maks 2000 karakter)..."
                            class="flex-1 resize-none rounded-2xl border border-slate-200 px-4 py-2.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            @keydown.enter.exact.prevent="submitReply"
                        />
                        <button
                            type="submit"
                            :disabled="sendingMessage || !draft.trim()"
                            class="h-11 px-5 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-black inline-flex items-center gap-2"
                        >
                            <Send class="w-4 h-4" />
                            <span>Kirim</span>
                        </button>
                    </form>
                </template>
            </section>
        </div>
    </div>
</template>
