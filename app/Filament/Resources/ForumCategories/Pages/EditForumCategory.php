<?php

namespace App\Filament\Resources\ForumCategories\Pages;

use App\Filament\Resources\ForumCategories\ForumCategoryResource;
use App\Filament\Support\ForumStructure;
use Filament\Resources\Pages\EditRecord;

class EditForumCategory extends EditRecord
{
    protected static string $resource = ForumCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ForumStructure::deleteAction(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['locally_modified_at'] = now();

        return $data;
    }

    protected function afterSave(): void
    {
        $fields = array_values(array_diff(array_keys($this->record->getChanges()), ['updated_at', 'locally_modified_at']));
        ForumStructure::log('updated', $this->record, ['fields' => $fields]);
    }
}
