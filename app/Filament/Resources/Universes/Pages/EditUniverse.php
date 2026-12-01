<?php

namespace App\Filament\Resources\Universes\Pages;

use App\Filament\Resources\Universes\UniverseResource;
use App\Filament\Support\GuardedDelete;
use Filament\Resources\Pages\EditRecord;

class EditUniverse extends EditRecord
{
    protected static string $resource = UniverseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GuardedDelete::action('series'),
        ];
    }
}
