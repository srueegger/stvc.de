<?php

namespace App\Filament\Resources\ArchivePages\Pages;

use App\Filament\Actions\PublicationActions;
use App\Filament\Concerns\ShowsPublicationStatus;
use App\Filament\Resources\ArchivePages\ArchivePageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditArchivePage extends EditRecord
{
    use ShowsPublicationStatus;

    protected static string $resource = ArchivePageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...PublicationActions::make(),
            DeleteAction::make(),
        ];
    }
}
