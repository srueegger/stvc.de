<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Article;
use App\Models\Character;
use App\Models\Comment;
use App\Models\Episode;
use Illuminate\Database\Eloquent\Model;

/**
 * artikelkommentare (and optionally mediakommentare) → hidden imported Comments.
 *
 * Never read: email, ip, angemeldet. E-mail addresses typed into nickname or text
 * are removed (with a warning). Soft-deleted comments stay deleted.
 *
 * Target by rubric and artikelindex:
 *  - 9 news: struktur_17.index (erstellungsdatum); 4/5/11 focus: struktur_5.id;
 *    7/8/13 reviews: struktur_2/4/13.id; 20: character (struktur_7.id), else focus (struktur_5.id);
 *  - every other rubric with a series: episode by the raw legacy episodennummer (ruling K).
 */
class CommentImporter extends Importer
{
    public const SOURCE = 'stvcwebsite.artikelkommentare';

    public const MEDIA_SOURCE = 'stvcwebsite.mediakommentare';

    private const EMAIL = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/';

    private const GUEST = 'Gast';

    private LegacyRubrics $rubrics;

    /** @var array<string, Model|null> */
    private array $targets = [];

    public function key(): string
    {
        return 'comments';
    }

    public function run(ImportReport $report): void
    {
        $this->rubrics = new LegacyRubrics;
        $this->targets = [];

        foreach ($this->legacy()->table('artikelkommentare')->lazyById() as $row) {
            $this->importRow($report, self::SOURCE, 'artikelkommentare', $row, true);
        }

        if (config('stvc-import.import_media_comments')) {
            foreach ($this->legacy()->table('mediakommentare')->lazyById() as $row) {
                $this->importRow($report, self::MEDIA_SOURCE, 'mediakommentare', $row, false);
            }
        }
    }

    private function importRow(ImportReport $report, string $source, string $table, object $row, bool $hasAuthor): void
    {
        $ref = "{$table}:{$row->id}";

        $this->upsertByLegacy(Comment::class, $source, $row->id, function (Comment $comment) use ($report, $ref, $row, $hasAuthor) {
            $target = $this->target((int) $row->rubriken_id, (int) $row->artikelindex);

            if ($target === null) {
                $report->warn($this->key(), $ref, "target_missing (Rubrik {$row->rubriken_id}, Index {$row->artikelindex})");

                throw new SkipRecord('target_missing');
            }

            $removed = 0;
            $body = $this->clean(LegacyText::plain($row->kommentar), $removed);

            if ($body === null) {
                throw new SkipRecord('ohne Text');
            }

            $nickname = $hasAuthor ? $this->clean(LegacyText::plain($row->benutzername), $removed) : null;

            if ($removed > 0) {
                $report->warn($this->key(), $ref, "{$removed} E-Mail-Adresse(n) in Text/Name entfernt");
            }

            $comment->commentable()->associate($target);
            $comment->fill([
                'legacy_nickname' => $nickname ?? ($hasAuthor ? null : self::GUEST),
                'body' => $body,
                'is_imported' => true,
                'is_hidden' => false,
            ]);

            if (! $comment->exists) {
                $date = $hasAuthor ? LegacyText::timestamp($row->erstellungsdatum) : null;
                $comment->created_at = $date ?? ($target instanceof Article ? $target->published_at : null) ?? now();
            }
        });
    }

    private function clean(?string $text, int &$removed): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = preg_replace(self::EMAIL, '', $text, -1, $count);
        $removed += $count;
        $text = trim(preg_replace('/[ \t]{2,}/', ' ', $text));

        return $text === '' ? null : $text;
    }

    private function target(int $rubric, int $index): ?Model
    {
        $key = "{$rubric}:{$index}";

        if (! array_key_exists($key, $this->targets)) {
            $this->targets[$key] = $index <= 0 ? null : $this->resolve($rubric, $index);
        }

        return $this->targets[$key];
    }

    private function resolve(int $rubric, int $index): ?Model
    {
        return match ($rubric) {
            9 => Article::findByLegacy(ArticleImporter::NEWS_INDEX_SOURCE, $index),
            4, 5 => Article::findByLegacy(ArticleImporter::FOCUS_SOURCE, $index),
            11 => Article::findByLegacy(ReviewImporter::GAME_SOURCE, $index) ?? Article::findByLegacy(ArticleImporter::FOCUS_SOURCE, $index),
            7 => Article::findByLegacy(ReviewImporter::BOOK_SOURCE, $index),
            8 => Article::findByLegacy(ReviewImporter::FILM_SOURCE, $index),
            13 => Article::findByLegacy(ReviewImporter::GAME_SOURCE, $index),
            20 => Character::findByLegacy(CharacterImporter::SOURCE, $index) ?? Article::findByLegacy(ArticleImporter::FOCUS_SOURCE, $index),
            default => $this->episode($rubric, $index),
        };
    }

    private function episode(int $rubric, int $index): ?Episode
    {
        $series = $this->rubrics->seriesForRubric($rubric);

        return $series === null ? null : $this->rubrics->episodeByNumber($series, $index);
    }
}
