<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import { formatDate } from '@/lib/dates';
import type { Person } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, MapPin, MessageCircle } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    member: Person & { email: string; birth_date: string | null; phone: string | null; address: string | null; is_admin: boolean; is_me: boolean };
}>();
const page = usePage();
const base = computed(() => `/familie/${page.props.family!.id}`);
const url = computed(() => `${base.value}/mitglieder/${props.member.id}`);
// Google erfährt die Adresse erst beim Klick, die App selbst schickt nichts hin.
const maps = computed(() => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent((props.member.address ?? '').replace(/\n/g, ', '))}`);
const confirming = ref(false);
const error = computed(() => (page.props.errors as Record<string, string>).role);
</script>

<template>
    <Head :title="member.name" />
    <div class="mx-auto max-w-2xl p-3 sm:p-6">
        <Link :href="`${base}/mitglieder`" class="mb-2 inline-flex min-h-11 items-center gap-2 px-1 font-medium text-muted hover:underline"><ArrowLeft class="size-5" aria-hidden="true" /> Mitglieder</Link>
        <div class="overflow-hidden rounded-[1.25rem] bg-surface">
            <div class="flex items-center gap-4 p-6" :style="{ background: member.palette.bubble, color: member.palette.text }">
                <span class="rounded-full border-2 border-current"><Avatar :person="member" :size="84" /></span>
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold break-words sm:text-3xl">{{ member.name }}</h1>
                    <p v-if="member.is_admin">Verwaltet diese Familie</p>
                </div>
            </div>
            <dl class="grid gap-x-6 gap-y-4 p-6 sm:grid-cols-2">
                <div v-if="member.birth_date"><dt class="text-sm text-muted">Geburtstag</dt><dd class="font-medium">{{ formatDate(member.birth_date) }}</dd></div>
                <div><dt class="text-sm text-muted">E-Mail</dt><dd class="font-medium break-all"><a :href="`mailto:${member.email}`" class="hover:underline">{{ member.email }}</a></dd></div>
                <div v-if="member.phone"><dt class="text-sm text-muted">Telefon</dt><dd class="font-medium"><a :href="`tel:${member.phone.replace(/[^+0-9]/g, '')}`" class="hover:underline">{{ member.phone }}</a></dd></div>
                <div v-if="member.address"><dt class="text-sm text-muted">Adresse</dt><dd class="font-medium"><a :href="maps" target="_blank" rel="noopener noreferrer" class="flex items-start gap-2 hover:underline"><MapPin class="mt-0.5 size-5 shrink-0 text-accent" aria-hidden="true" /><span class="min-w-0 break-words whitespace-pre-line">{{ member.address }}</span><span class="sr-only">In Google Maps öffnen</span></a></dd></div>
            </dl>
            <div class="flex flex-wrap gap-3 px-6 pb-6">
                <Link v-if="member.is_me" href="/konto" class="btn btn-primary">Mein Profil bearbeiten</Link>
                <button v-else type="button" class="btn btn-primary" @click="router.post(`${base}/chats`, { member_id: member.id })"><MessageCircle class="size-5" aria-hidden="true" /> Privat schreiben</button>
                <template v-if="page.props.family!.is_admin && !member.is_me">
                    <button type="button" class="btn btn-quiet" @click="router.put(url, { role: member.is_admin ? 'member' : 'admin' })">{{ member.is_admin ? 'Verwaltung entziehen' : 'Zur Verwaltung machen' }}</button>
                    <button type="button" class="btn btn-danger" @click="confirming ? router.delete(url) : (confirming = true)">{{ confirming ? 'Wirklich entfernen' : 'Aus der Familie entfernen' }}</button>
                </template>
            </div>
            <p v-if="error" class="px-6 pb-6 text-sm text-danger" role="alert">{{ error }}</p>
        </div>
    </div>
</template>
