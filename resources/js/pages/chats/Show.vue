<script setup lang="ts">
import Avatar from '@/components/Avatar.vue';
import ChatList from '@/components/ChatList.vue';
import ChatThread from '@/components/ChatThread.vue';
import type { ConversationSummary, Person, Timeline } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Lock } from '@lucide/vue';
import { computed } from 'vue';

defineProps<{
    conversation: { id: number; other: Person | null; can_send: boolean };
    conversations: ConversationSummary[];
    members: Person[];
    timeline: Timeline;
    draft: string | null;
}>();
const page = usePage();
const base = computed(() => `/familie/${page.props.family!.id}/chats`);
</script>

<template>
    <Head :title="conversation.other?.first_name ?? 'Chat'" />
    <div class="h-full lg:grid lg:grid-cols-[22rem_1fr]">
        <section class="hidden overflow-y-auto border-r border-line bg-surface lg:block" aria-label="Alle Chats">
            <p class="px-5 pt-5 font-display text-2xl font-bold">Private Chats</p>
            <ChatList :base="base" :conversations="conversations" :members="members" :active-id="conversation.id" />
        </section>
        <div class="h-full min-h-0 min-w-0">
            <ChatThread
                :base="`${base}/${conversation.id}`"
                :timeline="timeline"
                :me-id="page.props.auth!.id"
                :can-send="conversation.can_send"
                :draft="draft"
                :placeholder="`Nachricht an ${conversation.other?.first_name ?? ''}`"
            >
                <template #top>
                    <div class="flex items-center gap-2 border-b border-line bg-surface px-2 py-1.5 lg:px-5">
                        <Link :href="base" class="flex size-11 items-center justify-center rounded-full hover:bg-canvas lg:hidden" aria-label="Zurück zu allen Chats"><ArrowLeft class="size-5" aria-hidden="true" /></Link>
                        <Avatar v-if="conversation.other" :person="conversation.other" :size="36" />
                        <div class="min-w-0">
                            <h1 class="truncate font-sans leading-tight font-semibold tracking-normal">{{ conversation.other?.name ?? 'Gelöschtes Konto' }}</h1>
                            <p class="flex items-center gap-1 text-xs text-muted"><Lock class="size-3" aria-hidden="true" /> Nur ihr beide seht diesen Chat</p>
                        </div>
                    </div>
                </template>
                <template #empty>
                    <p class="my-auto py-10 text-center text-muted">Noch keine Nachrichten.</p>
                </template>
            </ChatThread>
        </div>
    </div>
</template>
