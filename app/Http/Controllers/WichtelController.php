<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WichtelParticipant;
use App\Models\WichtelRound;
use App\Services\WichtelDraw;
use App\Support\CurrentFamily;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WichtelController extends Controller
{
    public function __construct(private readonly WichtelDraw $draw) {}

    public function show(Request $request, CurrentFamily $current): Response
    {
        $round = $current->family->wichtelRounds()->first();

        return Inertia::render('Wichteln', [
            'round' => $round ? $this->round($round, $request->user(), $current) : null,
            'min_participants' => WichtelDraw::MIN_PARTICIPANTS,
        ]);
    }

    public function store(Request $request, CurrentFamily $current): RedirectResponse
    {
        Gate::authorize('manage', $current->family);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $this->draw->start($current->family, $request->user(), $data['name']);

        return back()->with('status', 'Die Runde ist eröffnet.');
    }

    public function wish(Request $request, CurrentFamily $current): RedirectResponse
    {
        $data = $request->validate(['wish' => ['required', 'string', 'max:500']]);
        $this->draw->saveWish($current->family, $request->user(), $data['wish']);

        return back()->with('status', 'Dein Wunsch ist gespeichert.');
    }

    public function withdraw(Request $request, CurrentFamily $current): RedirectResponse
    {
        $this->draw->withdraw($current->family, $request->user());

        return back()->with('status', 'Du machst nicht mehr mit.');
    }

    public function draw(Request $request, CurrentFamily $current): RedirectResponse
    {
        Gate::authorize('manage', $current->family);
        $this->draw->draw($current->family, $request->user());

        return back()->with('status', 'Ausgelost!');
    }

    public function destroy(Request $request, CurrentFamily $current): RedirectResponse
    {
        Gate::authorize('manage', $current->family);
        $this->draw->end($current->family, $request->user());

        return back()->with('status', 'Die Runde ist beendet.');
    }

    /**
     * Auch die Verwaltung erfährt weder fremde Wünsche noch fremde Lose.
     *
     * @return array<string, mixed>
     */
    private function round(WichtelRound $round, User $user, CurrentFamily $current): array
    {
        $participants = $round->participants()->with(['user.palette', 'user.media'])->get();
        $mine = $participants->firstWhere('user_id', $user->id);
        $recipient = $mine?->recipient_id ? $participants->firstWhere('user_id', $mine->recipient_id) : null;

        return [
            'name' => $round->name,
            'drawn' => $round->drawn_at !== null,
            'my_wish' => $mine?->wish,
            'recipient' => $recipient
                ? ['person' => Present::person($recipient->user, $current), 'wish' => $recipient->wish]
                : null,
            'participants' => $participants
                ->map(fn (WichtelParticipant $participant) => Present::person($participant->user, $current))
                ->sortBy('name')->values(),
            'missing' => $current->family->members()
                ->whereNotIn('users.id', $participants->pluck('user_id'))
                ->orderBy('first_name')->pluck('first_name'),
        ];
    }
}
