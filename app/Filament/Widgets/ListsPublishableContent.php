<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ArchivePages\ArchivePageResource;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Characters\CharacterResource;
use App\Filament\Resources\Episodes\EpisodeResource;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Publishing\PublicationStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Collects publishable items of all content types with a given status,
 * as rows of type label, title, date and edit URL.
 */
trait ListsPublishableContent
{
    /** @var array<class-string<Model>, array{label: string, resource: class-string, title: string}> */
    private const CONTENT_TYPES = [
        Article::class => ['label' => 'Artikel', 'resource' => ArticleResource::class, 'title' => 'title'],
        Episode::class => ['label' => 'Episode', 'resource' => EpisodeResource::class, 'title' => 'title'],
        Character::class => ['label' => 'Charakter', 'resource' => CharacterResource::class, 'title' => 'name'],
        ArchivePage::class => ['label' => 'Archivseite', 'resource' => ArchivePageResource::class, 'title' => 'title'],
    ];

    /**
     * @return Collection<int, array{type: string, title: string, date: ?CarbonInterface, url: string}>
     */
    protected function contentWithStatus(PublicationStatus $status, string $orderBy, string $direction = 'asc', int $limit = 25): Collection
    {
        $rows = collect();

        foreach (self::CONTENT_TYPES as $model => $meta) {
            $model::query()
                ->where('status', $status->value)
                ->orderBy($orderBy, $direction)
                ->limit($limit)
                ->get()
                ->each(fn (Model $item) => $rows->push([
                    'type' => $meta['label'],
                    'title' => (string) $item->getAttribute($meta['title']),
                    'date' => $item->getAttribute($orderBy),
                    'url' => $meta['resource']::getUrl('edit', ['record' => $item]),
                ]));
        }

        $rows = $rows->sortBy(fn (array $row) => $row['date']?->getTimestamp() ?? 0, descending: $direction === 'desc');

        return $rows->values()->take($limit);
    }
}
