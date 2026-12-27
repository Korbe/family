<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventRequest;
use App\Models\CalendarEvent;
use App\Models\Family;
use App\Models\User;
use App\Support\Birthday;
use App\Support\CurrentFamily;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request, CurrentFamily $current): Response
    {
        $data = $request->validate(['monat' => ['nullable', 'date_format:Y-m', 'after:1900-01', 'before:2200-01']]);
        $timezone = config('family.timezone');
        $today = CarbonImmutable::now($timezone);
        $month = isset($data['monat'])
            ? CarbonImmutable::createFromFormat('!Y-m', $data['monat'], $timezone)
            : $today->startOfMonth();

        // Sichtbares Raster samt Randtagen, plus ein Tag Puffer für andere Zeitzonen.
        $from = $month->startOfWeek()->subDay();
        $to = $month->endOfMonth()->endOfWeek()->addDay();
        $user = $request->user();

        return Inertia::render('Calendar', [
            'month' => $month->format('Y-m'),
            'events' => $current->family->events()->with('creator')
                ->where('starts_at', '<=', $to->utc())->where('ends_at', '>=', $from->utc())
                ->orderBy('starts_at')->get()
                ->map(fn (CalendarEvent $event) => Present::event($event, $user)),
            'birthdays' => $this->birthdays($current, $from, $to),
            'upcoming' => $current->family->events()->with('creator')
                ->where('ends_at', '>=', now())->orderBy('starts_at')->limit(8)->get()
                ->map(fn (CalendarEvent $event) => Present::event($event, $user)),
            'upcoming_birthdays' => $this->birthdays($current, $today->startOfDay(), $today->addDays(60)),
        ]);
    }

    public function store(EventRequest $request, CurrentFamily $current): RedirectResponse
    {
        $current->family->events()->create($request->eventData() + ['created_by' => $request->user()->id]);

        return back()->with('status', 'Termin gespeichert.');
    }

    public function update(EventRequest $request, Family $family, CalendarEvent $event): RedirectResponse
    {
        Gate::authorize('update', $event);
        $event->update($request->eventData());

        return back()->with('status', 'Termin geändert.');
    }

    public function destroy(Family $family, CalendarEvent $event): RedirectResponse
    {
        Gate::authorize('delete', $event);
        $event->delete();

        return back()->with('status', 'Termin gelöscht.');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function birthdays(CurrentFamily $current, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $current->family->members()->with('profile')->get()
            ->filter(fn (User $member) => $member->profile?->birth_date !== null)
            ->flatMap(fn (User $member) => collect(range($from->year, $to->year))
                ->map(fn (int $year) => ['member' => $member, 'date' => Birthday::inYear($member->profile->birth_date, $year)]))
            ->filter(fn (array $entry) => $entry['date']->format('Y-m-d') >= $from->format('Y-m-d')
                && $entry['date']->format('Y-m-d') <= $to->format('Y-m-d')
                && $entry['date']->year > $entry['member']->profile->birth_date->year)
            ->map(fn (array $entry) => [
                'member_id' => $entry['member']->id,
                'name' => $entry['member']->first_name,
                'date' => $entry['date']->format('Y-m-d'),
                'age' => $entry['date']->year - $entry['member']->profile->birth_date->year,
            ])
            ->sortBy('date')->values();
    }
}
