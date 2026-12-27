// Erzeugt Logo und App-Icons aus einer Zeichnung: npm run icons
import { writeFile } from 'node:fs/promises';
import sharp from 'sharp';

// Drei Sprechblasen vom Anmeldebild, abwechselnd links und rechts. Die spitze Ecke zeigt zur sprechenden Person.
const left = (y, width) => `M136 ${y}h${width - 80}a40 40 0 0 1 0 80H108a12 12 0 0 1-12-12v-28a40 40 0 0 1 40-40z`;
const right = (y, width) => `M376 ${y}h${80 - width}a40 40 0 0 0 0 80h${width - 52}a12 12 0 0 0 12-12v-28a40 40 0 0 0-40-40z`;
const bars = (colors) => [left(100, 236), right(216, 236), left(332, 168)].map((d, index) => `<path d="${d}" fill="${colors[index]}"/>`).join('');
const COLORS = ['#1F6F8B', '#FFB067', '#C2255C'];

const svg = (content, box = '0 0 512 512') => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${box}">${content}</svg>`;
const icon = (radius, scale = 1) =>
    svg(`<rect width="512" height="512" rx="${radius}" fill="#fff"/><g transform="translate(256 256) scale(${scale}) translate(-256 -256)">${bars(COLORS)}</g>`);
const logo = svg(bars(COLORS), '96 96 320 320');
// Android färbt das Abzeichen selbst ein und wertet nur die Deckkraft aus.
const badge = svg(bars(['#fff', '#fff', '#fff']), '80 80 352 352');

const png = (source, size, name) => sharp(Buffer.from(source), { density: 300 }).resize(size, size).png().toFile(`public/icons/${name}.png`);
await writeFile('public/icons/icon.svg', icon(112));
await writeFile('public/icons/logo.svg', logo);
await Promise.all([
    png(icon(112), 192, 'icon-192'),
    png(icon(112), 512, 'icon-512'),
    png(icon(0, 0.8), 512, 'maskable-512'),
    png(icon(0, 0.9), 180, 'apple-touch-icon'),
    png(logo, 128, 'logo-mail'),
    png(badge, 96, 'badge-96'),
]);
