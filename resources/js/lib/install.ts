import { computed, ref } from 'vue';

interface InstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const promptEvent = ref<InstallPromptEvent | null>(null);

export const isStandalone = () =>
    window.matchMedia('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone === true;

export const isIos = () =>
    /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

export const installed = ref(false);

/** Muss vor dem ersten Rendern laufen, der Browser meldet das Ereignis nur einmal. */
export function listenForInstallPrompt(): void {
    installed.value = isStandalone();
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        promptEvent.value = event as InstallPromptEvent;
    });
    window.addEventListener('appinstalled', () => {
        installed.value = true;
        promptEvent.value = null;
    });
}

/**
 * Chrome und Edge melden sich nur, solange die App nicht installiert ist.
 * iPhone und iPad melden nichts, dort zählt, ob die Seite im Browser läuft.
 */
const canInstall = computed(() => !installed.value && (promptEvent.value !== null || isIos()));

export function useInstall() {
    async function install(): Promise<void> {
        const event = promptEvent.value;
        if (!event) return;
        await event.prompt();
        await event.userChoice;
        // Ein Ereignis lässt sich nur einmal verwenden.
        promptEvent.value = null;
    }

    return { promptEvent, installed, canInstall, install, ios: isIos() };
}
