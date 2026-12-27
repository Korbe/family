<?php

namespace App\Services;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\User;
use App\Models\WichtelParticipant;
use App\Models\WichtelRound;
use App\Notifications\WichtelComplete;
use App\Notifications\WichtelDrawn;
use App\Notifications\WichtelStarted;
use App\Support\SecurityLog;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Random\Randomizer;

class WichtelDraw
{
    public const MIN_PARTICIPANTS = 2;

    /** @param array<int, int> $excluded */
    public function start(Family $family, User $actor, string $name, array $excluded = []): void
    {
        DB::transaction(function () use ($family, $actor, $name, $excluded) {
            $round = $family->wichtelRounds()->createOrFirst([], ['name' => $name, 'created_by' => $actor->id]);

            if (! $round->wasRecentlyCreated) {
                throw ValidationException::withMessages(['name' => 'Es läuft schon eine Runde.']);
            }

            $members = $family->memberships()->pluck('user_id');
            $round->excluded()->attach($this->allowedExclusions($members, $excluded));
            $this->invite($family, $round, $members->diff($excluded));
        });
    }

    /**
     * Ersetzt die Auswahl, wer nicht mitmacht. Geht bis zur Auslosung.
     *
     * @param  array<int, int>  $excluded
     */
    public function exclude(Family $family, array $excluded): void
    {
        $this->onOpenRound($family, function (WichtelRound $round) use ($family, $excluded) {
            $wasComplete = $this->isComplete($family, $round);
            $changes = $round->excluded()->sync($this->allowedExclusions($family->memberships()->pluck('user_id'), $excluded));

            $round->participants()->whereIn('user_id', $changes['attached'])->delete();
            $family->systemNotifications()->where('dedupe_key', $this->startKey($round))->whereIn('user_id', $changes['attached'])->delete();
            $this->invite($family, $round, collect($changes['detached']));

            if (! $this->isComplete($family, $round)) {
                $family->systemNotifications()->where('dedupe_key', $this->completeKey($round))->delete();
            } elseif (! $wasComplete) {
                $this->announceIfComplete($family, $round);
            }
        });
    }

    /**
     * Wer nicht zur Familie gehört, fällt still heraus.
     *
     * @param  Collection<int, int>  $members
     * @param  array<int, int>  $excluded
     * @return array<int, int>
     */
    private function allowedExclusions(Collection $members, array $excluded): array
    {
        if ($members->diff($excluded)->count() < self::MIN_PARTICIPANTS) {
            throw ValidationException::withMessages(['excluded' => 'Es müssen mindestens zwei Personen mitmachen.']);
        }

        return $members->intersect($excluded)->values()->all();
    }

    /** @param Collection<int, int> $userIds */
    private function invite(Family $family, WichtelRound $round, Collection $userIds): void
    {
        foreach ($userIds as $userId) {
            $family->systemNotifications()->create([
                'user_id' => $userId,
                'type' => 'wichtel',
                'dedupe_key' => $this->startKey($round),
                'body' => 'Das Wichteln ist gestartet! Trag unter „Wichteln“ deinen Wunsch ein, dann bist du dabei.',
            ]);
        }

        Notification::send($this->reachable($family)->whereIn('users.id', $userIds)->get(), new WichtelStarted($family));
    }

    public function saveWish(Family $family, User $user, string $wish): void
    {
        $this->onOpenRound($family, function (WichtelRound $round) use ($family, $user, $wish) {
            if ($round->excluded()->whereKey($user->id)->exists()) {
                throw ValidationException::withMessages(['wish' => 'In dieser Runde machst du nicht mit.']);
            }

            $participant = $round->participants()->updateOrCreate(['user_id' => $user->id], ['wish' => $wish]);

            // Wer nur seinen Wunsch ändert, löst nichts aus.
            if ($participant->wasRecentlyCreated) {
                $this->announceIfComplete($family, $round);
            }
        });
    }

    public function withdraw(Family $family, User $user): void
    {
        $this->onOpenRound($family, function (WichtelRound $round) use ($family, $user) {
            $round->participants()->where('user_id', $user->id)->delete();
            // Stimmt nicht mehr und kommt neu, sobald wieder alle dabei sind.
            $family->systemNotifications()->where('dedupe_key', $this->completeKey($round))->delete();
        });
    }

    /** Beim Austritt entfällt der Wunsch. Fehlte nur noch diese Person, sind jetzt alle Wünsche da. */
    public function memberLeft(Family $family, int $userId): void
    {
        $round = $family->wichtelRounds()->whereNull('drawn_at')->lockForUpdate()->first();

        if ($round === null) {
            return;
        }

        $wasExcluded = $round->excluded()->detach($userId) > 0;
        $hadWish = $round->participants()->where('user_id', $userId)->delete() > 0;

        if (! $wasExcluded && ! $hadWish) {
            $this->announceIfComplete($family, $round);
        }
    }

