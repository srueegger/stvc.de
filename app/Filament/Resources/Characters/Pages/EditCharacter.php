<?php

namespace App\Filament\Resources\Characters\Pages;

use App\Filament\Actions\PublicationActions;
use App\Filament\Concerns\ShowsPublicationStatus;
use App\Filament\Resources\Characters\CharacterResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCharacter extends EditRecord
{
    use ShowsPublicationStatus;

    protected static string $resource = CharacterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...PublicationActions::make(),
            DeleteAction::make(),
        ];
    }
}
