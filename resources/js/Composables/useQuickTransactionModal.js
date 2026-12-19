import { ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const openCreateNonce = ref(0);

export function triggerQuickTransactionModal() {
    const page = usePage();
    if (String(page.url || '').startsWith('/transactions')) {
        openCreateNonce.value += 1;
    } else {
        router.visit('/transactions?create=1');
    }
}

export function useQuickTransactionModal() {
    return {
        openCreateNonce,
        triggerQuickTransactionModal,
    };
}
