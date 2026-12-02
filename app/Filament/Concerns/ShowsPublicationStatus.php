<?php

namespace App\Filament\Concerns;

use App\Filament\Actions\PublicationActions;
use App\Publishing\Publishable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * For edit pages of HasPublication models: shows the current status
 * as a badge below the heading.
 */
trait ShowsPublicationStatus
{
    public function getSubheading(): string|Htmlable|null
    {
        $record = $this->getRecord();

        if (! $record instanceof Publishable) {
            return null;
        }

        return new HtmlString(view('filament.publication-status-badge', [
            'label' => $record->status->label(),
            'color' => PublicationActions::statusColor($record->status),
            'publishedAt' => $record->published_at,
        ])->render());
    }
}
