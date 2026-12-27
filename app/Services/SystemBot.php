<?php

namespace App\Services;

use App\Models\FamilyMembership;
use App\Models\SystemNotification;
use App\Models\User;
use App\Notifications\BirthdayReminder;
use App\Support\Birthday;
use Carbon\CarbonImmutable;

class SystemBot
{
    private const NUMBERS = [1 => 'ein Tag', 'zwei Tage', 'drei Tage', 'vier Tage', 'fünf Tage', 'sechs Tage', 'sieben Tage'];

    /**
     * Legt sieben Tage vor dem Geburtstag für die betroffene Person selbst einen Hinweis
     * an, je Familie einen. Fiel ein Lauf aus, wird er mit der richtigen Restzeit nachgeholt.
     */
    public function remindOfBirthdays(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::now(config('family.timezone'));
        $created = 0;

        User::query()
            ->whereHas('profile', fn ($query) => $query->whereNotNull('birth_date'))
            ->whereHas('memberships')
            ->with('profile')
            ->chunkById(200, function ($users) use ($today, &$created) {
                foreach ($users as $user) {
                    $birthday = Birthday::next($user->profile->birth_date, $today);
                    $days = (int) CarbonImmutable::parse($today->format('Y-m-d'))->diffInDays($birthday);

                    if ($days >= 1 && $days <= config('family.birthday_reminder_days')) {
                        $created += $this->remind($user, $birthday, $days);
                    }
                }
            });

        return $created;
    }

    /** Meldet einen Beitritt allen Mitgliedern im Feed. Die neue Person wird stattdessen begrüßt. */
    public function announceJoin(FamilyMembership $membership): void
    {
        $family = $membership->family;
        $name = $membership->user->name;

        foreach ($family->memberships()->pluck('user_id') as $recipient) {
            $family->systemNotifications()->create([
                'user_id' => $recipient,
                'type' => SystemNotification::JOINED,
                // Mit Mitgliedschaft, damit auch ein erneuter Beitritt gemeldet wird.
                'dedupe_key' => self::joinKey($membership->user_id).$membership->id,
                'body' => $recipient === $membership->user_id
                    ? 'Willkommen! Du bist jetzt dabei.'
                    : "{$name} ist der Familie beigetreten.",
            ]);
        }
    }

    /** Beitrittsmeldungen enthalten den Namen und verschwinden deshalb mit dem Konto. */
    public function forgetJoins(User $user): void
    {
        SystemNotification::query()->where('type', SystemNotification::JOINED)
            ->where('dedupe_key', 'like', self::joinKey($user->id).'%')->delete();
    }

    private static function joinKey(int $userId): string
    {
        return "joined:{$userId}:";
    }

    private function remind(User $user, CarbonImmutable $birthday, int $days): int
    {
        $text = 'Dein Geburtstag ist bald! Noch '.(self::NUMBERS[$days] ?? "{$days} Tage").'.';
        $created = 0;
        $pushed = false;

        foreach ($user->memberships()->with('family')->orderBy('id')->get() as $membership) {
            $notice = $membership->family->systemNotifications()->createOrFirst(
                ['user_id' => $user->id, 'dedupe_key' => 'birthday:'.$birthday->format('Y-m-d')],
                ['type' => 'birthday', 'body' => $text],
            );

            if (! $notice->wasRecentlyCreated) {
                continue;
            }

            $created++;

            // Eine Push-Nachricht reicht, auch wenn die Person in mehreren Familien ist.
            if (! $pushed && $membership->push_reminders && $user->pushSubscriptions()->exists()) {
                $user->notify(new BirthdayReminder($membership->family, $text));
                $pushed = true;
            }
        }

        return $created;
    }
}
