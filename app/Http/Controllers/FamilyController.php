<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Services\DataEraser;
use App\Services\FamilyMembers;
use App\Support\CurrentFamily;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FamilyController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('families/Create');
    }

    public function store(Request $request, FamilyMembers $members): RedirectResponse
    {
        Gate::authorize('create', Family::class);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);

        return redirect()->route('family.feed', $members->createFamily($request->user(), $data['name']));
    }

    public function settings(Request $request, CurrentFamily $current): Response
    {
        $invitations = $request->user()->can('invite', $current->family)
            ? $current->family->invitations()->open()->latest('id')->get()
                ->map(fn ($invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'shared' => $invitation->shared,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                ])
            : [];

        return Inertia::render('families/Settings', [
            'preferences' => $current->membership->only(['push_feed', 'push_private', 'push_reminders']),
            'invitations' => $invitations,
        ]);
    }

    public function update(Request $request, CurrentFamily $current): RedirectResponse
    {
        Gate::authorize('manage', $current->family);
        $current->family->update($request->validate(['name' => ['required', 'string', 'max:80']]));

        return back()->with('status', 'Name gespeichert.');
    }

    public function preferences(Request $request, CurrentFamily $current): RedirectResponse
    {
        $current->membership->update($request->validate([
            'push_feed' => ['required', 'boolean'],
            'push_private' => ['required', 'boolean'],
            'push_reminders' => ['required', 'boolean'],
        ]));

        return back()->with('status', 'Benachrichtigungen gespeichert.');
    }

    public function leave(Request $request, CurrentFamily $current, FamilyMembers $members): RedirectResponse
    {
        $members->remove($current->membership, $request->user());

        return redirect()->route('home');
    }

    public function destroy(Request $request, CurrentFamily $current, DataEraser $eraser): RedirectResponse
    {
        Gate::authorize('manage', $current->family);
        $request->validate(
            ['name' => ['required', Rule::in([$current->family->name])]],
            ['name.in' => 'Der Name stimmt nicht überein.'],
        );
        $eraser->deleteFamily($current->family, $request->user());

        return redirect()->route('home');
    }
}
