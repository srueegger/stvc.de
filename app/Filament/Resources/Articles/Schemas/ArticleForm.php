<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Enums\ArticleType;
use App\Enums\ReviewSubjectType;
use App\Filament\Schemas\MediaTab;
use App\Filament\Schemas\RichText;
use App\Models\Article;
use App\Models\Tag;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Artikel')
                    ->columnSpanFull()
                    ->tabs([
                        self::contentTab(),
                        self::assignmentTab(),
                        MediaTab::make(Article::class, gallery: false),
                    ]),
            ]);
    }

    public static function isReview(mixed $type): bool
    {
        $type = $type instanceof ArticleType ? $type : ArticleType::tryFrom((string) $type);

        return $type === ArticleType::Review;
    }

    private static function contentTab(): Tab
    {
        return Tab::make('Inhalt')
            ->columns(2)
            ->schema([
                Select::make('type')
                    ->label('Typ')
                    ->options(ArticleType::options())
                    ->default(ArticleType::News->value)
                    ->required()
                    ->live(),
                TextInput::make('kicker')
                    ->label('Schlagzeile')
                    ->helperText('Kurze Dachzeile über dem Titel')
                    ->maxLength(255),
                TextInput::make('title')
                    ->label('Titel')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Textarea::make('lead')
                    ->label('Einleitung')
                    ->rows(3)
                    ->columnSpanFull(),
                RichText::make('body')
                    ->label('Text')
                    ->columnSpanFull(),
                self::reviewSubjectSection(),
            ]);
    }

    private static function reviewSubjectSection(): Section
    {
        return Section::make('Rezensionsobjekt')
            ->key('reviewSubjectSection')
            ->relationship('reviewSubject', condition: fn (Get $get): bool => self::isReview($get('type')))
            ->visible(fn (Get $get): bool => self::isReview($get('type')))
            ->columnSpanFull()
            ->columns(2)
            ->schema([
                Select::make('type')
                    ->label('Art')
                    ->options(ReviewSubjectType::options())
                    ->required(),
                TextInput::make('title')
                    ->label('Titel')
                    ->required()
                    ->maxLength(255),
                KeyValue::make('details')
                    ->label('Details')
                    ->keyLabel('Angabe')
                    ->valueLabel('Wert')
                    ->helperText('z. B. Autor, Verlag, Regie, Plattform'),
                KeyValue::make('scores')
                    ->label('Teilwertungen')
                    ->keyLabel('Kriterium')
                    ->valueLabel('Note'),
                TextInput::make('overall_score')
                    ->label('Gesamtnote')
                    ->helperText('0 bis 10')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(10)
                    ->step(0.1),
            ]);
    }

    private static function assignmentTab(): Tab
    {
        return Tab::make('Zuordnung')
            ->columns(2)
            ->schema([
                Select::make('series')
                    ->label('Serien')
                    ->relationship('series', 'title')
                    ->multiple()
                    ->preload()
                    ->searchable(),
                Select::make('authors')
                    ->label('Autoren')
                    ->relationship('authors', 'name')
                    ->multiple()
                    ->preload()
                    ->searchable(),
                Select::make('tags')
                    ->label('Tags')
                    ->relationship('tags', 'name')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(255)
                            ->unique(Tag::class, 'name'),
                    ])
                    ->columnSpanFull(),
                Select::make('article_series_id')
                    ->label('Artikelserie')
                    ->relationship('articleSeries', 'title')
                    ->preload()
                    ->searchable()
                    ->live(),
                TextInput::make('part_number')
                    ->label('Teil')
                    ->integer()
                    ->minValue(1)
                    ->requiredWith('article_series_id')
                    ->visible(fn (Get $get): bool => filled($get('article_series_id'))),
                TextInput::make('source_name')
                    ->label('Quelle')
                    ->maxLength(255),
                TextInput::make('source_url')
                    ->label('Quell-URL')
                    ->url()
                    ->rule('regex:/^https?:\/\//i')
                    ->maxLength(2048),
            ]);
    }
}
