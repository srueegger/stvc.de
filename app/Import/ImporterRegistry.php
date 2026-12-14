<?php

namespace App\Import;

use App\Import\Importers\ArchiveImporter;
use App\Import\Importers\ArticleImporter;
use App\Import\Importers\AuthorImporter;
use App\Import\Importers\AwardImporter;
use App\Import\Importers\CharacterImporter;
use App\Import\Importers\CommentImporter;
use App\Import\Importers\EpisodeImporter;
use App\Import\Importers\FileArchiveImporter;
use App\Import\Importers\ForumPostImporter;
use App\Import\Importers\ForumStructureImporter;
use App\Import\Importers\ForumSubscriptionImporter;
use App\Import\Importers\ForumThreadImporter;
use App\Import\Importers\FriendshipImporter;
use App\Import\Importers\Importer;
use App\Import\Importers\MediaImporter;
use App\Import\Importers\MemberImporter;
use App\Import\Importers\PointStatisticImporter;
use App\Import\Importers\PollImporter;
use App\Import\Importers\RatingImporter;
use App\Import\Importers\RedirectImporter;
use App\Import\Importers\ReviewImporter;
use App\Import\Importers\SeriesImporter;
use App\Import\Importers\ViewershipImporter;
use App\Import\Importers\WarningImporter;

/**
 * Fixed import order; only keys whose importer class exists are mapped.
 * Later tasks add their class via $map; tests can register their own.
 */
class ImporterRegistry
{
    /** @var list<string> */
    public const ORDER = [
        'members', 'awards', 'forum_structure', 'forum_threads', 'forum_posts', 'forum_subscriptions', 'warnings',
        'friendships', 'ratings', 'point_statistics', 'polls',
        'authors', 'series', 'episodes', 'viewerships', 'characters', 'articles',
        'reviews', 'archive', 'files', 'media', 'comments', 'redirects',
    ];

    /** @var array<string, class-string<Importer>> */
    private const MAP = [
        'members' => MemberImporter::class,
        'awards' => AwardImporter::class,
        'forum_structure' => ForumStructureImporter::class,
        'forum_threads' => ForumThreadImporter::class,
        'forum_posts' => ForumPostImporter::class,
        'forum_subscriptions' => ForumSubscriptionImporter::class,
        'warnings' => WarningImporter::class,
        'friendships' => FriendshipImporter::class,
        'ratings' => RatingImporter::class,
        'point_statistics' => PointStatisticImporter::class,
        'polls' => PollImporter::class,
        'authors' => AuthorImporter::class,
        'series' => SeriesImporter::class,
        'episodes' => EpisodeImporter::class,
        'viewerships' => ViewershipImporter::class,
        'characters' => CharacterImporter::class,
        'articles' => ArticleImporter::class,
        'reviews' => ReviewImporter::class,
        'archive' => ArchiveImporter::class,
        'files' => FileArchiveImporter::class,
        'media' => MediaImporter::class,
        'comments' => CommentImporter::class,
        'redirects' => RedirectImporter::class,
    ];

    /** @var array<string, class-string<Importer>> */
    private array $registered = [];

    /**
     * @param  class-string<Importer>  $class
     */
    public function register(string $key, string $class): void
    {
        if (! in_array($key, self::ORDER, true)) {
            throw new \InvalidArgumentException("Unbekannter Importer-Key '{$key}'.");
        }

        $this->registered[$key] = $class;
    }

    /**
     * Known keys in fixed order.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return self::ORDER;
    }

    /**
     * Importer classes by key for all implemented keys, in fixed order.
     *
     * @return array<string, class-string<Importer>>
     */
    public function map(): array
    {
        $all = [...self::MAP, ...$this->registered];
        $ordered = [];

        foreach (self::ORDER as $key) {
            if (isset($all[$key]) && class_exists($all[$key])) {
                $ordered[$key] = $all[$key];
            }
        }

        return $ordered;
    }

    /**
     * @return list<class-string<Importer>>
     */
    public function ordered(): array
    {
        return array_values($this->map());
    }
}
