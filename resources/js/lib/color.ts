/** Spiegelt App\Support\ColorPalette für die Live-Vorschau. Gespeichert wird, was der Server berechnet. */
function luminance(hex: string): number {
    const [r, g, b] = [1, 3, 5].map((start) => {
        const c = parseInt(hex.slice(start, start + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a: string, b: string): number {
    const [la, lb] = [luminance(a), luminance(b)];
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export const textOn = (background: string) =>
    ['#FFFFFF', '#1A1D29', '#000000'].find((candidate) => contrast(background, candidate) >= 4.5) ?? '#000000';

export function hslToHex(h: number, s: number, l: number): string {
    const a = (s / 100) * Math.min(l / 100, 1 - l / 100);
    const channel = (n: number) => {
        const k = (n + h / 30) % 12;
        const value = l / 100 - a * Math.max(-1, Math.min(k - 3, 9 - k, 1));
        return Math.round(value * 255)
            .toString(16)
            .padStart(2, '0');
    };
    return `#${channel(0)}${channel(8)}${channel(4)}`.toUpperCase();
}

export function hexToHsl(hex: string): [number, number, number] {
    const [r, g, b] = [1, 3, 5].map((start) => parseInt(hex.slice(start, start + 2), 16) / 255);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const l = (max + min) / 2;
    const d = max - min;
    if (d === 0) return [0, 0, Math.round(l * 100)];
    const s = d / (1 - Math.abs(2 * l - 1));
    const h = max === r ? ((g - b) / d + 6) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
    return [Math.round(h * 60), Math.round(s * 100), Math.round(l * 100)];
}

/** Liest #ABCDEF oder #ABC, auch ohne Raute. Alles andere ergibt null. */
export function parseHex(input: string): string | null {
    const digits = input.trim().replace(/^#/, '').toUpperCase();
    if (/^[0-9A-F]{6}$/.test(digits)) return `#${digits}`;
    if (/^[0-9A-F]{3}$/.test(digits)) return `#${[...digits].map((digit) => digit + digit).join('')}`;
    return null;
}
