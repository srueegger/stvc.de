<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Author;

/**
 * redakteure → Author. Only the name is taken over (no e-mail, password or kuerzel).
 */
class AuthorImporter extends Importer
{
    public const SOURCE = 'stvcwebsite.redakteure';

    public function key(): string
    {
        return 'authors';
    }

    public function run(ImportReport $report): void
    {
        $rows = $this->legacy()->table('redakteure')->select(['id', 'vorname', 'nachname'])->lazyById();

        foreach ($rows as $row) {
            $this->upsertByLegacy(Author::class, self::SOURCE, $row->id, function (Author $author) use ($row) {
                $name = trim(LegacyText::plain($row->vorname).' '.LegacyText::plain($row->nachname));

                if ($name === '') {
                    throw new SkipRecord('ohne Namen');
                }

                $author->name = $name;

                if (! $author->exists) {
                    $author->is_public_profile = false;
                }
            });
        }
    }
}
