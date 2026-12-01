<?php

namespace App\Filament\Support;

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Delete actions for parent records whose children must be removed first.
 * The FK is RESTRICT; this hides/blocks the action up front and turns a
 * remaining FK violation into a readable notification.
 */
class GuardedDelete
{
    public const MESSAGE = 'Bitte zuerst die zugehörigen Inhalte entfernen.';

    public static function action(string ...$childRelations): DeleteAction
    {
        return DeleteAction::make()
            ->hidden(fn (Model $record): bool => self::hasChildren($record, $childRelations))
            ->using(function (Model $record) use ($childRelations): bool {
                if (self::hasChildren($record, $childRelations)) {
                    self::notify();

                    return false;
                }

                try {
                    return (bool) $record->delete();
                } catch (QueryException) {
                    self::notify();

                    return false;
                }
            })
            ->failureNotification(null);
    }

    public static function bulk(string ...$childRelations): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->using(function (DeleteBulkAction $action, Collection $records) use ($childRelations): void {
                $blocked = false;

                foreach ($records as $record) {
                    if (self::hasChildren($record, $childRelations)) {
                        $blocked = true;
                        $action->reportBulkProcessingFailure();

                        continue;
                    }

                    try {
                        $record->delete() || $action->reportBulkProcessingFailure();
                    } catch (QueryException) {
                        $blocked = true;
                        $action->reportBulkProcessingFailure();
                    }
                }

                if ($blocked) {
                    self::notify();
                }
            });
    }

    /** @param array<int, string> $relations */
    protected static function hasChildren(Model $record, array $relations): bool
    {
        foreach ($relations as $relation) {
            if ($record->{$relation}()->exists()) {
                return true;
            }
        }

        return false;
    }

    protected static function notify(): void
    {
        Notification::make()->danger()->title(self::MESSAGE)->send();
    }
}
