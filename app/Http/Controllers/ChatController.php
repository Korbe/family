<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Models\Family;
use App\Models\PrivateConversation;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Notifications\PrivateMessageReceived;
use App\Services\ChatOverview;
use App\Services\PhotoStore;
use App\Services\PrivateChats;
use App\Support\CurrentFamily;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    private const PAGE_SIZE = 40;

    public function __construct(private readonly ChatOverview $overview) {}

    public function index(Request $request, CurrentFamily $current): Response
    {
        return Inertia::render('chats/Index', $this->list($request->user(), $current));
    }

    public function open(Request $request, CurrentFamily $current, PrivateChats $chats): RedirectResponse
    {
        $data = $request->validate(['member_id' => ['required', 'integer']]);
        $user = $request->user();
        $other = $current->family->members()->whereKeyNot($user->id)->find($data['member_id'])
            ?? throw ValidationException::withMessages(['member_id' => 'Diese Person ist nicht in der Familie.']);

        return redirect()->route('family.chats.show', [$current->family, $chats->open($current->family, $user, $other)]);
    }

    public function show(Request $request, CurrentFamily $current, Family $family, PrivateConversation $conversation): Response
    {
        $this->ensureVisible($conversation);
        $user = $request->user();

        return Inertia::render('chats/Show', [
            ...$this->list($user, $current),
            'conversation' => [
                'id' => $conversation->id,
                'other' => $this->other($conversation, $user, $current),
                'can_send' => $user->can('send', $conversation),
            ],
            'timeline' => $this->page($conversation, $current),
            // Vorbereiteter Text, etwa bei der Antwort auf eine Meldung.
            'draft' => $request->session()->get('draft'),
        ]);
    }

    public function older(Request $request, CurrentFamily $current, Family $family, PrivateConversation $conversation): JsonResponse
    {
        $this->ensureVisible($conversation);
        $data = $request->validate(['before' => ['required', 'integer', 'min:1']]);

        return response()->json($this->page($conversation, $current, (int) $data['before']));
    }

    public function updates(Request $request, CurrentFamily $current, Family $family, PrivateConversation $conversation): JsonResponse
    {
        $this->ensureVisible($conversation);
        $data = $request->validate(['after' => ['required', 'integer', 'min:0']]);

        $messages = $conversation->messages()->with(['media', 'user.palette', 'user.media'])
            ->where(fn ($query) => $query
                ->where('id', '>', $data['after'])
                ->orWhere('created_at', '>=', now()->subMinute()))
            ->orderBy('id')->limit(100)->get();

        return response()->json([
            'items' => $messages->map(fn (PrivateMessage $message) => Present::privateMessage($message, $current)),
            'unread' => $this->overview->unreadCounts($current, $request->user()),
        ]);
    }

    public function store(StoreMessageRequest $request, CurrentFamily $current, Family $family, PrivateConversation $conversation, PhotoStore $photos): JsonResponse
    {
        $this->ensureVisible($conversation);
        Gate::authorize('send', $conversation);
        $user = $request->user();

        $message = $photos->createWithPhotos($request->file('photos', []), function () use ($conversation, $user, $request) {
            $conversation->update(['last_message_at' => now()]);

            return $conversation->messages()->create(['user_id' => $user->id, 'body' => $request->validated('body')]);
        });

        $family->members()
            ->whereKeyNot($user->id)
            ->whereIn('users.id', $conversation->participants()->select('users.id'))
            ->wherePivot('push_private', true)
            ->whereHas('pushSubscriptions')
            ->get()
            ->each(fn (User $member) => $member->notify(new PrivateMessageReceived($conversation, $family, $user->first_name)));

        return response()->json(
            Present::privateMessage($message->load(['media', 'user.palette', 'user.media']), $current), 201,
        );
    }

    public function read(Request $request, CurrentFamily $current, Family $family, PrivateConversation $conversation): JsonResponse
    {
        $this->ensureVisible($conversation);
        $data = $request->validate(['id' => ['required', 'integer', 'min:0']]);
        $participant = $conversation->participants()->findOrFail($request->user()->id);
        $read = max($participant->pivot->last_read_message_id, min((int) $data['id'], (int) $conversation->messages()->max('id')));
        $conversation->participants()->updateExistingPivot($request->user()->id, ['last_read_message_id' => $read]);

        return response()->json(['read' => $read]);
    }

    /** Fremde Chats verhalten sich wie nicht vorhandene. */
    private function ensureVisible(PrivateConversation $conversation): void
    {
        abort_unless(Gate::allows('view', $conversation), 404);
    }

    /** @return array<string, mixed> */
    private function page(PrivateConversation $conversation, CurrentFamily $current, ?int $before = null): array
    {
        $rows = $conversation->messages()->with(['media', 'user.palette', 'user.media'])
            ->when($before, fn ($query) => $query->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();

        return [
            'items' => $rows->take(self::PAGE_SIZE)->reverse()->values()
                ->map(fn (PrivateMessage $message) => Present::privateMessage($message, $current)),
            'has_more' => $rows->count() > self::PAGE_SIZE,
        ];
    }

    /** @return array<string, mixed>|null */
    private function other(PrivateConversation $conversation, User $user, CurrentFamily $current): ?array
    {
        $other = $conversation->participants()->with(['palette', 'media'])->whereKeyNot($user->id)->first();

        return $other ? Present::person($other, $current) : null;
    }

    /** @return array<string, mixed> */
    private function list(User $user, CurrentFamily $current): array
    {
        $unread = $this->overview->unreadByConversation($current, $user);

        $conversations = $current->family->conversations()
            ->whereNotNull('last_message_at')
            ->whereHas('participants', fn ($query) => $query->whereKey($user->id))
            ->with(['participants.palette', 'participants.media', 'latestMessage'])
            ->withExists(['latestMessage as latest_has_media' => fn ($query) => $query->whereHas('media')])
            ->orderByDesc('last_message_at')->get();

        return [
            'conversations' => $conversations->map(function (PrivateConversation $conversation) use ($user, $current, $unread) {
                $other = $conversation->participants->firstWhere('id', '!=', $user->id);
                $latest = $conversation->latestMessage;

                return [
                    'id' => $conversation->id,
                    'other' => $other ? Present::person($other, $current) : null,
                    'preview' => $latest ? [
                        'mine' => $latest->user_id === $user->id,
                        'text' => $latest->body !== null
                            ? Str::limit($latest->body, 80)
                            : ($conversation->latest_has_media ? 'Foto' : ''),
                    ] : null,
                    'last_message_at' => $conversation->last_message_at->toIso8601String(),
                    'unread' => $unread[$conversation->id] ?? 0,
                ];
            }),
            'members' => $current->family->members()->with(['palette', 'media'])->whereKeyNot($user->id)
                ->orderBy('first_name')->get()->map(fn (User $member) => Present::person($member, $current)),
        ];
    }
}
