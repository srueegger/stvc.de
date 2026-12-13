<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Laravel\Scout\Builder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;

/**
 * Scout-Treiber, der wie Meilisearch einen eigenen Index haelt: Er kennt nur, was ueber
 * searchable()/unsearchable() hineinkam, und filtert where/whereIn auf den gespeicherten
 * Dokumenten. So zeigen Tests, ob Aenderungen den Index wirklich erreichen (der
 * Collection-Treiber liest dagegen bei jeder Suche die Datenbank neu).
 */
class InMemorySearchEngine extends Engine
{
    /** @var array<string, array<int|string, array<string, mixed>>> Dokumente je Index, nach Schluessel */
    public array $indexes = [];

    /** @var list<Builder> every search the engine received, oldest first */
    public array $builders = [];

    /** Registriert den Treiber und macht ihn zum Standard; liefert die Instanz zum Pruefen. */
    public static function install(): self
    {
        $engine = new self;
        app(EngineManager::class)->extend('stvc-memory', fn () => $engine);
        config(['scout.driver' => 'stvc-memory']);

        return $engine;
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    public function documents(string $index): array
    {
        return $this->indexes[$index] ?? [];
    }

    public function update($models): void
    {
        foreach ($models as $model) {
            $this->indexes[$model->indexableAs()][$model->getScoutKey()] = $model->toSearchableArray();
        }
    }

    public function delete($models): void
    {
        foreach ($models as $model) {
            unset($this->indexes[$model->indexableAs()][$model->getScoutKey()]);
        }
    }

    public function search(Builder $builder): mixed
    {
        return $this->paginate($builder, $builder->limit ?? PHP_INT_MAX, 1);
    }

    public function paginate(Builder $builder, $perPage, $page): mixed
    {
        $this->builders[] = $builder;

        $hits = array_values(array_filter(
            $this->documents($builder->index ?: $builder->model->indexableAs()),
            fn (array $document): bool => $this->matches($builder, $document),
        ));

        usort($hits, fn (array $a, array $b): int => $b['id'] <=> $a['id']);

        return ['hits' => array_slice($hits, ($page - 1) * $perPage, $perPage), 'total' => count($hits)];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function matches(Builder $builder, array $document): bool
    {
        foreach ($builder->wheres as $where) {
            if (($document[$where['field']] ?? null) != $where['value']) {
                return false;
            }
        }

        foreach ($builder->whereIns as $field => $values) {
            if (! in_array($document[$field] ?? null, $values, false)) {
                return false;
            }
        }

        if ($builder->query === '') {
            return true;
        }

        foreach ($document as $value) {
            if (is_scalar($value) && Str::contains(Str::lower((string) $value), Str::lower($builder->query))) {
                return true;
            }
        }

        return false;
    }

    public function mapIds($results): \Illuminate\Support\Collection
    {
        return collect($results['hits'])->pluck('id')->values();
    }

    public function map(Builder $builder, $results, $model): Collection
    {
        $ids = $this->mapIds($results)->all();

        if ($ids === []) {
            return $model->newCollection();
        }

        $positions = array_flip($ids);

        return $model->getScoutModelsByIds($builder, $ids)
            ->sortBy(fn (Model $hit) => $positions[$hit->getScoutKey()])
            ->values();
    }

    public function lazyMap(Builder $builder, $results, $model): LazyCollection
    {
        return LazyCollection::make($this->map($builder, $results, $model)->all());
    }

    public function getTotalCount($results): int
    {
        return $results['total'];
    }

    public function flush($model): void
    {
        unset($this->indexes[$model->indexableAs()]);
    }

    public function createIndex($name, array $options = []): mixed
    {
        return null;
    }

    public function deleteIndex($name): mixed
    {
        unset($this->indexes[$name]);

        return null;
    }
}
