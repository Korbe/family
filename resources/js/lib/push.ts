import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { http } from './http';
import { isIos, isStandalone } from './install';

export type PushState = 'loading' | 'unsupported' | 'needs-install' | 'denied' | 'off' | 'on';

const state = ref<PushState>('loading');

export function registerServiceWorker(): void {
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch((error) => console.warn('Service Worker:', error));
        });
    }
}

function keyToBytes(key: string): Uint8Array<ArrayBuffer> {
    const base64 = (key + '='.repeat((4 - (key.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));
}

export function usePush() {
    const key = usePage().props.push_key;

    async function refresh(): Promise<void> {
        if (!key || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            // iPhones bieten Web Push erst an, wenn die App am Home-Bildschirm liegt.
            state.value = key && isIos() && !isStandalone() ? 'needs-install' : 'unsupported';
            return;
        }
        if (Notification.permission === 'denied') {
            state.value = 'denied';
            return;
        }
        const registration = await navigator.serviceWorker.getRegistration();
        const subscription = await registration?.pushManager.getSubscription();
        if (subscription && Notification.permission === 'granted') {
            state.value = 'on';
            // Ordnet das Gerät nach einem Kontowechsel dem richtigen Konto zu.
            await http('POST', '/push', subscription.toJSON()).catch(() => undefined);
        } else {
            state.value = 'off';
        }
    }

    async function enable(): Promise<void> {
        if (!key) return;
        if ((await Notification.requestPermission()) !== 'granted') {
            await refresh();
            return;
        }
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: keyToBytes(key),
        });
        await http('POST', '/push', subscription.toJSON());
        state.value = 'on';
    }

    onMounted(refresh);

    return { state, enable, disable: disablePush };
}

/** Auch vor dem Abmelden nötig, sonst bekäme das Gerät weiter Nachrichten dieses Kontos. */
export async function disablePush(): Promise<void> {
    if (!('serviceWorker' in navigator)) return;
    const registration = await navigator.serviceWorker.getRegistration();
    const subscription = await registration?.pushManager?.getSubscription();
    if (!subscription) return;
    await http('DELETE', '/push', { endpoint: subscription.endpoint }).catch(() => undefined);
    await subscription.unsubscribe();
    state.value = 'off';
}
