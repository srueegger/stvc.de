<?php

namespace App\Filament\Resources\ForumCategories\Tables;

use App\Filament\Support\ForumStructure;
use App\Models\ForumCategory;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ForumCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->afterReordering(function (array $order): void {
                ForumStructure::markModified(ForumCategory::class, $order);
                ForumStructure::log('reordered', null, ['model' => ForumCategory::class, 'ids' => array_values($order)]);
            })
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable(),
                TextColumn::make('forums_count')
                    ->label('Foren')
                    ->counts('forums'),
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
