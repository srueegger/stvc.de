<?php

namespace App\Filament\Widgets;

use App\Publishing\PublicationStatus;
use Carbon\CarbonInterface;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

class InReviewWidget extends Widget
{
    use ListsPublishableContent;

    protected string $view = 'filament.widgets.content-list';

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 1;

    public static function canView(): bool
    {
        return auth()->user()?->isEditor() ?? false;
    }

    protected function getViewData(): array
    {
        return [
            'heading' => 'Zur Prüfung',
            'emptyText' => 'Nichts zur Prüfung eingereicht.',
            'dateLabel' => 'Eingereicht',
            'rows' => $this->rows(),
        ];
    }

    /** @return Collection<int, array{type: string, title: string, date: ?CarbonInterface, url: string}> */
    private function rows(): Collection
    {
        return $this->contentWithStatus(PublicationStatus::InReview, 'submitted_at');
    }
}
