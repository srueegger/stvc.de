# STVC

Website des STVC (Laravel + Filament), lokale Entwicklung mit ddev.

## Setup

```sh
ddev start                      # legt auch die Test-Datenbank "test" (utf8mb4) an
ddev composer install
cp .env.example .env && ddev artisan key:generate
ddev artisan migrate
ddev exec ./vendor/bin/pest     # Tests laufen gegen MariaDB (Datenbank "test")
```

Dienste: MariaDB 11.4, Redis (Cache/Queue), Meilisearch (`http://meilisearch:7700`).

## Suche (Meilisearch / Scout)

Veröffentlichte Episoden, Artikel, Archivseiten und Charaktere werden über Laravel Scout in Meilisearch indexiert (Entwürfe nie). Der Index-Präfix kommt aus `SCOUT_PREFIX`.

```sh
ddev artisan scout:sync-index-settings   # Filter-/Sortier-Attribute setzen (einmalig und nach Änderungen in config/scout.php)
ddev artisan scout:import "App\Models\Article"   # je Modell: Episode, Article, ArchivePage, Character
```

Statuswechsel über den Workflow (inkl. `stvc:publish-scheduled`) aktualisieren den Index automatisch, nach dem Commit der Transaktion. In Produktion läuft das über die Queue (`SCOUT_QUEUE=true`, Redis): dort muss ein Queue-Worker laufen, sonst werden Änderungen nicht indexiert.
