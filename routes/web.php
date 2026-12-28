<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WichtelController;
use Illuminate\Support\Facades\Route;

Route::get('/einladung/{token}', [InvitationController::class, 'show'])
    ->middleware('throttle:invitations')->name('invitations.show');

Route::get('/email/bestaetigen/{user}/{hash}', [EmailController::class, 'confirm'])
    ->whereNumber('user')->middleware('throttle:invitations')->name('email.confirm');

Route::middleware('auth')->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding/passwort', [OnboardingController::class, 'password']);
    Route::post('/onboarding/profil', [OnboardingController::class, 'profile']);
    Route::post('/onboarding/farbe', [OnboardingController::class, 'palette']);
    Route::post('/onboarding/abschluss', [OnboardingController::class, 'complete']);
    Route::post('/einladung/{token}', [InvitationController::class, 'accept'])->middleware('throttle:invitations');

    // Push darf schon während des Onboardings eingerichtet werden.
    Route::post('/push', [AccountController::class, 'subscribe'])->middleware('throttle:sensitive');
    Route::delete('/push', [AccountController::class, 'unsubscribe']);
});

Route::middleware(['auth', 'onboarded'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::get('/konto', [AccountController::class, 'edit'])->name('account.edit');
    Route::post('/konto/email-bestaetigen', [EmailController::class, 'send'])->middleware('throttle:sensitive');
    Route::put('/konto/farbe', [AccountController::class, 'palette']);
    Route::get('/konto/profilbild', [MediaController::class, 'ownAvatar'])->name('account.avatar');
    Route::post('/konto/profilbild', [AccountController::class, 'storeAvatar'])->middleware('throttle:uploads');
    Route::delete('/konto/profilbild', [AccountController::class, 'destroyAvatar']);
    Route::get('/konto/daten', [AccountController::class, 'export'])->middleware('throttle:sensitive');
    Route::delete('/konto', [AccountController::class, 'destroy'])->middleware('throttle:sensitive');

    Route::get('/familien/neu', [FamilyController::class, 'create'])->name('families.create');
    Route::post('/familien', [FamilyController::class, 'store'])->middleware('throttle:sensitive');

    // Wünsche und Fehler zur App, unabhängig von Familien. Den Eingang sieht nur der Super-Admin.
    Route::get('/meldungen', [ReportController::class, 'create'])->name('reports.create');
    Route::post('/meldungen', [ReportController::class, 'store'])->middleware('throttle:sensitive');
    Route::get('/meldungen/eingang', [ReportController::class, 'index'])->name('reports.index');
    Route::put('/meldungen/{report}', [ReportController::class, 'update']);
    Route::post('/meldungen/{report}/antwort', [ReportController::class, 'reply'])->middleware('throttle:messages');
    Route::delete('/meldungen/{report}', [ReportController::class, 'destroy']);

    // Mandantenbereich. "family" prüft die Mitgliedschaft, scopeBindings stellt sicher,
    // dass jedes weitere Modell in der URL zu genau dieser Familie gehört.
    Route::prefix('/familie/{family}')->middleware('family')->scopeBindings()->group(function () {
        Route::get('/feed', [FeedController::class, 'index'])->name('family.feed');
        Route::get('/feed/aeltere', [FeedController::class, 'older']);
        Route::get('/feed/neu', [FeedController::class, 'updates']);
        Route::post('/feed', [FeedController::class, 'store'])->middleware('throttle:messages');
        Route::post('/feed/gelesen', [FeedController::class, 'read']);
        Route::put('/feed/{feedMessage}', [FeedController::class, 'update'])->middleware('throttle:messages');
        Route::delete('/feed/{feedMessage}', [FeedController::class, 'destroy'])->middleware('throttle:messages');
        Route::post('/feed/{feedMessage}/ansehen', [FeedController::class, 'reveal'])->middleware('throttle:messages');
        Route::post('/feed/{feedMessage}/angesehen', [FeedController::class, 'hide']);
        Route::put('/feed/{feedMessage}/like', [FeedController::class, 'like'])->middleware('throttle:messages');
        Route::delete('/feed/{feedMessage}/like', [FeedController::class, 'unlike'])->middleware('throttle:messages');

        Route::get('/chats', [ChatController::class, 'index'])->name('family.chats');
        Route::post('/chats', [ChatController::class, 'open'])->middleware('throttle:messages');
        Route::get('/chats/{conversation}', [ChatController::class, 'show'])->name('family.chats.show');
        Route::get('/chats/{conversation}/aeltere', [ChatController::class, 'older']);
        Route::get('/chats/{conversation}/neu', [ChatController::class, 'updates']);
        Route::post('/chats/{conversation}', [ChatController::class, 'store'])->middleware('throttle:messages');
        Route::post('/chats/{conversation}/gelesen', [ChatController::class, 'read']);
        Route::put('/chats/{conversation}/{message}', [ChatController::class, 'update'])->middleware('throttle:messages');
        Route::delete('/chats/{conversation}/{message}', [ChatController::class, 'destroy'])->middleware('throttle:messages');
        Route::post('/chats/{conversation}/{message}/ansehen', [ChatController::class, 'reveal'])->middleware('throttle:messages');
        Route::post('/chats/{conversation}/{message}/angesehen', [ChatController::class, 'hide']);

        Route::get('/kalender', [CalendarController::class, 'index'])->name('family.calendar');
        Route::post('/kalender', [CalendarController::class, 'store'])->middleware('throttle:messages');
        Route::put('/kalender/{event}', [CalendarController::class, 'update']);
        Route::delete('/kalender/{event}', [CalendarController::class, 'destroy']);

        Route::get('/galerie', [GalleryController::class, 'index'])->name('family.gallery');
        Route::get('/galerie/aeltere', [GalleryController::class, 'older']);
        Route::post('/galerie', [GalleryController::class, 'store'])->middleware('throttle:uploads');
        Route::post('/galerie/alben', [AlbumController::class, 'store'])->middleware('throttle:messages');
        Route::get('/galerie/alben/{album}', [GalleryController::class, 'album'])->name('family.album');
        Route::put('/galerie/alben/{album}', [AlbumController::class, 'update']);
        Route::delete('/galerie/alben/{album}', [AlbumController::class, 'destroy']);
        Route::put('/galerie/{photo}', [GalleryController::class, 'update']);
        Route::put('/galerie/{photo}/platz', [GalleryController::class, 'place'])->middleware('throttle:sorting');
        Route::delete('/galerie/{photo}', [GalleryController::class, 'destroy']);

        Route::get('/mitglieder', [MemberController::class, 'index'])->name('family.members');
        Route::get('/mitglieder/{member}', [MemberController::class, 'show'])->name('family.members.show');
        Route::put('/mitglieder/{member}', [MemberController::class, 'update']);
        Route::delete('/mitglieder/{member}', [MemberController::class, 'destroy']);
        Route::get('/mitglieder/{member}/bild', [MediaController::class, 'memberAvatar'])->name('family.avatar');

        // Medien gehören über ihr Modell zur Familie, das prüft der Controller selbst.
        Route::get('/medien/{media}/{size}', [MediaController::class, 'show'])
            ->whereIn('size', ['original', 'thumb'])->withoutScopedBindings()->name('family.media');

        Route::get('/einstellungen', [FamilyController::class, 'settings'])->name('family.settings');
        Route::put('/einstellungen', [FamilyController::class, 'update']);
        Route::put('/benachrichtigungen', [FamilyController::class, 'preferences']);
        Route::post('/einladungen', [InvitationController::class, 'store'])->middleware('throttle:sensitive');
        Route::delete('/einladungen/{invitation}', [InvitationController::class, 'destroy'])->withoutScopedBindings();
        Route::delete('/mitgliedschaft', [FamilyController::class, 'leave']);
        Route::delete('/', [FamilyController::class, 'destroy'])->middleware('throttle:sensitive');

        Route::get('/wichteln', [WichtelController::class, 'show'])->name('family.wichteln');
        Route::post('/wichteln', [WichtelController::class, 'store']);
        Route::delete('/wichteln', [WichtelController::class, 'destroy']);
        Route::put('/wichteln/auswahl', [WichtelController::class, 'exclude'])->middleware('throttle:messages');
        Route::put('/wichteln/wunsch', [WichtelController::class, 'wish'])->middleware('throttle:messages');
        Route::delete('/wichteln/wunsch', [WichtelController::class, 'withdraw']);
        Route::post('/wichteln/auslosung', [WichtelController::class, 'draw']);
    });
});
