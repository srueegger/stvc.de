<?php

namespace App\Filament\Resources\Forums;

use App\Filament\Resources\Forums\Pages\CreateForum;
use App\Filament\Resources\Forums\Pages\EditForum;
use App\Filament\Resources\Forums\Pages\ListForums;
use App\Filament\Resources\Forums\Schemas\ForumForm;
use App\Filament\Resources\Forums\Tables\ForumsTable;
use App\Models\Forum;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ForumResource extends Resource
{
    protected static ?string $model = Forum::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Forum';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Forum';

    protected static ?string $pluralModelLabel = 'Foren';

    protected static ?string $slug = 'foren';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ForumForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ForumsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForums::route('/'),
            'create' => CreateForum::route('/create'),
            'edit' => EditForum::route('/{record}/edit'),
        ];
    }
}
