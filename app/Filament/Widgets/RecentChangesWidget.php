<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;
use Spatie\Activitylog\Models\Activity;

class RecentChangesWidget extends Widget
{
    protected string $view = 'filament.widgets.recent-changes';

    protected static bool $isLazy = false;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->isTeamMember() ?? false;
    }

    protected function getViewData(): array
    {
        $labels = [
            'submit' => 'eingereicht',
            'reject' => 'zurückgewiesen',
            'publish' => 'veröffentlicht',
            'schedule' => 'geplant',
            'unschedule' => 'Planung aufgehoben',
            'archive' => 'archiviert',
            'release' => 'automatisch veröffentlicht',
            'created' => 'erstellt',
            'updated' => 'bearbeitet',
            'deleted' => 'gelöscht',
        ];

        $entries = Activity::query()
            ->with(['subject', 'causer'])
            ->latest()
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Activity $activity) => [
                'subject_type' => $activity->subject_type ? class_basename($activity->subject_type) : null,
                'subject_title' => $activity->subject?->getAttribute('title') ?? $activity->subject?->getAttribute('name'),
                'action' => $labels[$activity->description] ?? $activity->description,
                'causer' => $activity->causer?->getAttribute('name') ?? 'System',
                'at' => $activity->created_at,
            ]);

        return ['entries' => $entries];
    }
}
