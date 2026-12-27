import { onBeforeUnmount, ref } from 'vue';

interface DragOptions {
    /** Das gezogene Foto liegt gerade über einem anderen. */
    over: (id: number, target: number) => void;
    /** `album` ist der Wert von data-album, sonst null. */
    drop: (id: number, album: string | null) => void;
    cancel: () => void;
}

const HOLD_MS = 350;
const EDGE = 70;

/**
 * Ziehen mit Maus, Stift und Finger. Am Touchscreen startet es durch langes Drücken, damit Scrollen möglich bleibt.
 * Ziele erkennt es an data-photo und data-album.
 */
export function usePhotoDrag(options: DragOptions) {
    const dragged = ref<{ id: number; src: string; size: number } | null>(null);
    const point = ref({ x: 0, y: 0 });
    const album = ref<string | null>(null);
    let pending: { id: number; element: HTMLElement; pointer: number; touch: boolean } | null = null;
    let origin = { x: 0, y: 0 };
    let timer: ReturnType<typeof setTimeout>;
    let frame = 0;

    function press(event: PointerEvent, id: number) {
        if (event.button !== 0 || !event.isPrimary || dragged.value) return;
        pending = { id, element: event.currentTarget as HTMLElement, pointer: event.pointerId, touch: event.pointerType === 'touch' };
        origin = point.value = { x: event.clientX, y: event.clientY };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', release);
        window.addEventListener('pointercancel', abort);
        window.addEventListener('keydown', escape, true);
        if (pending.touch) timer = setTimeout(start, HOLD_MS);
    }

    function start() {
        if (!pending) return;
        const image = pending.element.querySelector('img');
        dragged.value = { id: pending.id, src: image?.src ?? '', size: pending.element.offsetWidth };
        if (pending.touch) navigator.vibrate?.(15);
        frame = requestAnimationFrame(scroll);
    }

    function move(event: PointerEvent) {
        if (!pending || event.pointerId !== pending.pointer) return;
        point.value = { x: event.clientX, y: event.clientY };
        if (!dragged.value) {
            const distance = Math.hypot(event.clientX - origin.x, event.clientY - origin.y);
            if (pending.touch) {
                if (distance > 10) stop();
                return;
            }
            if (distance < 6) return;
            start();
        }
        locate();
    }

    function locate() {
        const element = document.elementFromPoint(point.value.x, point.value.y);
        album.value = element?.closest<HTMLElement>('[data-album]')?.dataset.album ?? null;
        const target = Number(element?.closest<HTMLElement>('[data-photo]')?.dataset.photo);
        if (album.value === null && target && target !== dragged.value!.id) options.over(dragged.value!.id, target);
    }

    /** Scrollt mit, solange das Foto am oberen oder unteren Rand gehalten wird. */
    function scroll() {
        const area = document.getElementById('inhalt');
        if (area && dragged.value && album.value === null) {
            const { top, bottom } = area.getBoundingClientRect();
            const { y } = point.value;
            const by = y < top + EDGE ? -10 : y > bottom - EDGE ? 10 : 0;
            const before = area.scrollTop;
            area.scrollTop += by;
            if (area.scrollTop !== before) locate();
        }
        frame = requestAnimationFrame(scroll);
    }

    function release(event: PointerEvent) {
        if (!pending || event.pointerId !== pending.pointer) return;
        const id = dragged.value?.id;
        const target = album.value;
        stop();
        if (id === undefined) return;
        // Das Loslassen soll das Foto nicht auch noch öffnen.
        const swallow = (click: MouseEvent) => {
            click.preventDefault();
            click.stopPropagation();
        };
        window.addEventListener('click', swallow, { capture: true, once: true });
        setTimeout(() => window.removeEventListener('click', swallow, true), 50);
        options.drop(id, target);
    }

    function abort() {
        const active = dragged.value !== null;
        stop();
        if (active) options.cancel();
    }

    function escape(event: KeyboardEvent) {
        if (event.key === 'Escape') abort();
    }

    function stop() {
        clearTimeout(timer);
        cancelAnimationFrame(frame);
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', release);
        window.removeEventListener('pointercancel', abort);
        window.removeEventListener('keydown', escape, true);
        pending = null;
        dragged.value = null;
        album.value = null;
    }

    /** Gehört als touchmove und contextmenu an die Liste: hält die Seite fest, solange gezogen wird. */
    function hold(event: Event) {
        if ((dragged.value || (event.type === 'contextmenu' && pending?.touch)) && event.cancelable) event.preventDefault();
    }

    onBeforeUnmount(stop);

    return { dragged, point, album, press, hold };
}
