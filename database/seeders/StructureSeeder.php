<?php

namespace Database\Seeders;

use App\Models\ArchiveSection;
use App\Models\Page;
use App\Models\Universe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Strukturdaten für alle Umgebungen. Idempotent; legt bewusst keine Serien an
 * (die kommen aus dem Import oder von der Redaktion).
 */
class StructureSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Star Trek', 'Weitere Sci-Fi'] as $sort => $name) {
            Universe::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'sort' => $sort]);
        }

        foreach (['Technikcenter', 'Jahresrückblicke', 'Kochrezepte', 'STVC-Geschichte'] as $sort => $title) {
            ArchiveSection::firstOrCreate(['slug' => Str::slug($title, '-', 'de')], ['title' => $title, 'sort' => $sort]);
        }

        // Leere Entwürfe: Texte und Veröffentlichung pflegt die Redaktion; nie überschreiben.
        $pages = [
            'impressum' => ['Impressum', true],
            'datenschutz' => ['Datenschutz', true],
            'kontakt' => ['Kontakt', true],
            'community' => ['Die Community kehrt zurück', false],
        ];
        $sort = 0;
        foreach ($pages as $slug => [$title, $inFooter]) {
            Page::firstOrCreate(
                ['slug' => $slug],
                ['title' => $title, 'show_in_footer' => $inFooter, 'sort' => $inFooter ? $sort : 0],
            );
            $sort += $inFooter ? 1 : 0;
        }
    }
}
