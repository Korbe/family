<?php

namespace App\Providers;

use App\Listeners\LogAuthentication;
use App\Models\Family;
use App\Models\FeedMessage;
use App\Models\GalleryPhoto;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Support\CurrentFamily;
use App\Support\PersonalMail;
use App\Support\Present;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Ohne geprüfte Mitgliedschaft gibt es keinen Familienkontext.
        $this->app->bind(CurrentFamily::class, fn ($app) => $app['request']->attributes->get(CurrentFamily::class)
            ?? throw new LogicException('Kein Familienkontext: Route läuft nicht durch EnsureFamilyMember.'));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Relation::enforceMorphMap([
            'user' => User::class,
            'feed_message' => FeedMessage::class,
            'private_message' => PrivateMessage::class,
            'gallery_photo' => GalleryPhoto::class,
        ]);

        // Explizit, damit {family} auch ohne Family-Parameter im Controller aufgelöst wird.
        Route::model('family', Family::class);

        if ($proxies = config('family.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->uncompromised()
            : Password::min(8));

        Event::subscribe(LogAuthentication::class);

        ResetPassword::toMailUsing(fn (User $user, string $token) => PersonalMail::make(
            subject: 'Neues Passwort für die Family Sync',
            colors: Present::palette($user),
            name: $user->name,
            bubble: 'Ich brauche ein neues Passwort.',
            action: 'Passwort neu setzen',
            url: route('password.reset', ['token' => $token, 'email' => $user->email]),
            notes: ['Der Link gilt '.config('auth.passwords.users.expire').' Minuten.', 'Falls du das nicht warst, musst du nichts tun.'],
        ));

        $byUser = fn (Request $request): string => (string) ($request->user()?->id ?: $request->ip());
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(60)->by($byUser($request)));
        RateLimiter::for('sorting', fn (Request $request) => Limit::perMinute(120)->by($byUser($request)));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(60)->by($byUser($request)));
        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)->by($byUser($request)));
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
