import { computed, onMounted, onUnmounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { pushToast } from './useToastBus';

const userMessages = ref([]);
const userChatOpen = ref(false);
const unreadUserCount = ref(0);

const adminConversations = ref([]);
const selectedAdminUserId = ref(null);
const adminMessages = ref([]);
const sendingMessage = ref(false);

let pollTimer = null;
let subscriberCount = 0;

export function useChatPolling() {
    const page = usePage();
    const inFlight = ref(false);

    const user = computed(() => page.props.auth?.user || null);
    const currentUrl = computed(() => String(page.url || ''));
    const isAdminMode = computed(() => user.value?.role === 'admin' && currentUrl.value.startsWith('/admin'));
    const isAdminChatsPage = computed(() => isAdminMode.value && currentUrl.value.startsWith('/admin/chats'));
    const isUserChatVisible = computed(() => user.value?.role === 'user' && !currentUrl.value.startsWith('/admin'));

    async function refreshUserChat() {
        if (!isUserChatVisible.value) return;
        try {
            if (userChatOpen.value) {
                const res = await window.axios.get('/chat/history');
                userMessages.value = res.data?.data || [];
                const hasUnreadAdmin = userMessages.value.some(
                    (m) => m.sender_role === 'admin' && !m.is_read
                );
                if (hasUnreadAdmin) {
                    await window.axios.post('/chat/mark-read');
                    unreadUserCount.value = 0;
                    userMessages.value = userMessages.value.map((m) =>
                        m.sender_role === 'admin' ? { ...m, is_read: 1 } : m
                    );
                }
            } else {
                const res = await window.axios.get('/chat/unread');
                unreadUserCount.value = Number(res.data?.data?.unread_count ?? 0);
            }
        } catch {
            // Abaikan error polling sementara
        }
    }

    async function sendUserMessage(text) {
        const clean = String(text || '').trim();
        if (!clean || sendingMessage.value) return false;
        sendingMessage.value = true;
        try {
            const res = await window.axios.post('/chat/send', { message: clean });
            if (res.data?.data) {
                userMessages.value.push(res.data.data);
            }
            return true;
        } catch (err) {
            pushToast(err.response?.data?.message || 'Gagal mengirim pesan.', 'error');
            return false;
        } finally {
            sendingMessage.value = false;
        }
    }

    async function openUserChat() {
        userChatOpen.value = true;
        await refreshUserChat();
    }

    function closeUserChat() {
        userChatOpen.value = false;
    }

    async function loadAdminConversations() {
        if (!isAdminMode.value) return;
        try {
            const res = await window.axios.get('/chat/conversations');
            adminConversations.value = res.data?.data || [];
        } catch {
            // Abaikan error polling sementara
        }
    }

    async function refreshAdminChat(targetUserId = selectedAdminUserId.value) {
        if (!isAdminMode.value || !targetUserId) return;
        selectedAdminUserId.value = targetUserId;
        try {
            const res = await window.axios.get(`/chat/history?user_id=${targetUserId}`);
            adminMessages.value = res.data?.data || [];
            await window.axios.post('/chat/mark-read', { user_id: targetUserId });
            await loadAdminConversations();
        } catch {
            // Abaikan error polling sementara
        }
    }

    async function sendAdminReply(targetUserId, text) {
        const clean = String(text || '').trim();
        if (!clean || !targetUserId || sendingMessage.value) return false;
        sendingMessage.value = true;
        try {
            const res = await window.axios.post('/chat/send', {
                user_id: targetUserId,
                message: clean,
            });
            if (res.data?.data) {
                adminMessages.value.push(res.data.data);
            }
            await loadAdminConversations();
            return true;
        } catch (err) {
            pushToast(err.response?.data?.message || 'Gagal mengirim balasan.', 'error');
            return false;
        } finally {
            sendingMessage.value = false;
        }
    }

    async function tick() {
        if (inFlight.value || !user.value) return;
        inFlight.value = true;
        try {
            if (isUserChatVisible.value) {
                await refreshUserChat();
            } else if (isAdminChatsPage.value) {
                await loadAdminConversations();
                if (selectedAdminUserId.value) {
                    await refreshAdminChat(selectedAdminUserId.value);
                }
            } else if (isAdminMode.value) {
                await loadAdminConversations();
            }
        } finally {
            inFlight.value = false;
        }
    }

    onMounted(() => {
        if (page.props.badges?.unread_chat_user !== undefined && !userChatOpen.value) {
            unreadUserCount.value = Number(page.props.badges.unread_chat_user || 0);
        }
        subscriberCount += 1;
        if (subscriberCount === 1) {
            tick();
            pollTimer = setInterval(tick, 5000);
        }
    });

    onUnmounted(() => {
        subscriberCount = Math.max(0, subscriberCount - 1);
        if (subscriberCount === 0 && pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    });

    const totalAdminUnread = computed(() => {
        if (adminConversations.value.length > 0) {
            return adminConversations.value.reduce((sum, c) => sum + Number(c.unread_count || 0), 0);
        }
        return Number(page.props.badges?.unread_chat_admin || 0);
    });

    return {
        userMessages,
        userChatOpen,
        unreadUserCount,
        adminConversations,
        selectedAdminUserId,
        adminMessages,
        sendingMessage,
        totalAdminUnread,
        isUserChatVisible,
        openUserChat,
        closeUserChat,
        refreshUserChat,
        sendUserMessage,
        loadAdminConversations,
        refreshAdminChat,
        sendAdminReply,
    };
}
