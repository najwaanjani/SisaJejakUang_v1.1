import { ref } from 'vue';

const toasts = ref([]);
let nextToastId = 1;

export function pushToast(message, type = 'info', duration = 3500) {
    if (!message) return;
    const id = nextToastId++;
    toasts.value.push({ id, message: String(message), type });
    setTimeout(() => {
        dismissToast(id);
    }, duration);
}

export function dismissToast(id) {
    toasts.value = toasts.value.filter((t) => t.id !== id);
}

export function useToastBus() {
    return {
        toasts,
        pushToast,
        dismissToast,
    };
}
