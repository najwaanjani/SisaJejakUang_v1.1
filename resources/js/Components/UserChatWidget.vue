<script setup>
import { nextTick, ref, watch } from 'vue';
import { MessageCircle, Send, X } from 'lucide-vue-next';
import { useChatPolling } from '../Composables/useChatPolling';
import { formatDateTimeID } from '../Utils/formatters';

const {
    userMessages,
    userChatOpen,
    unreadUserCount,
    sendingMessage,
    isUserChatVisible,
    openUserChat,
    closeUserChat,
    sendUserMessage,
} = useChatPolling();

const draft = ref('');
const scrollArea = ref(null);

async function scrollToBottom() {
    await nextTick();
    if (scrollArea.value) {
        scrollArea.value.scrollTop = scrollArea.value.scrollHeight;
    }
}

watch(
    () => [userChatOpen.value, userMessages.value.length],
    ([open]) => {
        if (open) scrollToBottom();
    }
);

async function submit() {
    if (!draft.value.trim()) return;
    const text = draft.value;
    draft.value = '';
    const ok = await sendUserMessage(text);
    if (!ok) {
        draft.value = text;
    } else {
        await scrollToBottom();
    }
}

function toggleChat() {
    if (userChatOpen.value) closeUserChat();
    else openUserChat();
}
</script>

<template>
    <div
        v-if="isUserChatVisible"
        id="user-chat-widget"
        class="fixed bottom-36 right-4 md:bottom-6 md:right-6 z-[45] flex flex-col items-end"
    >
        <div
            v-if="userChatOpen"
            class="mb-3 w-[calc(100vw-2rem)] sm:w-96 bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col"
        >
            <div class="bg-indigo-600 text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <h4 class="font-black text-sm">Tanya Admin SisaJejakUang</h4>
                    <p class="text-[11px] text-indigo-100 font-medium">Konsultasi langsung 2 arah dengan administrator</p>
                </div>
                <button
                    type="button"
                    class="p-1.5 rounded-xl hover:bg-indigo-500 transition-colors"
                    @click="closeUserChat"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <div
                ref="scrollArea"
                class="chat-scroll h-72 overflow-y-auto p-4 space-y-3 bg-slate-50"
            >
                <div
                    v-if="userMessages.length === 0"
                    class="h-full flex flex-col items-center justify-center text-center text-slate-400 text-xs px-4"
                >
                    <MessageCircle class="w-8 h-8 mb-2 text-indigo-300" />
                    <p class="font-bold text-slate-600">Belum ada percakapan</p>
                    <p>Kirim pertanyaan seputar anggaran, buku tabungan, atau kendala akun Anda.</p>
                </div>

                <div
                    v-for="m in userMessages"
                    :key="m.id"
                    :class="m.sender_role === 'user' ? 'justify-end' : 'justify-start'"
                    class="flex"
                >
                    <div
                        :class="m.sender_role === 'user'
                            ? 'bg-indigo-600 text-white rounded-2xl rounded-br-sm'
                            : 'bg-white text-slate-800 border border-slate-200 rounded-2xl rounded-bl-sm'"
                        class="max-w-[82%] px-3.5 py-2.5 shadow-sm"
                    >
                        <p class="text-xs font-medium whitespace-pre-wrap break-words">{{ m.message }}</p>
                        <p
                            :class="m.sender_role === 'user' ? 'text-indigo-200' : 'text-slate-400'"
                            class="text-[10px] mt-1 font-semibold text-right"
                        >
                            {{ formatDateTimeID(m.created_at) }}
                        </p>
                    </div>
                </div>
            </div>

            <form class="p-3 bg-white border-t border-slate-100 flex items-end gap-2" @submit.prevent="submit">
                <textarea
                    v-model="draft"
                    rows="2"
                    maxlength="2000"
                    placeholder="Tulis pesan untuk admin..."
                    class="flex-1 resize-none text-xs rounded-2xl border border-slate-200 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    @keydown.enter.exact.prevent="submit"
                />
                <button
                    type="submit"
                    :disabled="sendingMessage || !draft.trim()"
                    class="h-10 w-10 shrink-0 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white flex items-center justify-center transition-colors"
                    title="Kirim Pesan"
                >
                    <Send class="w-4 h-4" />
                </button>
            </form>
        </div>

        <button
            type="button"
            class="relative h-12 px-4 rounded-full bg-indigo-600 hover:bg-indigo-700 text-white shadow-xl flex items-center gap-2 font-bold text-xs transition-all active:scale-95"
            @click="toggleChat"
        >
            <MessageCircle class="w-5 h-5" />
            <span class="hidden sm:inline">Chat Admin</span>
            <span
                v-if="unreadUserCount > 0"
                class="absolute -top-1 -right-1 min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center border-2 border-white"
            >
                {{ unreadUserCount > 99 ? '99+' : unreadUserCount }}
            </span>
        </button>
    </div>
</template>
