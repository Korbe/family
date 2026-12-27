<?php

namespace App\Models;

use Database\Factories\FamilyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mandant der Anwendung. Alle familienbezogenen Daten werden über die
 * Relationen dieses Modells abgefragt, damit jede Abfrage einen Familienfilter hat.
 */
#[Fillable(['name', 'created_by'])]
class Family extends Model
{
    /** @use HasFactory<FamilyFactory> */
    use HasFactory, HasUlids;

    /** @return array<int, string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return HasMany<FamilyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(FamilyMembership::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'family_memberships')->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<FamilyInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(FamilyInvitation::class);
    }

    /** @return HasMany<FeedMessage, $this> */
    public function feedMessages(): HasMany
    {
        return $this->hasMany(FeedMessage::class);
    }

    /** @return HasMany<SystemNotification, $this> */
    public function systemNotifications(): HasMany
    {
        return $this->hasMany(SystemNotification::class);
    }

    /** @return HasMany<PrivateConversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(PrivateConversation::class);
    }

    /** @return HasMany<CalendarEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }

    /** @return HasMany<GalleryPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class);
    }

    /** @return HasMany<GalleryAlbum, $this> */
    public function albums(): HasMany
    {
        return $this->hasMany(GalleryAlbum::class);
    }

    /** @return HasMany<WichtelRound, $this> */
    public function wichtelRounds(): HasMany
    {
        return $this->hasMany(WichtelRound::class);
    }
}
