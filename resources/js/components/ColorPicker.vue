<script setup lang="ts">
import Field from '@/components/Field.vue';
import { hexToHsl, hslToHex, parseHex, textOn } from '@/lib/color';
import type { PaletteChoice, Presets } from '@/types';
import { Check, SlidersHorizontal } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{ presets: Presets }>();
const model = defineModel<PaletteChoice>({ required: true });

const current = computed(() => (model.value.source === 'preset' ? props.presets[model.value.preset!].color : model.value.color!));
const mixing = ref(model.value.source === 'mixer');
const [h, s, l] = hexToHsl(current.value);
const mix = reactive({ h, s, l });
const hex = ref(current.value);
const hexInvalid = ref(false);

const sliders = computed(() => [
    { key: 'h' as const, label: 'Farbton', max: 360, track: `linear-gradient(90deg, ${[0, 60, 120, 180, 240, 300, 360].map((hue) => hslToHex(hue, mix.s, mix.l)).join(',')})` },
    { key: 's' as const, label: 'Kräftigkeit', max: 100, track: `linear-gradient(90deg, ${hslToHex(mix.h, 0, mix.l)}, ${hslToHex(mix.h, 100, mix.l)})` },
    { key: 'l' as const, label: 'Helligkeit', max: 100, track: `linear-gradient(90deg, #000, ${hslToHex(mix.h, mix.s, 50)}, #fff)` },
]);

function syncMixer(color: string) {
    [mix.h, mix.s, mix.l] = hexToHsl(color);
}
function showHex(color: string) {
    hex.value = color;
    hexInvalid.value = false;
}
/** Beim Tippen zählt erst der volle Code, die Kurzform #ABC erst beim Verlassen des Feldes. */
function typeHex(value: string | null | undefined) {
    hex.value = value ?? '';
    hexInvalid.value = false;
    if (hex.value.replace(/[#\s]/g, '').length === 6) useHex();
}
function useHex() {
    const color = parseHex(hex.value);
    if (!color || color === current.value) return color;
    model.value = { source: 'favorite', preset: null, color };
    syncMixer(color);
    return color;
}
function finishHex() {
    const color = useHex();
    if (color) showHex(color);
    else hexInvalid.value = true;
}
function choosePreset(key: string) {
    model.value = { source: 'preset', preset: key, color: null };
    syncMixer(props.presets[key].color);
    showHex(props.presets[key].color);
}
function chooseFavorite(event: Event) {
    const color = (event.target as HTMLInputElement).value.toUpperCase();
    model.value = { source: 'favorite', preset: null, color };
    syncMixer(color);
    showHex(color);
}
function applyMix(key: 'h' | 's' | 'l', event: Event) {
    mix[key] = Number((event.target as HTMLInputElement).value);
    model.value = { source: 'mixer', preset: null, color: hslToHex(mix.h, mix.s, mix.l) };
    showHex(model.value.color!);
}
</script>

<template>
    <div class="space-y-6">
        <div class="flex justify-end rounded-2xl bg-canvas p-4">
            <p class="max-w-[85%] rounded-[1.25rem] rounded-br-md px-4 py-2.5" :style="{ background: current, color: textOn(current) }">So sehen deine Nachrichten aus.</p>
        </div>

        <fieldset>
            <legend class="mb-2 text-sm font-semibold">Fertige Paletten</legend>
            <div class="grid grid-cols-5 gap-2">
                <button
                    v-for="(preset, key) in presets"
                    :key="key"
                    type="button"
                    class="flex flex-col items-center gap-1 rounded-xl py-1.5 text-xs hover:bg-canvas"
                    :aria-pressed="model.source === 'preset' && model.preset === key"
                    @click="choosePreset(String(key))"
                >
                    <span class="flex size-10 items-center justify-center rounded-full" :style="{ background: preset.color, color: textOn(preset.color) }">
                        <Check v-if="model.source === 'preset' && model.preset === key" class="size-5" aria-hidden="true" />
                    </span>
                    {{ preset.label }}
                </button>
            </div>
        </fieldset>

        <div class="flex flex-wrap items-center gap-3">
            <label class="btn btn-quiet relative">
                <span class="size-6 rounded-full border border-line" :style="{ background: current }" />
                Lieblingsfarbe wählen
                <input type="color" :value="current.toLowerCase()" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" aria-label="Lieblingsfarbe wählen" @input="chooseFavorite" />
            </label>
            <button type="button" class="btn btn-quiet" :aria-expanded="mixing" @click="mixing = !mixing"><SlidersHorizontal class="size-5" aria-hidden="true" /> Farbe mischen</button>
        </div>

        <Field
            :model-value="hex"
            label="Hex-Code"
            placeholder="#1F6F8B"
            autocomplete="off"
            autocapitalize="characters"
            spellcheck="false"
            :error="hexInvalid ? 'Das ist kein Hex-Code. Beispiel: #1F6F8B' : undefined"
            @update:model-value="typeHex"
            @change="finishHex"
        />

        <div v-if="mixing" class="space-y-4">
            <label v-for="slider in sliders" :key="slider.key" class="block text-sm font-semibold">
                {{ slider.label }}
                <input
                    type="range"
                    min="0"
                    :max="slider.max"
                    :value="mix[slider.key]"
                    class="mt-2 block h-6 w-full cursor-pointer appearance-none rounded-full [&::-moz-range-thumb]:size-6 [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-2 [&::-moz-range-thumb]:border-ink [&::-moz-range-thumb]:bg-white [&::-webkit-slider-thumb]:size-7 [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:border-2 [&::-webkit-slider-thumb]:border-ink [&::-webkit-slider-thumb]:bg-white"
                    :style="{ background: slider.track }"
                    @input="applyMix(slider.key, $event)"
                />
            </label>
        </div>
    </div>
</template>
