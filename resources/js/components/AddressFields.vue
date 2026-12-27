<script setup lang="ts">
import Field from '@/components/Field.vue';

type Address = { street: string | null; house_number: string | null; postal_code: string | null; city: string | null };

/** Bekommt das Formular selbst und schreibt direkt hinein, damit Fehler und Werte zusammenbleiben. */
defineProps<{ form: Address & { errors: Partial<Record<keyof Address, string>> } }>();
</script>

<template>
    <fieldset>
        <legend class="mb-3 font-semibold">Adresse (freiwillig)</legend>
        <div class="grid grid-cols-3 gap-x-3 gap-y-4">
            <div class="col-span-2"><Field v-model="form.street" label="Straße" autocomplete="address-line1" maxlength="255" :error="form.errors.street" /></div>
            <Field v-model="form.house_number" label="Hausnr." autocomplete="off" maxlength="20" :error="form.errors.house_number" />
            <Field v-model="form.postal_code" label="PLZ" autocomplete="postal-code" maxlength="10" :error="form.errors.postal_code" />
            <div class="col-span-2"><Field v-model="form.city" label="Ort" autocomplete="address-level2" maxlength="120" :error="form.errors.city" /></div>
        </div>
    </fieldset>
</template>
