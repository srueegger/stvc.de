<?php

namespace App\Filament\Resources\ForumCategories\Pages;

use App\Filament\Resources\ForumCategories\ForumCategoryResource;
use App\Filament\Support\ForumStructure;
use App\Models\ForumCategory;
use Filament\Resources\Pages\CreateRecord;

class CreateForumCategory extends CreateRecord
{
    protected static string $resource = ForumCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['locally_modified_at'] = now();
        $data['position'] = (int) ForumCategory::query()->max('position') + 1;

        return $data;
    }

    protected function afterCreate(): void
    {
        ForumStructure::log('created', $this->record, ['fields' => array_keys($this->record->getAttributes())]);
    }
}
