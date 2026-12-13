<?php

namespace App\Filament\Support;

use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Shared rules of the forum structure backend: every save marks the record as locally
 * modified (so a re-import keeps it), changes are logged (activitylog "forum", IDs and
 * field names only) and forums or categories with threads cannot be deleted.
 */
final class ForumStructure
{
    public const DELETE_BLOCKED = 'Erst Themen verschieben.';

    /**
     * @param  class-string<Model>  $model
     * @param  array<int, int|string>  $ids
     */
    public static function markModified(string $model, array $ids): void
    {
        $model::query()->whereKey($ids)->update(['locally_modified_at' => now()]);
    }

    /** @param  array<string, mixed>  $properties */
    public static function log(string $description, ?Model $subject = null, array $properties = []): void
    {
        $activity = activity('forum')->causedBy(auth()->user());

        if ($subject !== null) {
            $activity->performedOn($subject);
        }

        $activity->withProperties($properties)->log($description);
    }

    /** Threads including deleted ones: the FK cascades, so nothing may be dropped silently. */
    public static function hasThreads(Model $record): bool
    {
        $query = ForumThread::withTrashed();

        return match (true) {
            $record instanceof Forum => $query->where('forum_id', $record->getKey())->exists(),
            $record instanceof ForumCategory => $query->whereIn('forum_id', $record->forums()->select('id'))->exists(),
            default => false,
        };
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->using(fn (Model $record): bool => self::delete($record))
            ->failureNotification(null);
    }

    public static function deleteBulk(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->using(function (DeleteBulkAction $action, Collection $records): void {
                foreach ($records as $record) {
                    self::delete($record) || $action->reportBulkProcessingFailure();
                }
            });
    }

    private static function delete(Model $record): bool
    {
        if (self::hasThreads($record)) {
            Notification::make()->danger()->title(self::DELETE_BLOCKED)->send();

            return false;
        }

        $deleted = (bool) $record->delete();
        $deleted && self::log('deleted', null, ['model' => $record::class, 'id' => $record->getKey()]);

        return $deleted;
    }
}
