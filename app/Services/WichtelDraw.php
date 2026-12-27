<?php

namespace App\Services;

use App\Models\Family;
use App\Models\User;
use App\Models\WichtelParticipant;
use App\Models\WichtelRound;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Randomizer;

class WichtelDraw
{
    public const MIN_PARTICIPANTS = 3;

    public function start(Family $family, User $actor, string $name): void
    {
        $round = $family->wichtelRounds()->createOrFirst([], ['name' => $name, 'created_by' => $actor->id]);

        if (! $round->wasRecentlyCreated) {
            throw ValidationException::withMessages(['name' => 'Es läuft schon eine Runde.']);
        }
    }

    public function saveWish(Family $family, User $user, string $wish): void
    {
        $this->onOpenRound($family, fn (WichtelRound $round) => $round->participants()
            ->updateOrCreate(['user_id' => $user->id], ['wish' => $wish]));
    }

    public function withdraw(Family $family, User $user): void
    {
        $this->onOpenRound($family, fn (WichtelRound $round) => $round->participants()->where('user_id', $user->id)->delete());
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
                throw ValidationException::withMessages(['draw' => 'Zum Auslosen braucht es mindestens drei Wünsche.']);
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
            SecurityLog::write('wichtel.drawn', ['family' => $family->id, 'by' => $actor->id]);
        });
    }

    public function end(Family $family, User $actor): void
    {
        DB::transaction(function () use ($family, $actor) {
            $round = $family->wichtelRounds()->lockForUpdate()->firstOrFail();
            $family->systemNotifications()->where('dedupe_key', $this->noticeKey($round))->delete();
            $round->delete();
            SecurityLog::write('wichtel.ended', ['family' => $family->id, 'by' => $actor->id]);
        });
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
