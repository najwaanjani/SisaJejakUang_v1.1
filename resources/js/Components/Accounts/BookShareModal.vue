<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Clock, MailPlus, Shield, Trash2, Users, X } from 'lucide-vue-next';

const props = defineProps({
    open: Boolean,
    book: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close']);

const page = usePage();
const authUserId = computed(() => Number(page.props.auth?.user?.id || 0));

const isOwner = computed(() => !props.book?.access_role || props.book.access_role === 'owner');

const form = useForm({
    email: '',
    role: 'editor',
});

const actionBusy = ref(false);

watch(
    () => [props.open, props.book?.id],
    ([isOpen]) => {
        if (!isOpen) return;
        form.reset();
        form.clearErrors();
        form.role = 'editor';
    },
    { immediate: true }
);

function submitInvite() {
    if (!props.book || !isOwner.value) return;
    form.post(`/accounts/${props.book.id}/share/invite`, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('email');
        },
    });
}

function removeMember(member) {
    if (!props.book) return;
    const isSelf = Number(member.id) === authUserId.value;
    const msg = isSelf
        ? `Keluar dari buku tabungan bersama "${props.book.nama_buku}"?`
        : `Cabut akses ${member.name} (${member.email}) dari "${props.book.nama_buku}"?`;
    if (!confirm(msg)) return;

    actionBusy.value = true;
    router.delete(`/accounts/${props.book.id}/share/members/${member.id}`, {
        preserveScroll: true,
        onFinish: () => {
            actionBusy.value = false;
            if (isSelf) emit('close');
        },
    });
}

function revokeInvitation(inv) {
    if (!props.book) return;
    if (!confirm(`Batalkan undangan ke ${inv.invitee_email}?`)) return;

    actionBusy.value = true;
    router.delete(`/accounts/${props.book.id}/share/invitations/${inv.id}`, {
        preserveScroll: true,
        onFinish: () => {
            actionBusy.value = false;
        },
    });
}
</script>

<template>
    <div
        v-if="open && book"
        id="modal-book-share"
        class="fixed inset-0 z-[65] bg-slate-900/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4"
        @click.self="emit('close')"
    >
        <div class="bg-white rounded-t-[2rem] sm:rounded-[2rem] shadow-2xl max-w-lg w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-100">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-black uppercase tracking-wider text-indigo-600 flex items-center gap-1.5">
                        <Users class="w-3.5 h-3.5" />
                        <span>Kolaborasi Buku Tabungan</span>
                    </p>
                    <h3 class="text-lg font-black text-slate-800">{{ book.nama_buku }}</h3>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    @click="emit('close')"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="p-6 overflow-y-auto space-y-5 chat-scroll">
                <!-- Form Undang Kolaborator via Email (Hanya Owner) -->
                <form v-if="isOwner" class="p-4 rounded-2xl bg-indigo-50/70 border border-indigo-100 space-y-3" @submit.prevent="submitInvite">
                    <p class="text-xs font-black text-indigo-900 flex items-center gap-1.5">
                        <MailPlus class="w-4 h-4 text-indigo-600" />
                        <span>Undang Kolaborator via Email</span>
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            placeholder="email.rekan@domain.com"
                            class="sm:col-span-2 px-3.5 py-2 rounded-xl border border-indigo-200 bg-white text-xs font-bold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                        <select
                            v-model="form.role"
                            class="px-3 py-2 rounded-xl border border-indigo-200 bg-white text-xs font-bold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option value="editor">Editor (Catat & Ubah)</option>
                            <option value="viewer">Viewer (Lihat Saja)</option>
                        </select>
                    </div>
                    <p v-if="form.errors.email" class="text-xs text-rose-600 font-bold">{{ form.errors.email }}</p>
                    <p v-if="form.errors.role" class="text-xs text-rose-600 font-bold">{{ form.errors.role }}</p>
                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-black"
                        >
                            {{ form.processing ? 'Mengirim...' : 'Kirim Undangan Email' }}
                        </button>
                    </div>
                </form>

                <!-- Daftar Anggota Aktif -->
                <div class="space-y-2">
                    <h4 class="text-xs font-black uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                        <Shield class="w-3.5 h-3.5 text-slate-400" />
                        <span>Anggota Buku ({{ (book.members || []).length }})</span>
                    </h4>
                    <div class="space-y-2">
                        <div
                            v-for="m in book.members || []"
                            :key="m.id"
                            class="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-center justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <p class="text-xs font-black text-slate-800 truncate">
                                    {{ m.name }}
                                    <span v-if="Number(m.id) === authUserId" class="text-indigo-600">(Anda)</span>
                                </p>
                                <p class="text-[11px] text-slate-500 font-semibold truncate">{{ m.email }}</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span
                                    :class="m.role === 'owner'
                                        ? 'bg-indigo-100 text-indigo-700'
                                        : m.role === 'editor'
                                          ? 'bg-emerald-100 text-emerald-700'
                                          : 'bg-slate-200 text-slate-700'"
                                    class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase"
                                >
                                    {{ m.role }}
                                </span>
                                <button
                                    v-if="m.role !== 'owner' && (isOwner || Number(m.id) === authUserId)"
                                    type="button"
                                    :disabled="actionBusy"
                                    :title="Number(m.id) === authUserId ? 'Keluar Buku' : 'Cabut Akses'"
                                    class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600"
                                    @click="removeMember(m)"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Undangan Pending (Hanya Owner) -->
                <div v-if="isOwner && (book.pending_invitations || []).length > 0" class="space-y-2">
                    <h4 class="text-xs font-black uppercase tracking-wider text-amber-600 flex items-center gap-1.5">
                        <Clock class="w-3.5 h-3.5" />
                        <span>Undangan Menunggu Konfirmasi ({{ book.pending_invitations.length }})</span>
                    </h4>
                    <div class="space-y-2">
                        <div
                            v-for="inv in book.pending_invitations"
                            :key="inv.id"
                            class="p-3 rounded-2xl bg-amber-50/70 border border-amber-200 flex items-center justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <p class="text-xs font-black text-slate-800 truncate">{{ inv.invitee_email }}</p>
                                <p class="text-[11px] text-amber-800 font-semibold">
                                    Peran: {{ inv.role }} · Kedaluwarsa: {{ inv.expires_at }}
                                </p>
                            </div>
                            <button
                                type="button"
                                :disabled="actionBusy"
                                class="px-2.5 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 text-[11px] font-bold shrink-0"
                                @click="revokeInvitation(inv)"
                            >
                                Batalkan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
