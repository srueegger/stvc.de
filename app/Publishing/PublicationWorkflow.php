<?php

namespace App\Publishing;

use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PublicationWorkflow
{
    /** Statuses from which each user-triggered transition may start. */
    private const FROM = [
        'submit' => [PublicationStatus::Draft],
        'reject' => [PublicationStatus::InReview],
        'publish' => [PublicationStatus::Draft, PublicationStatus::InReview, PublicationStatus::Scheduled],
        'unschedule' => [PublicationStatus::Scheduled],
        'archive' => [PublicationStatus::Published],
    ];

    /**
     * Whether $by may run $transition (submit, reject, publish, unschedule, archive)
     * on $item in its current status. Mirrors the checks of the transition methods.
     *
     * @param  Model&Publishable  $item
     */
    public function allows(string $transition, Model $item, User $by): bool
    {
        if (! array_key_exists($transition, self::FROM)) {
            return false;
        }

        $permitted = $transition === 'submit'
            ? $this->maySubmit($item, $by)
            : $by->isEditor();

        return $permitted && in_array($item->status, self::FROM[$transition], true);
    }

    /** @param  Model&Publishable  $item */
    public function submit(Model $item, User $by): void
    {
        if (! $this->maySubmit($item, $by)) {
            throw new InvalidTransition('Nur der Ersteller oder die Chefredaktion darf zur Prüfung einreichen.');
        }

        $this->transition($item, $by, 'submit', self::FROM['submit'], fn () => [
            'status' => PublicationStatus::InReview,
            'submitted_at' => now(),
        ]);
    }

    /** @param  Model&Publishable  $item */
    public function reject(Model $item, User $by): void
    {
        $this->assertEditor($by);

        $this->transition($item, $by, 'reject', self::FROM['reject'], fn () => [
            'status' => PublicationStatus::Draft,
            'reviewed_by' => $by->id,
        ]);
    }

    /**
     * Publish now or schedule (future $at). Also reschedules an already scheduled item.
     *
     * @param  Model&Publishable  $item
     */
    public function publish(Model $item, User $by, ?CarbonInterface $at = null): void
    {
        $this->assertEditor($by);

        $at = $at?->copy()->setTimezone(config('app.timezone'));
        $scheduled = $at !== null && $at->isFuture();

        $this->transition(
            $item,
            $by,
            $scheduled ? 'schedule' : 'publish',
            self::FROM['publish'],
            fn () => [
                'status' => $scheduled ? PublicationStatus::Scheduled : PublicationStatus::Published,
                'published_at' => $at ?? now(),
                'reviewed_by' => $by->id,
            ],
        );
    }

    /**
     * Take a scheduled item back to draft and clear its date.
     *
     * @param  Model&Publishable  $item
     */
    public function unschedule(Model $item, User $by): void
    {
        $this->assertEditor($by);

        $this->transition($item, $by, 'unschedule', self::FROM['unschedule'], fn () => [
            'status' => PublicationStatus::Draft,
            'published_at' => null,
        ]);
    }

    /** @param  Model&Publishable  $item */
    public function archive(Model $item, User $by): void
    {
        $this->assertEditor($by);

        $this->transition($item, $by, 'archive', self::FROM['archive'], fn () => [
            'status' => PublicationStatus::Archived,
        ]);
    }

    /**
     * Scheduler step: scheduled item whose time has come goes live (no causer).
     *
     * @param  Model&Publishable  $item
     */
    public function release(Model $item): void
    {
        $this->transition($item, null, 'release', [PublicationStatus::Scheduled], fn () => [
            'status' => PublicationStatus::Published,
        ]);
    }

    /** @param  Model&Publishable  $item */
    private function maySubmit(Model $item, User $by): bool
    {
        return (int) $item->created_by === $by->id || $by->isEditor();
    }

    private function assertEditor(User $by): void
    {
        if (! $by->isEditor()) {
            throw new InvalidTransition('Dafür fehlen die Rechte (Chefredaktion oder Admin erforderlich).');
        }
    }

    /**
     * Re-reads the row under a lock so stale models cannot replay transitions.
     *
     * @param  Model&Publishable  $item
     * @param  list<PublicationStatus>  $allowed
     * @param  Closure(): array<string, mixed>  $changes
     */
    private function transition(Model $item, ?User $by, string $action, array $allowed, Closure $changes): void
    {
        DB::transaction(function () use ($item, $by, $action, $allowed, $changes) {
            $locked = $item->newQuery()->lockForUpdate()->findOrFail($item->getKey());
            $from = $locked->status;

            if (! in_array($from, $allowed, true)) {
                throw new InvalidTransition("Aktion \"{$action}\" ist im Status \"{$from->label()}\" nicht möglich.");
            }

            $locked->forceFill($changes())->save();
            $item->setRawAttributes($locked->getAttributes(), true);

            activity('publication')
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties(['from' => $from->value, 'to' => $locked->status->value])
                ->log($action);
        });
    }
}
