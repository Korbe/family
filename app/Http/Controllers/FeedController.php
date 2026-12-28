<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Models\Family;
use App\Models\FeedMessage;
use App\Models\User;
use App\Notifications\FeedMessagePosted;
use App\Services\ChatOverview;
use App\Services\OneTimeMedia;
use App\Services\PhotoStore;
use App\Support\CurrentFamily;
use App\Support\Present;
use App\Support\ProfileCompletion;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    private const PAGE_SIZE = 40;

    /** Auch in resources/js/lib/thread.ts */
    private const RECENT = 50;

    public function index(Request $request, CurrentFamily $current): Response
    {
        return Inertia::render('Feed', [
            'timeline' => $this->page($current, $request->user()),
            'completion' => ProfileCompletion::for($request->user()),
            'upcoming' => $current->family->events()->with('creator')
                ->where('ends_at', '>=', now())
                ->where('starts_at', '<=', now()->addDays(7))
                ->orderBy('starts_at')->limit(3)->get()
                ->map(fn ($event) => Present::event($event)),
        ]);
    }

    public function older(Request $request, CurrentFamily $current): JsonResponse
    {
        $data = $request->validate(['before' => ['required', 'integer', 'min:1']]);

        return response()->json($this->page($current, $request->user(), (int) $data['before']));
    }

    /** Wird vom Client alle paar Sekunden abgefragt, solange der Feed sichtbar ist. */
    public function updates(Request $request, CurrentFamily $current, ChatOverview $overview): JsonResponse
    {
        $data = $request->validate([
            'after' => ['required', 'integer', 'min:0'],
            'after_notice' => ['required', 'integer', 'min:0'],
        ]);
        $user = $request->user();

        // Das Zeitfenster fängt Nachrichten auf, deren Transaktion (Fotos) später
        // abgeschlossen wurde als die einer höheren ID. Doppelte filtert der Client.
        $messages = $this->messages($current, $user)
            ->where(fn ($query) => $query
                ->where('id', '>', $data['after'])
                ->orWhere('created_at', '>=', now()->subMinute()))
            ->orderBy('id')->limit(100)->get();

        $recentIds = $current->family->feedMessages()->orderByDesc('id')->limit(self::RECENT)->pluck('id');

        return response()->json([
            'items' => $messages->map(fn (FeedMessage $message) => Present::feedMessage($message, $current))
                ->concat($this->notices($current, $user)->where('id', '>', $data['after_notice'])->get()
                    ->map(fn ($notice) => Present::notice($notice))),
            // Die noch vorhandenen Nachrichten: Was fehlt, wurde gelöscht. Geänderte bringen ihren Text mit.
            'recent' => $this->recent($current, $user, $recentIds),
            'unread' => $overview->unreadCounts($current, $user),
        ]);
    }

    public function store(StoreMessageRequest $request, CurrentFamily $current, PhotoStore $photos): JsonResponse
    {
        $user = $request->user();
        $message = $photos->createWithPhotos(
            $request->file('photos', []),
            fn () => $current->family->feedMessages()->create(['user_id' => $user->id, ...$request->message()]),
        );

        Notification::send(
            $current->family->members()->whereKeyNot($user->id)->wherePivot('push_feed', true)->whereHas('pushSubscriptions')->get(),
            new FeedMessagePosted($message, $current->family),
        );

        return response()->json($this->fresh($current, $user, $message->id), 201);
    }

    /** Liefert die Adressen genau einmal. */
    public function reveal(Request $request, CurrentFamily $current, Family $family, FeedMessage $feedMessage, OneTimeMedia $once): JsonResponse
    {
        $once->open($feedMessage, $request->user());

        return response()->json(['photos' => Present::photos($feedMessage, $current)]);
    }

    public function hide(Request $request, CurrentFamily $current, Family $family, FeedMessage $feedMessage, OneTimeMedia $once): JsonResponse
    {
        $once->close($feedMessage, $request->user());

        return response()->json(status: 204);
    }

    public function read(Request $request, CurrentFamily $current): JsonResponse
    {
        $data = $request->validate(['id' => ['required', 'integer', 'min:0']]);
        $latest = (int) $current->family->feedMessages()->max('id');
        $read = max($current->membership->last_read_feed_message_id, min((int) $data['id'], $latest));
        $current->membership->update(['last_read_feed_message_id' => $read]);

        return response()->json(['read' => $read]);
    }

    public function update(UpdateMessageRequest $request, CurrentFamily $current, Family $family, FeedMessage $feedMessage): JsonResponse
    {
        Gate::authorize('update', $feedMessage);
        $request->apply($feedMessage);

        return response()->json($this->fresh($current, $request->user(), $feedMessage->id));
    }

    public function destroy(CurrentFamily $current, Family $family, FeedMessage $feedMessage): JsonResponse
    {
        Gate::authorize('delete', $feedMessage);
        // Fotos und Likes gehen mit.
        $feedMessage->delete();

        return response()->json(['deleted' => $feedMessage->id]);
    }

    public function like(Request $request, CurrentFamily $current, Family $family, FeedMessage $feedMessage): JsonResponse
    {
        $feedMessage->likes()->createOrFirst(['user_id' => $request->user()->id]);

        return $this->likeState($request->user(), $feedMessage);
    }

    public function unlike(Request $request, CurrentFamily $current, Family $family, FeedMessage $feedMessage): JsonResponse
    {
        $feedMessage->likes()->where('user_id', $request->user()->id)->delete();

        return $this->likeState($request->user(), $feedMessage);
    }

    private function likeState(User $user, FeedMessage $message): JsonResponse
    {
        return response()->json([
            'likes' => $message->likes()->count(),
            'liked' => $message->likes()->where('user_id', $user->id)->exists(),
        ]);
    }

    /** @return array<string, mixed> */
    private function fresh(CurrentFamily $current, User $user, int $id): array
    {
        return Present::feedMessage($this->messages($current, $user)->findOrFail($id), $current);
    }

    /** @return array{items: Collection<int, array<string, mixed>>, has_more: bool} */
    private function page(CurrentFamily $current, User $user, ?int $before = null): array
    {
        $rows = $this->messages($current, $user)
            ->when($before, fn ($query) => $query->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
        $hasMore = $rows->count() > self::PAGE_SIZE;
        $rows = $rows->take(self::PAGE_SIZE);

        // Persönliche Hinweise genau für den Zeitraum dieser Seite.
        $until = $before ? $current->family->feedMessages()->whereKey($before)->value('created_at') : null;
        $notices = $this->notices($current, $user)
            ->when($hasMore, fn ($query) => $query->where('created_at', '>=', $rows->last()->created_at))
            ->when($until, fn ($query) => $query->where('created_at', '<', $until))
            ->orderByDesc('id')->limit(100)->get();

        return [
            'items' => $rows->map(fn (FeedMessage $message) => Present::feedMessage($message, $current))
                ->concat($notices->map(fn ($notice) => Present::notice($notice)))
                ->sortBy([['created_at', 'asc'], ['id', 'asc']])->values(),
            'has_more' => $hasMore,
        ];
    }

    /** @return HasMany<FeedMessage, Family> */
    private function messages(CurrentFamily $current, User $user): HasMany
    {
        return $current->family->feedMessages()
            ->with(['media', 'views', 'user.palette', 'user.media'])
            ->withCount('likes')
            ->withExists(['likes as liked' => fn ($query) => $query->where('user_id', $user->id)]);
    }

    /** Immer auf die eigene Person eingeschränkt. */
    private function notices(CurrentFamily $current, User $user): HasMany
    {
        return $current->family->systemNotifications()->where('user_id', $user->id);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function recent(CurrentFamily $current, User $user, Collection $ids): Collection
    {
        return $current->family->feedMessages()->whereKey($ids)->select(['id', 'user_id', 'body', 'view_once', 'edited_at'])->with(['media', 'views'])
            ->withCount('likes')
            ->withExists(['likes as liked' => fn ($query) => $query->where('user_id', $user->id)])
            ->get()
            ->map(fn (FeedMessage $message) => Present::recentMessage($message, $current)
                + ['likes' => (int) $message->likes_count, 'liked' => (bool) $message->liked]);
    }
}
