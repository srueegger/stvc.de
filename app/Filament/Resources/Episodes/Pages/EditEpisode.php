<?php

namespace App\Filament\Resources\Episodes\Pages;

use App\Filament\Actions\PublicationActions;
use App\Filament\Concerns\ShowsPublicationStatus;
use App\Filament\Resources\Episodes\EpisodeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEpisode extends EditRecord
{
    use ShowsPublicationStatus;

    protected static string $resource = EpisodeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...PublicationActions::make(),
            DeleteAction::make(),
        ];
    }
}
