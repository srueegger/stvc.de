<?php

namespace App\Publishing;

use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PublicationWorkflow
{
    private const EDITORS = ['chefredaktion', 'admin'];

    public function submit(Model $item, User $by): void
    {
        if ((int) $item->created_by !== $by->id && ! $by->hasAnyRole(self::EDITORS)) {
            throw new InvalidTransition('Nur der Ersteller oder die Chefredaktion darf zur Prüfung einreichen.');
        }

        $this->transition($item, $by, 'submit', [PublicationStatus::Draft], fn () => [
            'status' => PublicationStatus::InReview,
            'submitted_at' => now(),
        ]);
    }

    public function reject(Model $item, User $by): void
    {
        $this->assertEditor($by);

        $this->transition($item, $by, 'reject', [PublicationStatus::InReview], fn () => [
            'status' => PublicationStatus::Draft,
            'reviewed_by' => $by->id,
        ]);
    }

    /**
     * Publish now or schedule (future $at). Also reschedules an already scheduled item.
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
            [PublicationStatus::Draft, PublicationStatus::InReview, PublicationStatus::Scheduled],
            fn () => [
                'status' => $scheduled ? PublicationStatus::Scheduled : PublicationStatus::Published,
                'published_at' => $at ?? now(),
                'reviewed_by' => $by->id,
            ],
        );
    }

    /**
     * Take a scheduled item back to draft and clear its date.
     */
    public function unschedule(Model $item, User $by): void
    {
        $this->assertEditor($by);

        $this->transition($item, $by, 'unschedule', [PublicationStatus::Scheduled], fn () => [
            'status' => PublicationStatus::Draft,
            'published_at' => null,
        ]);
    }

    public function archive(Model $item, User $by): void
    {
        $this->assertEditor($by);

        $this->transition($item, $by, 'archive', [PublicationStatus::Published], fn () => [
            'status' => PublicationStatus::Archived,
        ]);
    }

    /**
     * Scheduler step: scheduled item whose time has come goes live (no causer).
     */
    public function release(Model $item): void
    {
        $this->transition($item, null, 'release', [PublicationStatus::Scheduled], fn () => [
            'status' => PublicationStatus::Published,
        ]);
    }

    private function assertEditor(User $by): void
    {
        if (! $by->hasAnyRole(self::EDITORS)) {
            throw new InvalidTransition('Dafür fehlen die Rechte (Chefredaktion oder Admin erforderlich).');
        }
    }

    /**
     * Re-reads the row under a lock so stale models cannot replay transitions.
     *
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
