<?php

namespace App\Filament\Resources\ArchiveSections\Pages;

use App\Filament\Resources\ArchiveSections\ArchiveSectionResource;
use App\Filament\Support\GuardedDelete;
use Filament\Resources\Pages\EditRecord;

class EditArchiveSection extends EditRecord
{
    protected static string $resource = ArchiveSectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GuardedDelete::action('pages'),
        ];
    }
}
