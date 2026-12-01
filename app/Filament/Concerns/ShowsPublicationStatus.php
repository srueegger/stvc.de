<?php

namespace App\Filament\Concerns;

use App\Filament\Actions\PublicationActions;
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
        $status = $this->getRecord()->status;

        return new HtmlString(view('filament.publication-status-badge', [
            'label' => $status->label(),
            'color' => PublicationActions::statusColor($status),
            'publishedAt' => $this->getRecord()->published_at,
        ])->render());
    }
}
