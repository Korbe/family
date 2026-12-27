<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaletteRequest;
use App\Models\Family;
use App\Services\DataEraser;
use App\Services\PhotoStore;
use App\Support\ColorPalette;
use App\Support\PhotoRules;
use App\Support\Present;
use App\Support\ProfileCompletion;
use App\Support\ProfileRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use NotificationChannels\WebPush\PushSubscription;

class AccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user()->load(['profile', 'palette']);

        return Inertia::render('Account', [
            'profile' => [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'birth_date' => $user->profile?->birth_date?->format('Y-m-d'),
                'phone' => $user->profile?->phone,
                'street' => $user->profile?->street,
                'house_number' => $user->profile?->house_number,
                'postal_code' => $user->profile?->postal_code,
                'city' => $user->profile?->city,
            ],
            'palette' => $user->palette?->only(['source', 'preset', 'bubble_color']),
            'presets' => ColorPalette::PRESETS,
            'completion' => ProfileCompletion::for($user),
        ]);
    }

    public function palette(PaletteRequest $request): RedirectResponse
    {
        $request->save();

        return back()->with('status', 'Deine Farbe ist gespeichert.');
    }

    public function storeAvatar(Request $request, PhotoStore $photos): RedirectResponse
    {
        $request->validate(['photo' => ['required', ...PhotoRules::file(gif: false)]]);
        $photos->createWithPhotos([$request->file('photo')], fn () => $request->user(), 'avatar', 512);

        return back()->with('status', 'Profilbild gespeichert.');
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        $request->user()->clearMediaCollection('avatar');

        return back()->with('status', 'Profilbild entfernt.');
    }

    /** Auskunft nach Art. 15 und 20 DSGVO: alles, was die Person selbst eingegeben hat. */
    public function export(Request $request): JsonResponse
    {
        $user = $request->user()->load(['profile', 'palette']);
        $files = fn ($model) => $model->getMedia('photos')->pluck('file_name');

        $families = $user->families()->get()->map(fn (Family $family) => [
            'name' => $family->name,
            'rolle' => $family->pivot->role,
            'mitglied_seit' => $family->pivot->created_at,
            'feed' => $family->feedMessages()->with('media')->where('user_id', $user->id)->get()
                ->map(fn ($message) => ['text' => $message->body, 'fotos' => $files($message), 'zeit' => $message->created_at]),
            'private_nachrichten' => $family->conversations()
                ->whereHas('participants', fn ($query) => $query->whereKey($user->id))
                ->with(['messages' => fn ($query) => $query->where('user_id', $user->id)->with('media')])->get()
                ->flatMap->messages
                ->map(fn ($message) => ['text' => $message->body, 'fotos' => $files($message), 'zeit' => $message->created_at]),
            'termine' => $family->events()->where('created_by', $user->id)->get()->map(fn ($event) => Present::event($event->setRelation('creator', $user))),
            'galerie' => $family->photos()->with('media')->where('user_id', $user->id)->get()
                ->map(fn ($photo) => ['beschriftung' => $photo->caption, 'fotos' => $files($photo), 'zeit' => $photo->created_at]),
            'wichtelwunsch' => $family->wichtelRounds()->first()?->participants()->where('user_id', $user->id)->value('wish'),
            'hinweise' => $family->systemNotifications()->where('user_id', $user->id)->get(['body', 'created_at']),
        ]);

        return response()->json([
            'konto' => $user->only(['first_name', 'last_name', 'email', 'created_at']),
            'profil' => $user->profile?->only(array_keys(ProfileRules::rules())),
            'farbe' => $user->palette?->bubble_color,
            'familien' => $families,
            'meldungen' => $user->reports()->get(['type', 'status', 'body', 'page', 'device', 'created_at']),
        ], options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ->header('Content-Disposition', 'attachment; filename="family-sync-meine-daten.json"')
            ->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, DataEraser $eraser): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        $user = $request->user();

        if ($blocking = $eraser->familiesBlockingDeletion($user)) {
            throw ValidationException::withMessages([
                'password' => 'Übertrage zuerst die Verwaltung dieser Familien: '.implode(', ', $blocking).'.',
            ]);
        }

        Auth::logout();
        $eraser->deleteUser($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect()->route('login')->with('status', 'Dein Konto wurde gelöscht.');
    }

    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH, $this->knownPushHost(...)],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $request->user()->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], 'aes128gcm');

        return response()->json(status: 201);
    }

    public function unsubscribe(Request $request): \Illuminate\Http\Response
    {
        $request->user()->deletePushSubscription($request->validate(['endpoint' => ['required', 'string']])['endpoint']);

        return response()->noContent();
    }

    private function knownPushHost(string $attribute, mixed $value, callable $fail): void
    {
        $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

        foreach (config('family.push_hosts') as $known) {
            if ($host === $known || str_ends_with($host, '.'.$known)) {
                return;
            }
        }

        $fail('Dieser Push-Dienst wird nicht unterstützt.');
    }
}
