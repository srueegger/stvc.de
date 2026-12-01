<?php

namespace App\Filament\Widgets;

use App\Publishing\PublicationStatus;
use Filament\Widgets\Widget;

class ScheduledWidget extends Widget
{
    use ListsPublishableContent;

    protected string $view = 'filament.widgets.content-list';

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    public static function canView(): bool
    {
        return auth()->user()?->isTeamMember() ?? false;
    }

    protected function getViewData(): array
    {
        return [
            'heading' => 'Geplant',
            'emptyText' => 'Nichts geplant.',
            'dateLabel' => 'Erscheint',
            'rows' => $this->contentWithStatus(PublicationStatus::Scheduled, 'published_at'),
        ];
    }
}
