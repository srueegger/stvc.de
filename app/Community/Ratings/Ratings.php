<?php

namespace App\Community\Ratings;

use App\Models\MemberRating;
use App\Models\User;
use App\Points\MemberStanding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Ratings of members (1 to 10 with a mandatory opinion, ruling E7: a rating can be changed).
 *
 * Rule violations throw ValidationException with a German message (key `rating` for the situation,
 * `score` and `opinion` for the fields). Only an admin deletes an opinion (else AuthorizationException)
 * and that is logged. Every change refreshes the standing of the rated member.
 */
final class Ratings
{
    public const MAX_PER_HOUR = 10;

    private const DECAY_SECONDS = 3600;

    /** Creates the rating of $rater for $rated or changes the existing one. */
    public function rate(User $rater, User $rated, mixed $score, string $opinion): MemberRating
    {
        if (! $rater->isVerifiedMember()) {
            $this->fail('rating', 'Bestätige zuerst deine E-Mail-Adresse, um Mitglieder zu bewerten.');
        }

        if ($rater->id === $rated->id) {
            $this->fail('rating', 'Du kannst dich nicht selbst bewerten.');
        }

        if (! $this->canBeRated($rated)) {
            $this->fail('rating', 'Dieses Mitglied kann nicht bewertet werden.');
        }

        $data = Validator::make(
            ['score' => $score, 'opinion' => trim($opinion)],
            [
                'score' => ['required', 'integer', 'between:'.RatingScale::MIN.','.RatingScale::MAX],
                'opinion' => ['required', 'string', 'max:'.RatingScale::OPINION_MAX],
            ],
            [
                'score.required' => 'Wähle eine Bewertung von 1 bis 10.',
                'score.integer' => 'Wähle eine Bewertung von 1 bis 10.',
                'score.between' => 'Wähle eine Bewertung von 1 bis 10.',
                'opinion.required' => 'Schreibe kurz, warum du so bewertest.',
                'opinion.max' => 'Deine Meinung darf höchstens '.RatingScale::OPINION_MAX.' Zeichen lang sein.',
            ],
        )->validate();

        $key = 'member-rating:'.$rater->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            $this->fail('rating', 'Du hast in der letzten Stunde schon '.self::MAX_PER_HOUR.' Bewertungen abgegeben oder geändert. Versuche es in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' Minuten wieder.');
        }

        $rating = $this->store($rater, $rated, (int) $data['score'], $data['opinion']);

        RateLimiter::hit($key, self::DECAY_SECONDS);
        $this->refresh($rated);

        return $rating;
    }

    /** An admin removes a rating together with its opinion; the log keeps ids and score, not the text. */
    public function delete(User $by, MemberRating $rating): void
    {
        if (! $by->isForumAdmin()) {
            throw new AuthorizationException('Nur Admins löschen Meinungen.');
        }

        $rated = DB::transaction(function () use ($by, $rating): ?User {
            $current = MemberRating::query()->lockForUpdate()->find($rating->id);

            if ($current === null) {
                $this->fail('rating', 'Diese Meinung gibt es nicht mehr.');
            }

            $current->delete();

            activity('ratings')->causedBy($by)->performedOn($current)
                ->withProperties(['rated_id' => $current->rated_id, 'rater_id' => $current->rater_id, 'score' => $current->score])
                ->log('rating-deleted');

            return User::query()->find($current->rated_id);
        });

        if ($rated !== null) {
            $this->refresh($rated);
        }
    }

    /** Only confirmed, reclaimed members who are no admins get rated. */
    public function canBeRated(User $member): bool
    {
        return $member->isVerifiedMember() && ! $member->isForumAdmin();
    }

    private function store(User $rater, User $rated, int $score, string $opinion): MemberRating
    {
        $attempt = function () use ($rater, $rated, $score, $opinion): MemberRating {
            return DB::transaction(function () use ($rater, $rated, $score, $opinion): MemberRating {
                $rating = MemberRating::query()
                    ->where('rated_id', $rated->id)
                    ->where('rater_id', $rater->id)
                    ->lockForUpdate()
                    ->first();

                if ($rating === null) {
                    return MemberRating::query()->create([
                        'rated_id' => $rated->id,
                        'rater_id' => $rater->id,
                        'score' => $score,
                        'opinion' => $opinion,
                    ]);
                }

                // Touch even when nothing changed, so the rating counts as current.
                $rating->forceFill(['score' => $score, 'opinion' => $opinion, 'updated_at' => now()])->save();

                return $rating;
            });
        };

        try {
            return $attempt();
        } catch (UniqueConstraintViolationException) {
            // The same member rated twice at the same moment: the second one is a change.
            return $attempt();
        }
    }

    /** The averages may be preloaded on the model (profile page); drop them so the fresh data counts. */
    private function refresh(User $rated): void
    {
        unset($rated->ratings_received_avg_score, $rated->ratings_received_count);

        MemberStanding::refresh($rated);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
