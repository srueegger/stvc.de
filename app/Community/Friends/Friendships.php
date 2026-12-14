<?php

namespace App\Community\Friends;

use App\Models\Friendship;
use App\Models\User;
use App\Points\MemberStanding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Friendships with levels 1 to 5 (ruling E10: one row per pair, user_id < friend_id).
 *
 * A request starts level 0 or asks to deepen a confirmed friendship by one level; the other side
 * accepts (level + 1) or declines (the level stays). Rule violations throw ValidationException with
 * a German message; somebody who is not part of the friendship gets an AuthorizationException (403).
 * Every change of the confirmed count refreshes the standing of both sides.
 */
final class Friendships
{
    public function between(User $a, User $b): ?Friendship
    {
        return Friendship::query()
            ->where('user_id', min($a->id, $b->id))
            ->where('friend_id', max($a->id, $b->id))
            ->first();
    }

    /** First request (level 0) or request to deepen a confirmed friendship. */
    public function request(User $from, User $to): Friendship
    {
        if ($from->id === $to->id) {
            $this->fail('Du kannst dich nicht mit dir selbst befreunden.');
        }

        if (! $from->isVerifiedMember()) {
            $this->fail('Bestätige zuerst deine E-Mail-Adresse, um Freundschaften zu schliessen.');
        }

        if (! $to->isVerifiedMember()) {
            $this->fail('Mit diesem Mitglied kannst du dich nicht befreunden.');
        }

        try {
            return DB::transaction(function () use ($from, $to): Friendship {
                $friendship = Friendship::query()
                    ->where('user_id', min($from->id, $to->id))
                    ->where('friend_id', max($from->id, $to->id))
                    ->lockForUpdate()
                    ->first();

                if ($friendship === null) {
                    return Friendship::query()->create([
                        'user_id' => min($from->id, $to->id),
                        'friend_id' => max($from->id, $to->id),
                        'level' => 0,
                        'pending_by_id' => $from->id,
                        'requested_at' => now(),
                    ]);
                }

                if ($friendship->pending_by_id === $from->id) {
                    $this->fail('Du hast bereits eine offene Anfrage an dieses Mitglied gestellt.');
                }

                if ($friendship->pending_by_id !== null) {
                    $this->fail('Dieses Mitglied hat dir bereits eine Anfrage gestellt. Nimm sie an oder lehne sie ab.');
                }

                if ($friendship->level >= FriendLevel::MAX) {
                    $this->fail('Ihr habt bereits die höchste Stufe der Freundschaft erreicht.');
                }

                $friendship->forceFill(['pending_by_id' => $from->id, 'requested_at' => now()])->save();

                return $friendship;
            });
        } catch (UniqueConstraintViolationException) {
            // The other side asked at the same moment.
            $this->fail('Dieses Mitglied hat dir bereits eine Anfrage gestellt. Nimm sie an oder lehne sie ab.');
        }
    }

    /** The asked side agrees: the level goes up by one. */
    public function accept(User $by, Friendship $friendship): void
    {
        $this->locked($by, $friendship, function (Friendship $f) use ($by): void {
            if ($f->pending_by_id === null) {
                $this->fail('Es gibt keine offene Anfrage.');
            }

            if ($f->pending_by_id === $by->id) {
                $this->fail('Du kannst deine eigene Anfrage nicht annehmen.');
            }

            if (! $by->isVerifiedMember() || ! $f->other($by)->isVerifiedMember()) {
                $this->fail('Mit diesem Mitglied kannst du dich nicht befreunden.');
            }

            $first = $f->level === 0;
            $f->forceFill([
                'level' => $f->level + 1,
                'pending_by_id' => null,
                'confirmed_at' => $f->confirmed_at ?? now(),
            ])->save();

            if ($first) {
                $this->refreshBoth($f);
            }
        });
    }

    /** The asked side says no: a first request disappears, a deepening keeps the level. */
    public function decline(User $by, Friendship $friendship): void
    {
        $this->locked($by, $friendship, function (Friendship $f) use ($by): void {
            if ($f->pending_by_id === null) {
                $this->fail('Es gibt keine offene Anfrage.');
            }

            if ($f->pending_by_id === $by->id) {
                $this->fail('Du kannst deine eigene Anfrage nicht ablehnen.');
            }

            $this->close($f);
        });
    }

    /** The asking side takes the request back; same effect as declining. */
    public function cancel(User $by, Friendship $friendship): void
    {
        $this->locked($by, $friendship, function (Friendship $f) use ($by): void {
            if ($f->pending_by_id === null) {
                $this->fail('Es gibt keine offene Anfrage.');
            }

            if ($f->pending_by_id !== $by->id) {
                $this->fail('Das ist nicht deine Anfrage.');
            }

            $this->close($f);
        });
    }

    /** Either side ends a confirmed friendship; there is no step back. */
    public function end(User $by, Friendship $friendship): void
    {
        $this->locked($by, $friendship, function (Friendship $f): void {
            if (! $f->isConfirmed()) {
                $this->fail('Ihr seid noch nicht befreundet.');
            }

            $f->delete();
            $this->refreshBoth($f);
        });
    }

    /** A deleted account takes its friendships with it; the others' standing is recalculated. */
    public function removeAllOf(User $user): void
    {
        $friendships = Friendship::query()->involving($user)->get();

        Friendship::query()->involving($user)->delete();

        foreach ($friendships as $friendship) {
            if ($friendship->isConfirmed()) {
                MemberStanding::refresh($friendship->other($user));
            }
        }
    }

    /**
     * Confirmed friends of a member, closest first, with their level as `friend_level`.
     *
     * @return Builder<User>
     */
    public function confirmedFriends(User $owner): Builder
    {
        return User::query()
            ->select('users.*', 'friendships.level as friend_level')
            ->join('friendships', function ($join) use ($owner): void {
                $join->on('users.id', '=', DB::raw('IF(friendships.user_id = '.(int) $owner->id.', friendships.friend_id, friendships.user_id)'));
            })
            ->where('friendships.level', '>=', 1)
            ->where(fn ($q) => $q->where('friendships.user_id', $owner->id)->orWhere('friendships.friend_id', $owner->id))
            ->orderByDesc('friendships.level')
            ->orderBy('users.name')
            ->orderBy('users.id');
    }

    private function close(Friendship $f): void
    {
        if ($f->level === 0) {
            $f->delete();

            return;
        }

        $f->forceFill(['pending_by_id' => null])->save();
    }

    /** Runs the change on the current row, locked; only a part of the friendship may act (else 403). */
    private function locked(User $by, Friendship $friendship, callable $change): void
    {
        if (! $friendship->involves($by)) {
            throw new AuthorizationException('Du gehörst nicht zu dieser Freundschaft.');
        }

        DB::transaction(function () use ($friendship, $change): void {
            $current = Friendship::query()->lockForUpdate()->find($friendship->id);

            if ($current === null) {
                $this->fail('Diese Freundschaft gibt es nicht mehr.');
            }

            $change($current);
        });
    }

    private function refreshBoth(Friendship $f): void
    {
        foreach ([$f->user_id, $f->friend_id] as $id) {
            $member = User::query()->find($id);

            if ($member !== null) {
                MemberStanding::refresh($member);
            }
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['friendship' => $message]);
    }
}
