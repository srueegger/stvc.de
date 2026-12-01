<?php

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Actions\PublicationActions;
use App\Filament\Concerns\ShowsPublicationStatus;
use App\Filament\Resources\Articles\ArticleResource;
use App\Models\Article;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\URL;

class EditArticle extends EditRecord
{
    use ShowsPublicationStatus;

    /** Lifetime of a preview link in minutes. */
    public const PREVIEW_LIFETIME_MINUTES = 60;

    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Vorschau')
                ->color('gray')
                ->icon(Heroicon::OutlinedEye)
                ->url(fn (Article $record): string => URL::temporarySignedRoute(
                    'preview.article',
                    now()->addMinutes(self::PREVIEW_LIFETIME_MINUTES),
                    ['article' => $record],
                ))
                ->openUrlInNewTab(),
            ...PublicationActions::make(),
            DeleteAction::make(),
        ];
    }
}
