<?php

namespace App\Services;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\FamilyInvitation;
use App\Models\FamilyMembership;
use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FamilyMembers
{
    public function __construct(private readonly SystemBot $bot, private readonly WichtelDraw $wichteln) {}

    public function createFamily(User $user, string $name): Family
    {
        return DB::transaction(function () use ($user, $name) {
            $family = Family::create(['name' => $name, 'created_by' => $user->id]);
            $family->memberships()->create(['user_id' => $user->id, 'role' => FamilyRole::Admin]);
            $user->forceFill(['last_family_id' => $family->id])->save();
            SecurityLog::write('family.created', ['family' => $family->id, 'user' => $user->id]);

            return $family;
        });
    }

    /**
     * @param  bool  $shared  Gruppenlink für beliebig viele Personen statt für eine
     * @return array{0: FamilyInvitation, 1: string} Einladung und einmalig sichtbarer Token
     */
    public function invite(Family $family, User $inviter, ?string $email, bool $shared = false): array
    {
        $token = Str::random(48);
        $invitation = $family->invitations()->create([
            'invited_by' => $inviter->id,
            'email' => $email,
            'shared' => $shared,
            'token_hash' => hash('sha256', $token),
            'expires_at' => $shared
                ? now()->addHours(config('family.shared_invitation_hours'))
                : now()->addDays(config('family.invitation_days')),
        ]);
        SecurityLog::write('invitation.created', ['family' => $family->id, 'user' => $inviter->id, 'invitation' => $invitation->id, 'shared' => $shared]);

        return [$invitation, $token];
    }

    public function accept(string $token, User $user): ?Family
    {
        return DB::transaction(function () use ($token, $user) {
            // Sperre, damit ein Link nicht gleichzeitig zweimal eingelöst wird.
            $invitation = FamilyInvitation::query()->open()
                ->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if ($invitation === null) {
                return null;
            }

            $family = $invitation->family;

            if ($user->membershipIn($family->id) === null) {
                $membership = $family->memberships()->create([
                    'user_id' => $user->id,
                    'role' => FamilyRole::Member,
                    'last_read_feed_message_id' => (int) $family->feedMessages()->max('id'),
                ]);
                // Ein Gruppenlink bleibt bis zum Ablauf offen.
                if (! $invitation->shared) {
                    $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
                }
                $this->bot->announceJoin($membership);
                SecurityLog::write('membership.created', ['family' => $family->id, 'user' => $user->id, 'invitation' => $invitation->id]);
            }

            $user->forceFill(['last_family_id' => $family->id])->save();

            return $family;
        });
    }

    public function changeRole(FamilyMembership $membership, FamilyRole $role, User $actor): void
    {
        DB::transaction(function () use ($membership, $role, $actor) {
            if ($role !== FamilyRole::Admin) {
                $this->ensureAnotherAdmin($membership);
            }

            $membership->update(['role' => $role]);
            SecurityLog::write('membership.role', [
                'family' => $membership->family_id, 'user' => $membership->user_id, 'role' => $role->value, 'by' => $actor->id,
            ]);
        });
    }

    public function remove(FamilyMembership $membership, User $actor): void
    {
        DB::transaction(function () use ($membership, $actor) {
            $this->ensureAnotherAdmin($membership);
            // Persönliche Hinweise gehören zur Mitgliedschaft und enden mit ihr.
            $membership->family->systemNotifications()->where('user_id', $membership->user_id)->delete();
            $membership->delete();
            // Wer entfernt wurde, soll nicht über einen offenen Gruppenlink zurückkommen.
            if ($actor->id !== $membership->user_id) {
                $membership->family->invitations()->where('shared', true)->delete();
            }
            // Vor der Auslosung fällt auch der Wichtelwunsch weg. Danach bleibt die Reihe bestehen.
            $this->wichteln->memberLeft($membership->family, $membership->user_id);
            SecurityLog::write('membership.removed', [
                'family' => $membership->family_id, 'user' => $membership->user_id, 'by' => $actor->id,
            ]);
        });
    }

    private function ensureAnotherAdmin(FamilyMembership $membership): void
    {
        if ($membership->role !== FamilyRole::Admin) {
            return;
        }

        $others = FamilyMembership::query()
            ->where('family_id', $membership->family_id)
            ->where('role', FamilyRole::Admin)
            ->whereKeyNot($membership->id)
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                'role' => 'Die Familie braucht mindestens eine Person mit Verwaltungsrechten. Übertrage sie zuerst.',
            ]);
        }
    }
}
