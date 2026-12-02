<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Character;
use App\Publishing\PublicationStatus;

/**
 * struktur_7 → Character, attached to the series of its rubric.
 */
class CharacterImporter extends Importer
{
    public const SOURCE = 'stvcwebsite.struktur_7';

    public function key(): string
    {
        return 'characters';
    }

    public function searchableModels(): array
    {
        return [Character::class];
    }

    public function run(ImportReport $report): void
    {
        $rubrics = new LegacyRubrics;

        foreach ($this->legacy()->table('struktur_7')->lazyById() as $row) {
            $series = $row->rubriken_id === null ? null : $rubrics->seriesForRubric((int) $row->rubriken_id);

            $this->upsertByLegacy(
                Character::class,
                self::SOURCE,
                $row->id,
                function (Character $character) use ($row, $series) {
                    if ($series === null) {
                        throw new SkipRecord('Rubrik ohne Serie');
                    }

                    $name = LegacyText::plain($row->charaktername);

                    if ($name === null || $name === '') {
                        throw new SkipRecord('ohne Namen');
                    }

                    $character->fill([
                        'name' => $name,
                        'actor_name' => LegacyText::plain($row->schauspielername),
                        'summary' => LegacyText::plain($row->vorschautext),
                        'biography_character' => LegacyText::html($row->biografie_charakter),
                        'biography_actor' => LegacyText::html($row->biografie_schauspieler),
                        'rank' => LegacyText::plain($row->charakter_rang),
                        'birth_date_text' => LegacyText::plain($row->charakter_geburtsdatum),
                        'birth_place' => LegacyText::plain($row->charakter_geburtsort),
                        'actor_birth_date' => LegacyText::germanDate(LegacyText::plain($row->schauspieler_geburtsdatum)),
                        'actor_birth_place' => LegacyText::plain($row->schauspieler_geburtsort),
                        'sort' => (int) $row->reihenfolge,
                    ]);

                    $character->forceFill([
                        'status' => (string) $row->aktiv === '0' ? PublicationStatus::Draft : PublicationStatus::Published,
                        'published_at' => LegacyText::timestamp($row->erstellungsdatum) ?? $character->published_at ?? now(),
                        'created_by' => null,
                    ]);
                },
                function (Character $character) use ($series) {
                    $changes = $character->series()->syncWithoutDetaching([$series->id]);

                    return $changes['attached'] !== [];
                },
            );
        }
    }
}
