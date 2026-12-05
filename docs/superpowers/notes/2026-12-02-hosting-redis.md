# Hosting-Anforderungen Redis (für Plan 1d)

Stand: Plan 1c, Task 17. Entscheidung des Auftraggebers (2026-12-02): **nur Redis, kein Memcached** (der Hoster bietet beides an).

## Wofür Redis genutzt wird

| DB | Verbindung | Inhalt | darf verloren gehen? |
|----|-----------|--------|----------------------|
| 0 | `default` | Queue (`QUEUE_CONNECTION=redis`): Bildvarianten, Suchindex (Scout) | nein |
| 1 | `cache` | Cache (`CACHE_STORE=redis`), Seiten-Cache `site:*` | ja (wird neu berechnet) |
| 2 | `session` | Sessions (`SESSION_DRIVER=redis`, `SESSION_CONNECTION=session`) | nein (sonst Abmeldung) |

`php artisan cache:clear` leert nur DB 1.

## Anforderungen

- **Redis ≥ 7.**
- **Persistenz:** AOF aktiv (`appendonly yes`, z. B. `appendfsync everysec`), damit Queue-Aufträge und Sessions einen Neustart überleben.
- **Speicherverhalten** (`maxmemory` setzen, Richtwert ≥ 256 MB):
  - **Zwei Instanzen** (empfohlen, falls der Hoster es erlaubt): Cache-Instanz mit `maxmemory-policy allkeys-lru`; Queue/Sessions-Instanz mit `noeviction`.
  - **Eine Instanz:** `maxmemory-policy volatile-lru`. Alle Cache-Einträge haben eine TTL und dürfen verdrängt werden; Queue-Aufträge und Sessions ohne TTL werden nie verdrängt. Der Versionszähler des Seiten-Caches (`site:version`) hat keine TTL; geht er trotzdem verloren, startet er bei einem Wert über allen früheren (Zeit in ms) – es kommen keine alten Fragmente zurück.
  - Hinweis: Laravel-Sessions in Redis haben eine TTL (`SESSION_LIFETIME`). Bei einer Instanz mit `volatile-lru` könnten Sessions bei Speichermangel vor Cache-Einträgen verdrängt werden; `maxmemory` deshalb großzügig wählen bzw. zwei Instanzen bevorzugen.
- **Zugriff:** Passwort (`requirepass` bzw. ACL-Benutzer) und TLS, oder Redis nur im lokalen/privaten Netz bzw. auf `127.0.0.1`/Unix-Socket erreichbar. Nie öffentlich ohne Authentifizierung.
- **Kein Memcached.**

## Env-Variablen

```dotenv
REDIS_CLIENT=phpredis
REDIS_HOST=…
REDIS_PASSWORD=…
REDIS_PORT=6379
REDIS_DB=0            # Queue
REDIS_CACHE_DB=1      # Cache
REDIS_SESSION_DB=2    # Sessions
# REDIS_PREFIX=…      # bei mehreren Projekten auf derselben Instanz
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_CONNECTION=session
STVC_CACHE_TTL=600
```

Getrennte Hosts (zwei Instanzen): für Sessions `REDIS_SESSION_HOST`, `REDIS_SESSION_PORT`, `REDIS_SESSION_PASSWORD` (ggf. `REDIS_SESSION_USERNAME`, `REDIS_SESSION_URL`); ohne Angabe gelten die `REDIS_*`-Werte. Für eine getrennte Cache-Instanz gibt es noch keine eigenen Variablen (`cache` nutzt `REDIS_HOST`); bei Bedarf in Plan 1d analog ergänzen.

## Betrieb

- Queue-Worker (`php artisan queue:work redis`) muss dauerhaft laufen (Supervisor/systemd); nach jedem Deploy `queue:restart`.
- Jede fertige Bildvariante speichert das Medium und erhöht damit die Inhaltsversion des Seiten-Caches. Während einer großen Variantenerzeugung (z. B. nach dem Import) wird der Seiten-Cache daher laufend erneuert – gewollt, damit Seiten auf die neuen Varianten zeigen; bis dahin liefert `MediaUrls` die Originale.
- Scheduler (`schedule:run` jede Minute) für `stvc:publish-scheduled`.