    /** Sagt der Verwaltung Bescheid, wenn alle, die mitmachen sollen, einen Wunsch eingetragen haben. */
    private function announceIfComplete(Family $family, WichtelRound $round): void
    {
        if (! $this->isComplete($family, $round)) {
            return;
        }

        // Kam nach der ersten Meldung noch jemand dazu, gilt die neue.
        $family->systemNotifications()->where('dedupe_key', $this->completeKey($round))->delete();
        foreach ($family->memberships()->where('role', FamilyRole::Admin)->pluck('user_id') as $admin) {
            $family->systemNotifications()->create([
                'user_id' => $admin,
                'type' => 'wichtel',
                'dedupe_key' => $this->completeKey($round),
                'body' => 'Alle haben ihren Wichtelwunsch eingetragen. Unter „Wichteln“ kannst du jetzt auslosen.',
            ]);
        }

        Notification::send($this->reachable($family)->wherePivot('role', FamilyRole::Admin->value)->get(), new WichtelComplete($family));
    }

    /**
     * Gemischte Reihe, jede Person beschenkt die nächste, die letzte die erste.
     * So zieht niemand sich selbst und alle werden genau einmal beschenkt.
     */
    public function draw(Family $family, User $actor): void
    {
        $this->onOpenRound($family, function (WichtelRound $round) use ($family, $actor) {
            // Der Randomizer nutzt standardmäßig den kryptografischen Zufall des Systems.
            $order = (new Randomizer)->shuffleArray($round->participants()->get()->all());
            $count = count($order);

            if ($count < self::MIN_PARTICIPANTS) {
                throw ValidationException::withMessages(['draw' => 'Zum Auslosen braucht es mindestens zwei Wünsche.']);
            }

            /** @var WichtelParticipant $participant */
            foreach ($order as $index => $participant) {
                $participant->forceFill(['recipient_id' => $order[($index + 1) % $count]->user_id])->save();
                $family->systemNotifications()->create([
                    'user_id' => $participant->user_id,
                    'type' => 'wichtel',
                    'dedupe_key' => $this->noticeKey($round),
                    'body' => 'Die Wichtel sind ausgelost! Unter „Wichteln“ siehst du, wen du beschenkst.',
                ]);
            }

            $round->forceFill(['drawn_at' => now()])->save();
            Notification::send(
                $this->reachable($family)->whereIn('users.id', $round->participants()->select('user_id'))->get(),
                new WichtelDrawn($family),
            );
            SecurityLog::write('wichtel.drawn', ['family' => $family->id, 'by' => $actor->id]);
        });
    }

    public function end(Family $family, User $actor): void
    {
        DB::transaction(function () use ($family, $actor) {
            $round = $family->wichtelRounds()->lockForUpdate()->firstOrFail();
            $family->systemNotifications()->whereIn('dedupe_key', [$this->startKey($round), $this->completeKey($round), $this->noticeKey($round)])->delete();
            $round->delete();
            SecurityLog::write('wichtel.ended', ['family' => $family->id, 'by' => $actor->id]);
        });
    }

    private function isComplete(Family $family, WichtelRound $round): bool
    {
        return $round->participants()->count() >= self::MIN_PARTICIPANTS
            && $family->memberships()
                ->whereNotIn('user_id', $round->participants()->select('user_id'))
                ->whereNotIn('user_id', $round->excluded()->select('users.id'))
                ->doesntExist();
    }

    /** Mitglieder mit eingeschalteten Erinnerungen und mindestens einem Gerät. */
    private function reachable(Family $family): BelongsToMany
    {
        return $family->members()->wherePivot('push_reminders', true)->whereHas('pushSubscriptions');
    }

    private function startKey(WichtelRound $round): string
    {
        return $this->noticeKey($round).':start';
    }

    private function completeKey(WichtelRound $round): string
    {
        return $this->noticeKey($round).':complete';
    }

    private function noticeKey(WichtelRound $round): string
    {
        return 'wichtel:'.$round->id;
    }

    /** Die Sperre verhindert Wünsche während der Auslosung und doppeltes Auslosen. */
    private function onOpenRound(Family $family, callable $action): void
    {
        DB::transaction(function () use ($family, $action) {
            $round = $family->wichtelRounds()->lockForUpdate()->firstOrFail();

            if ($round->drawn_at !== null) {
                throw ValidationException::withMessages(['draw' => 'Diese Runde ist schon ausgelost.']);
            }

            $action($round);
        });
    }
}
