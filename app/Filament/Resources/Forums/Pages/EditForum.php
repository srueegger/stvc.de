<?php

namespace App\Filament\Resources\Forums\Pages;

use App\Filament\Resources\Forums\ForumResource;
use App\Filament\Support\ForumStructure;
use App\Models\Forum;
use Filament\Resources\Pages\EditRecord;

class EditForum extends EditRecord
{
    protected static string $resource = ForumResource::class;

    /** @var list<int> */
    private array $moderatorsBefore = [];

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

    protected function beforeSave(): void
    {
        $this->moderatorsBefore = $this->moderatorIds();
    }

    protected function afterSave(): void
    {
        $fields = array_values(array_diff(array_keys($this->record->getChanges()), ['updated_at', 'locally_modified_at']));
        $after = $this->moderatorIds();
        $added = array_values(array_diff($after, $this->moderatorsBefore));
        $removed = array_values(array_diff($this->moderatorsBefore, $after));

        if ($added !== [] || $removed !== []) {
            $fields[] = 'moderators';
        }

        ForumStructure::log('updated', $this->record, ['fields' => $fields, 'moderators_added' => $added, 'moderators_removed' => $removed]);
    }

    /** @return list<int> */
    private function moderatorIds(): array
    {
        /** @var Forum $forum */
        $forum = $this->record;

        return $forum->confirmedModerators()->pluck('users.id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
    }
}
