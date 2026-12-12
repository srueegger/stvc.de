<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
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

        // Member administration (log "members") is for admins only, like UserPolicy.
        $seesMembers = auth()->user()?->can('viewAny', User::class) ?? false;

        $entries = Activity::query()
            ->when(! $seesMembers, fn (Builder $query) => $query->where(
                fn (Builder $q) => $q->whereNull('log_name')->orWhere('log_name', '!=', 'members'),
            ))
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
