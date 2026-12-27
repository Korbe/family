<?php

namespace App\Services;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\FeedMessage;
use App\Models\GalleryPhoto;
use App\Models\PrivateConversation;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Löscht Familien und Konten samt Dateien. Datenbank-Kaskaden allein würden die
 * Mediendateien auf der Festplatte zurücklassen.
 */
class DataEraser
{
    public function __construct(private readonly SystemBot $bot) {}

    public function deleteFamily(Family $family, User $actor): void
    {
        $this->purgeMedia(FeedMessage::query()->where('family_id', $family->id));
        $this->purgeMedia(GalleryPhoto::query()->where('family_id', $family->id));
        $this->purgeMedia(PrivateMessage::query()->whereHas(
            'conversation', fn (Builder $query) => $query->where('family_id', $family->id)
        ));
        $id = $family->id;
        $family->delete();
        SecurityLog::write('family.deleted', ['family' => $id, 'by' => $actor->id]);
    }

    /** @return array<int, string> Namen der Familien, die noch eine Nachfolge brauchen */
    public function familiesBlockingDeletion(User $user): array
    {
        return $user->families()
            ->wherePivot('role', FamilyRole::Admin->value)
            ->whereHas('memberships', fn (Builder $query) => $query->where('user_id', '!=', $user->id))
            ->whereDoesntHave('memberships', fn (Builder $query) => $query
                ->where('user_id', '!=', $user->id)->where('role', FamilyRole::Admin))
            ->pluck('name')->all();
    }

    public function deleteUser(User $user): void
    {
        $user->families()
            ->whereDoesntHave('memberships', fn (Builder $query) => $query->where('user_id', '!=', $user->id))
            ->get()->each(fn (Family $family) => $this->deleteFamily($family, $user));

        $this->purgeMedia(FeedMessage::query()->where('user_id', $user->id));
        $this->purgeMedia(GalleryPhoto::query()->where('user_id', $user->id));
        $this->purgeMedia(PrivateMessage::query()->where('user_id', $user->id));

        $conversations = PrivateConversation::query()
            ->whereHas('participants', fn (Builder $query) => $query->whereKey($user->id))->pluck('id');

        $this->bot->forgetJoins($user);
        $user->pushSubscriptions()->delete();
        $id = $user->id;
        $user->delete();

        // Chats, in denen danach nichts mehr steht, sind leere Hüllen.
        PrivateConversation::query()->whereKey($conversations)->whereDoesntHave('messages')->delete();
        SecurityLog::write('user.deleted', ['user' => $id]);
    }

    /** @param Builder<covariant \Illuminate\Database\Eloquent\Model> $query */
    private function purgeMedia(Builder $query): void
    {
        $query->whereHas('media')->with('media')->chunkById(100, fn ($models) => $models->each->delete());
    }
}
