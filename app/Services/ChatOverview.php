<?php

namespace App\Services;

use App\Models\PrivateMessage;
use App\Models\User;
use App\Support\CurrentFamily;

class ChatOverview
{
    /** @return array{feed: int, chats: int} Ungelesenes nur in der aktiven Familie */
    public function unreadCounts(CurrentFamily $current, User $user): array
    {
        return [
            'feed' => $current->family->feedMessages()
                ->where('id', '>', $current->membership->last_read_feed_message_id)
                ->where('user_id', '!=', $user->id)
                ->count(),
            'chats' => array_sum($this->unreadByConversation($current, $user)),
        ];
    }

    /** @return array<int, int> Chat-ID => Anzahl ungelesener Nachrichten */
    public function unreadByConversation(CurrentFamily $current, User $user): array
    {
        return PrivateMessage::query()
            ->join('private_conversations as c', 'c.id', '=', 'private_messages.private_conversation_id')
            ->join('private_conversation_participants as p', 'p.private_conversation_id', '=', 'c.id')
            ->where('c.family_id', $current->family->id)
            ->where('p.user_id', $user->id)
            ->where('private_messages.user_id', '!=', $user->id)
            ->whereColumn('private_messages.id', '>', 'p.last_read_message_id')
            ->groupBy('c.id')
            ->selectRaw('c.id as conversation_id, count(*) as unread')
            ->pluck('unread', 'conversation_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }
}
