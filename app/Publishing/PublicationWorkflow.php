<?php

namespace App\Publishing;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PublicationWorkflow
{
    private const EDITORS = ['chefredaktion', 'admin'];

    public function submit(Model $item, User $by): void
    {
        $this->assertStatus($item, [PublicationStatus::Draft], 'submit');

        if ((int) $item->created_by !== $by->id && ! $by->hasAnyRole(self::EDITORS)) {
            throw new InvalidTransition('Nur der Ersteller oder die Chefredaktion darf zur Prüfung einreichen.');
        }

        $this->transition($item, $by, 'submit', [
            'status' => PublicationStatus::InReview,
            'submitted_at' => now(),
        ]);
    }

    public function reject(Model $item, User $by): void
    {
        $this->assertEditor($by);
        $this->assertStatus($item, [PublicationStatus::InReview], 'reject');

        $this->transition($item, $by, 'reject', [
            'status' => PublicationStatus::Draft,
            'reviewed_by' => $by->id,
        ]);
    }

    public function publish(Model $item, User $by, ?CarbonInterface $at = null): void
    {
        $this->assertEditor($by);
        $this->assertStatus($item, [PublicationStatus::Draft, PublicationStatus::InReview], 'publish');

        $scheduled = $at !== null && $at->isFuture();

        $this->transition($item, $by, $scheduled ? 'schedule' : 'publish', [
            'status' => $scheduled ? PublicationStatus::Scheduled : PublicationStatus::Published,
            'published_at' => $at ?? now(),
            'reviewed_by' => $by->id,
        ]);
    }

    public function archive(Model $item, User $by): void
    {
        $this->assertEditor($by);
        $this->assertStatus($item, [PublicationStatus::Published], 'archive');

        $this->transition($item, $by, 'archive', ['status' => PublicationStatus::Archived]);
    }

    /**
     * Scheduler step: scheduled item whose time has come goes live (no causer).
     */
    public function release(Model $item): void
    {
        $this->assertStatus($item, [PublicationStatus::Scheduled], 'release');

        $this->transition($item, null, 'release', ['status' => PublicationStatus::Published]);
    }

    private function assertEditor(User $by): void
    {
        if (! $by->hasAnyRole(self::EDITORS)) {
            throw new InvalidTransition('Dafür fehlen die Rechte (Chefredaktion oder Admin erforderlich).');
        }
    }

    /**
     * @param  list<PublicationStatus>  $allowed
     */
    private function assertStatus(Model $item, array $allowed, string $action): void
    {
        if (! in_array($item->status, $allowed, true)) {
            throw new InvalidTransition("Aktion \"{$action}\" ist im Status \"{$item->status->label()}\" nicht möglich.");
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function transition(Model $item, ?User $by, string $action, array $changes): void
    {
        $from = $item->status;

        DB::transaction(function () use ($item, $by, $action, $changes, $from) {
            $item->forceFill($changes)->save();

            activity('publication')
                ->performedOn($item)
                ->causedBy($by)
                ->withProperties(['from' => $from->value, 'to' => $item->status->value])
                ->log($action);
        });
    }
}
