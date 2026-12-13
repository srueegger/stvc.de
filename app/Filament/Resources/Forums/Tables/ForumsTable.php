<?php

namespace App\Filament\Resources\Forums\Tables;

use App\Filament\Resources\Forums\Schemas\ForumForm;
use App\Filament\Support\ForumStructure;
use App\Models\Forum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ForumsTable
{
    public static function configure(Table $table): Table
    {
        $positionsBefore = [];

        return $table
            ->defaultSort('position')
            // Order is per category: only while the category filter is active.
            ->reorderable('position', fn (HasTable $livewire): bool => filled($livewire->tableFilters['category_id']['value'] ?? null))
            ->beforeReordering(function (array $order) use (&$positionsBefore): void {
                $positionsBefore = Forum::query()->whereKey($order)->pluck('position', 'id')->all();
            })
            ->afterReordering(function (array $order) use (&$positionsBefore): void {
                $changed = Forum::query()->whereKey($order)->pluck('position', 'id')
                    ->filter(fn (int $position, int $id): bool => ($positionsBefore[$id] ?? null) !== $position)
                    ->keys()->all();
                ForumStructure::markModified(Forum::class, $changed);
                ForumStructure::log('reordered', null, ['model' => Forum::class, 'ids' => array_values($order)]);
            })
            ->paginated(false)
            ->columns([
                TextColumn::make('category.name')
                    ->label('Kategorie'),
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('access')
                    ->label('Zugriff')
                    ->formatStateUsing(fn (mixed $state): string => ForumForm::ACCESS_LABELS[$state->value ?? $state] ?? (string) $state)
                    ->badge(),
                TextColumn::make('threads_count')
                    ->label('Themen')
                    ->numeric(),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Kategorie')
                    ->relationship('category', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                ForumStructure::deleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ForumStructure::deleteBulk(),
                ]),
            ]);
    }
}
