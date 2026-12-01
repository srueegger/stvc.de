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
