<?php

namespace App\Filament\Resources\ArchivePages\Pages;

use App\Filament\Resources\ArchivePages\ArchivePageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListArchivePages extends ListRecords
{
    protected static string $resource = ArchivePageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
