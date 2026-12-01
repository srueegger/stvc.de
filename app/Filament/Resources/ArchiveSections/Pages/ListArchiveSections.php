<?php

namespace App\Filament\Resources\ArchiveSections\Pages;

use App\Filament\Resources\ArchiveSections\ArchiveSectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListArchiveSections extends ListRecords
{
    protected static string $resource = ArchiveSectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
