<script setup lang="ts">
import { shortStamp } from '@/lib/dates';
import type { ConversationSummary, Person } from '@/types';
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Avatar from './Avatar.vue';

const props = defineProps<{ base: string; conversations: ConversationSummary[]; members: Person[]; activeId?: number }>();

const fresh = computed(() => props.members.filter((member) => !props.conversations.some((entry) => entry.other?.id === member.id)));
const open = (member: Person) => router.post(props.base, { member_id: member.id });
</script>

<template>
    <div class="p-3">
        <ul v-if="conversations.length" class="space-y-0.5">
            <li v-for="entry in conversations" :key="entry.id">
                <Link :href="`${base}/${entry.id}`" class="flex items-center gap-3 rounded-2xl p-2.5 hover:bg-canvas aria-[current]:bg-canvas" :aria-current="entry.id === activeId ? 'page' : undefined">
                    <Avatar v-if="entry.other" :person="entry.other" :size="44" />
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="truncate font-semibold">{{ entry.other?.name ?? 'Gelöschtes Konto' }}</span>
                            <time :datetime="entry.last_message_at" class="shrink-0 text-xs text-muted tabular-nums">{{ shortStamp(entry.last_message_at) }}</time>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-sm" :class="entry.unread ? 'font-semibold' : 'text-muted'">{{ entry.preview?.mine ? 'Du: ' : '' }}{{ entry.preview?.text }}</p>
                            <span v-if="entry.unread" class="min-w-6 rounded-full bg-accent px-1.5 text-center text-xs leading-6 font-semibold text-white">{{ entry.unread }}<span class="sr-only"> ungelesen</span></span>
                        </div>
                    </div>
                </Link>
            </li>
        </ul>

        <template v-if="fresh.length">
            <h2 class="px-2.5 pt-4 pb-1.5 font-sans text-sm font-semibold tracking-normal text-muted">Neuen Chat beginnen</h2>
            <ul class="space-y-0.5">
                <li v-for="member in fresh" :key="member.id">
                    <button type="button" class="flex w-full items-center gap-3 rounded-2xl p-2.5 text-left hover:bg-canvas" @click="open(member)">
                        <Avatar :person="member" :size="44" />
                        <span class="truncate font-medium">{{ member.name }}</span>
                    </button>
                </li>
            </ul>
        </template>
        <p v-if="!members.length && !conversations.length" class="p-3 text-muted">Sobald weitere Mitglieder da sind, kannst du ihnen hier privat schreiben.</p>
    </div>
</template>
