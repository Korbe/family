<?php

namespace App\Models;

use App\Notifications\ConfirmEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable(['first_name', 'last_name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasMedia, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, InteractsWithMedia, Notifiable;

    /** @var array<string, mixed> */
    protected $attributes = ['is_super_admin' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** @return Attribute<string, never> */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }

    /** Laravel ruft das nach der Registrierung selbst auf. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new ConfirmEmail);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile();
    }

    /** @return HasOne<Profile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /** @return HasOne<PersonalColorPalette, $this> */
    public function palette(): HasOne
    {
        return $this->hasOne(PersonalColorPalette::class);
    }

    /** @return HasMany<Report, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    /** @return HasMany<FamilyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(FamilyMembership::class);
    }

    /** @return BelongsToMany<Family, $this> */
    public function families(): BelongsToMany
    {
        return $this->belongsToMany(Family::class, 'family_memberships')->withPivot('role')->withTimestamps();
    }

    public function membershipIn(int $familyId): ?FamilyMembership
    {
        return $this->memberships()->where('family_id', $familyId)->first();
    }

    /** Zuletzt benutzte Familie, sofern die Mitgliedschaft noch besteht, sonst irgendeine eigene. */
    public function landingMembership(): ?FamilyMembership
    {
        return $this->memberships()->with('family')
            ->orderByRaw('family_id = ? desc', [$this->last_family_id ?? 0])
            ->orderBy('id')->first();
    }

    public function hasCompletedOnboarding(): bool
    {
        return $this->onboarding_completed_at !== null;
    }
}
