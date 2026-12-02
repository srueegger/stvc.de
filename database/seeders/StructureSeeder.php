<?php

namespace Database\Seeders;

use App\Models\ArchiveSection;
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
    }
}
