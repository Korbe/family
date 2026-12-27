<script setup lang="ts">
import ChatList from '@/components/ChatList.vue';
import type { ConversationSummary, Person } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';

defineProps<{ conversations: ConversationSummary[]; members: Person[] }>();
const page = usePage();
</script>

<template>
    <Head title="Chats" />
    <div class="min-h-full bg-surface lg:grid lg:grid-cols-[22rem_1fr]">
        <section class="lg:border-r lg:border-line">
            <h1 class="px-5 pt-5 text-2xl font-bold">Private Chats</h1>
            <ChatList :base="`/familie/${page.props.family!.id}/chats`" :conversations="conversations" :members="members" />
        </section>
        <p class="hidden items-center justify-center bg-canvas text-muted lg:flex">Wähle links eine Person aus.</p>
    </div>
</template>
