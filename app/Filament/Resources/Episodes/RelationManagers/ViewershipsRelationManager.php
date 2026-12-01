<?php

namespace App\Filament\Resources\Episodes\RelationManagers;

use App\Enums\Market;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

class ViewershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'viewerships';

    protected static ?string $title = 'Quoten';

    protected static ?string $modelLabel = 'Quote';

    protected static ?string $pluralModelLabel = 'Quoten';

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
            ->columns(2)
            ->components([
                Select::make('market')
                    ->label('Markt')
                    ->options(self::marketOptions())
                    ->rule(Rule::enum(Market::class))
                    ->required(),
                DatePicker::make('aired_on')
                    ->label('Ausgestrahlt am'),
                self::count('viewers', 'Zuschauer'),
                self::decimal('share', 'Marktanteil (%)'),
                self::count('viewers_14_49', 'Zuschauer 14–49'),
                self::decimal('share_14_49', 'Marktanteil 14–49 (%)'),
                self::decimal('rating', 'Rating'),
                self::decimal('rating_share', 'Rating-Share'),
                self::count('rank', 'Platz'),
                self::decimal('overnight_rating', 'Overnight-Rating'),
                self::decimal('overnight_share', 'Overnight-Share'),
                Textarea::make('note')
                    ->label('Notiz')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('market')
            ->defaultSort('aired_on')
            ->columns([
                TextColumn::make('market')
                    ->label('Markt')
                    ->badge()
                    ->formatStateUsing(fn (Market $state): string => strtoupper($state->value)),
                TextColumn::make('aired_on')
                    ->label('Ausgestrahlt am')
                    ->date('d.m.Y')
                    ->sortable(),
                TextColumn::make('viewers')
                    ->label('Zuschauer')
                    ->numeric(locale: 'de'),
                TextColumn::make('share')
                    ->label('MA %'),
                TextColumn::make('viewers_14_49')
                    ->label('14–49')
                    ->numeric(locale: 'de'),
                TextColumn::make('share_14_49')
                    ->label('MA 14–49 %'),
                TextColumn::make('rating')
                    ->label('Rating'),
                TextColumn::make('rank')
                    ->label('Platz'),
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

    /**
     * @return array<string, string>
     */
    private static function marketOptions(): array
    {
        return collect(Market::cases())->mapWithKeys(fn (Market $m) => [$m->value => strtoupper($m->value)])->all();
    }

    private static function count(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->integer()->minValue(0);
    }

    private static function decimal(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(999.99);
    }
}
