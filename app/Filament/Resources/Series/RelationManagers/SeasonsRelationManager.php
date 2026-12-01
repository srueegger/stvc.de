<?php

namespace App\Filament\Resources\Series\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class SeasonsRelationManager extends RelationManager
{
    protected static string $relationship = 'seasons';

    protected static ?string $title = 'Staffeln';

    protected static ?string $modelLabel = 'Staffel';

    protected static ?string $pluralModelLabel = 'Staffeln';

    /**
     * Rows of this relation may only be changed by users allowed to update the owner.
     */
    #[Unexposed]
    public function isReadOnly(): bool
    {
        return parent::isReadOnly() || ! (auth()->user()?->can('update', $this->getOwnerRecord()) ?? false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('number')
                    ->label('Nummer')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('series_id', $this->getOwnerRecord()->getKey())),
                TextInput::make('title')
                    ->label('Titel')
                    ->maxLength(255),
                RichEditor::make('description')
                    ->label('Beschreibung')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->defaultSort('number')
            ->columns([
                TextColumn::make('number')
                    ->label('Nummer')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Titel'),
                TextColumn::make('episodes_count')
                    ->label('Episoden')
                    ->counts('episodes'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
