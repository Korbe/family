<?php

namespace App\Http\Controllers;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\User;
use App\Services\FamilyMembers;
use App\Support\CurrentFamily;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function index(CurrentFamily $current): Response
    {
        return Inertia::render('members/Index', [
            'members' => $current->family->members()->with(['palette', 'media'])->orderBy('first_name')->get()
                ->map(fn (User $member) => Present::person($member, $current) + [
                    'is_admin' => $member->pivot->role === FamilyRole::Admin->value,
                ]),
        ]);
    }

    public function show(Request $request, CurrentFamily $current, Family $family, User $member): Response
    {
        $member->load(['profile', 'palette', 'media']);

        return Inertia::render('members/Show', [
            'member' => Present::person($member, $current) + [
                'email' => $member->email,
                'birth_date' => $member->profile?->birth_date?->format('Y-m-d'),
                'phone' => $member->profile?->phone,
                'address' => $member->profile?->address(),
                'is_admin' => $member->membershipIn($family->id)->role === FamilyRole::Admin,
                'is_me' => $member->is($request->user()),
            ],
        ]);
    }

    public function update(Request $request, CurrentFamily $current, Family $family, User $member, FamilyMembers $members): RedirectResponse
    {
        Gate::authorize('manage', $family);
        $data = $request->validate(['role' => ['required', Rule::enum(FamilyRole::class)]]);
        $members->changeRole($member->membershipIn($family->id), FamilyRole::from($data['role']), $request->user());

        return back()->with('status', 'Rolle geändert.');
    }

    public function destroy(Request $request, Family $family, User $member, FamilyMembers $members): RedirectResponse
    {
        Gate::authorize('manage', $family);
        $members->remove($member->membershipIn($family->id), $request->user());

        return $member->is($request->user())
            ? redirect()->route('home')
            : redirect()->route('family.members', $family)->with('status', "{$member->first_name} ist nicht mehr in der Familie.");
    }
}
