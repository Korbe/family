<?php

namespace App\Services;

use App\Models\FeedMessage;
use App\Models\PrivateMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** „Einmal ansehen“: Jede Person öffnet genau einmal, danach verschwinden die Dateien vom Server. */
class OneTimeMedia
{
    /** Sofort als angesehen vermerkt, damit auch ein Neuladen kein zweites Mal erlaubt. */
    public function open(FeedMessage|PrivateMessage $message, User $user): void
    {
        abort_unless($message->view_once && $message->user_id !== $user->id, 403);
        abort_unless($message->hasMedia('photos'), 410);

        $view = $message->views()->createOrFirst(['user_id' => $user->id], ['opened_at' => now()]);
        abort_unless($view->wasRecentlyCreated, 410);
    }

    public function close(FeedMessage|PrivateMessage $message, User $user): void
    {
        $message->views()->where('user_id', $user->id)->whereNull('closed_at')->update(['closed_at' => now()]);
        $this->purgeIfSeen($message);
    }

    /** Für alles, was nicht sauber geschlossen oder nie geöffnet wurde. */
    public function purgeFinished(): int
    {
        $purged = 0;
        $expired = now()->subDays(config('family.view_once_days'));

        foreach ([FeedMessage::class, PrivateMessage::class] as $class) {
            $class::query()->where('view_once', true)->whereHas('media')
                ->where(fn (Builder $query) => $query->where('created_at', '<', $expired)->orWhereHas('views'))
                ->chunkById(100, function ($messages) use ($expired, &$purged) {
                    foreach ($messages as $message) {
                        $purged += (int) $this->purgeIfSeen($message, $message->created_at->lt($expired));
                    }
                });
        }

        return $purged;
    }

    private function purgeIfSeen(FeedMessage|PrivateMessage $message, bool $expired = false): bool
    {
        if (! $message->view_once || (! $expired && ! $this->seenByAll($message))) {
            return false;
        }

        $message->clearMediaCollection('photos');

        return true;
    }

    private function seenByAll(FeedMessage|PrivateMessage $message): bool
    {
        if ($message->views()->running()->exists() || ! $message->views()->exists()) {
            return false;
        }

        $people = $message instanceof FeedMessage
            ? $message->family->memberships()->select('user_id')
            : $message->conversation->participants()->select('users.id');

        return User::query()->whereIn('id', $people)->whereKeyNot($message->user_id)
            ->whereNotIn('id', $message->views()->select('user_id'))->doesntExist();
    }
}
