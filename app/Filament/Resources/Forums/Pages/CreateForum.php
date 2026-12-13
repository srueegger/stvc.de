<?php

namespace App\Filament\Resources\Forums\Pages;

use App\Filament\Resources\Forums\ForumResource;
use App\Filament\Support\ForumStructure;
use App\Models\Forum;
use Filament\Resources\Pages\CreateRecord;

class CreateForum extends CreateRecord
{
    protected static string $resource = ForumResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['locally_modified_at'] = now();
        $data['position'] = (int) Forum::query()->where('category_id', $data['category_id'])->max('position') + 1;

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Forum $forum */
        $forum = $this->record;

        ForumStructure::log('created', $forum, [
            'fields' => array_keys($forum->getAttributes()),
            'moderators' => $forum->confirmedModerators()->pluck('users.id')->all(),
        ]);
    }
}
