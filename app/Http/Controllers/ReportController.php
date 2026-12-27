<?php

namespace App\Http\Controllers;

use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Models\Report;
use App\Services\PrivateChats;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /** Formular und eigene Meldungen. */
    public function create(Request $request): Response
    {
        return Inertia::render('reports/Create', [
            'type' => ReportType::tryFrom((string) $request->query('art')) ?? ReportType::Wish,
            'page' => $this->cleanPage($request->query('seite')),
            'reports' => $request->user()->reports()->latest('id')->limit(50)->get()
                ->map(fn (Report $report) => Present::report($report)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(ReportType::class)],
            'body' => ['required', 'string', 'max:2000'],
            'page' => ['nullable', 'string', 'max:2000'],
        ]);
        $isBug = $data['type'] === ReportType::Bug->value;

        $request->user()->reports()->create([
            'type' => $data['type'],
            'body' => $data['body'],
            'page' => $isBug ? $this->cleanPage($data['page'] ?? null) : null,
            'device' => $isBug ? Str::limit((string) $request->userAgent(), 250) : null,
        ]);

        return redirect()->route('reports.create')->with('status', 'Danke, ist angekommen!');
    }

    /** Eingang des Super-Admins. */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Report::class);
        $closed = $request->boolean('erledigt');
        $active = Report::query()->whereIn('status', ReportStatus::ACTIVE)->count();
        $page = Report::query()->with('user')
            ->when($closed, fn ($query) => $query->whereNotIn('status', ReportStatus::ACTIVE), fn ($query) => $query->whereIn('status', ReportStatus::ACTIVE))
            ->latest('id')->simplePaginate(50)->withQueryString();

        $me = $request->user();
        $reachable = $me->families()->with('members:id')->get()->flatMap->members->pluck('id')->unique();

        return Inertia::render('reports/Index', [
            'reports' => collect($page->items())->map(fn (Report $report) => Present::report($report) + [
                'author' => $report->user->name,
                'reply' => match (true) {
                    $report->user_id === $me->id => null,
                    $reachable->contains($report->user_id) => 'chat',
                    default => 'mail',
                },
                // Nur nötig, wenn es keine gemeinsame Familie und damit keinen Chat gibt.
                'email' => $reachable->contains($report->user_id) ? null : $report->user->email,
                'page' => $report->page,
                'device' => $report->device,
            ]),
            'closed' => $closed,
            'counts' => ['active' => $active, 'closed' => Report::query()->count() - $active],
            'previous' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ]);
    }

    public function update(Request $request, Report $report): RedirectResponse
    {
        Gate::authorize('update', $report);
        $report->update($request->validate(['status' => ['required', Rule::enum(ReportStatus::class)]]));

        return back()->with('status', 'Status geändert.');
    }

    /** Öffnet den privaten Chat in einer gemeinsamen Familie und bereitet die Antwort vor. */
    public function reply(Request $request, Report $report, PrivateChats $chats): RedirectResponse
    {
        Gate::authorize('update', $report);
        $user = $request->user();
        $other = $report->user;
        abort_if($other->is($user), 404);

        // Die zuletzt benutzte Familie zuerst, falls es mehrere gemeinsame gibt.
        $family = $user->families()
            ->whereHas('members', fn ($query) => $query->whereKey($other->id))
            ->orderByRaw('families.id = ? desc', [$user->last_family_id ?? 0])->orderBy('families.id')->firstOrFail();

        $subject = $report->type === ReportType::Bug ? 'Zu deiner Fehlermeldung' : 'Zu deinem Wunsch';

        return redirect()->route('family.chats.show', [$family, $chats->open($family, $user, $other)])
            ->with('draft', $subject.' „'.Str::limit(Str::squish($report->body), 120)."“:\n");
    }

    public function destroy(Report $report): RedirectResponse
    {
        Gate::authorize('delete', $report);
        $report->delete();

        return back()->with('status', 'Meldung gelöscht.');
    }

    /** Nur der Pfad, ohne Familie, Einladungs-Token und Suchparameter: Der Super-Admin hat keinen Einblick in Familien. */
    private function cleanPage(mixed $page): ?string
    {
        if (! is_string($page) || ! str_starts_with($page, '/')) {
            return null;
        }
        $path = preg_replace(['~[?#].*$~s', '~^/familie/[^/]+~', '~^(/einladung|/reset-password)/.*~s'], ['', '', '$1'], $page);

        return Str::limit($path ?: '/', 190);
    }
}
