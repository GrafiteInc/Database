<?php

namespace Grafite\Database;

use InvalidArgumentException;
use Grafite\Database\Tree\TreeQuery;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider;
use Grafite\Database\Commands\TableEmpty;
use Grafite\Database\Commands\TableStart;
use Illuminate\Database\Eloquent\Builder;
use Grafite\Database\Commands\DatabaseDrop;
use Grafite\Database\Commands\DatabaseSize;
use Grafite\Database\Commands\TableOptimize;
use Grafite\Database\Commands\DatabaseBackup;
use Grafite\Database\Commands\DatabaseCreate;
use Grafite\Database\Commands\DatabaseUpload;
use Grafite\Database\Commands\DatabaseRestore;
use Grafite\Database\Commands\DatabaseDownload;
use Illuminate\Pagination\LengthAwarePaginator;
use Grafite\Database\Commands\DatabaseBackupPurge;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class GrafiteDatabaseProvider extends ServiceProvider
{
    /**
     * Boot method.
     */
    public function boot()
    {
        $this->publishes([
            __DIR__ . '/../config/backup.php' => base_path('config/backup.php'),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Builder Macros
        |--------------------------------------------------------------------------
        */
        /*
        | Search one or more columns for a term. Matches on the model's own
        | columns and on "relation.column" attributes are ORed together, and
        | the whole search is wrapped in a single group.
        |
        |   Post::whereLike(['title', 'author.name'], $term);                 // contains
        |   Post::whereLike(['title', 'author.name'], $term, 'prefix');
        |   Post::whereLike(['title', 'body'], $term, SearchMode::FullText, ['mode' => 'boolean']);
        |
        | Modes:
        |  - contains (default): LIKE '%term%'. Matches anywhere, but the
        |    leading wildcard rules out an index, so every row gets scanned.
        |    Use it as a fallback for small tables.
        |  - prefix: LIKE 'term%'. Can range-scan an ordinary index on the column.
        |  - fulltext: MATCH ... AGAINST. Local columns go into one MATCH, and
        |    so do the columns of each relation, so MySQL needs a FULLTEXT index
        |    on exactly that column list. $options goes to whereFullText
        |    (e.g. ['mode' => 'boolean'] or ['expanded' => true]). Not
        |    supported on SQLite.
        |
        | In the LIKE modes, %, _ and ! in the term are escaped (ESCAPE '!') so
        | user input matches literally. Attributes of the same relation share
        | one EXISTS subquery.
        */
        Builder::macro('whereLike', function ($attributes, string $searchTerm, SearchMode|string $mode = SearchMode::Contains, array $options = []) {
            /** @var Builder $this */
            $mode = SearchMode::resolve($mode);

            $columns = [];
            $relations = [];

            foreach (Arr::wrap($attributes) as $attribute) {
                if (Str::contains($attribute, '.')) {
                    [$relationName, $relationAttribute] = explode('.', $attribute);
                    $relations[$relationName][] = $relationAttribute;
                } else {
                    $columns[] = $attribute;
                }
            }

            $match = function (Builder $query, array $columns) use ($mode, $searchTerm, $options) {
                if (! $mode->usesLike()) {
                    return $query->orWhereFullText($columns, $searchTerm, $options);
                }

                $grammar = $query->getQuery()->getGrammar();
                $pattern = $mode->pattern($searchTerm);

                foreach ($columns as $column) {
                    $query->orWhereRaw(
                        $grammar->wrap($column) . " like ? escape '" . SearchMode::ESCAPE . "'",
                        [$pattern]
                    );
                }

                return $query;
            };

            return $this->where(function (Builder $query) use ($columns, $relations, $match) {
                if (! empty($columns)) {
                    $match($query, $columns);
                }

                foreach ($relations as $relationName => $relationColumns) {
                    $query->orWhereHas($relationName, function (Builder $query) use ($relationColumns, $match) {
                        $query->where(fn (Builder $query) => $match($query, $relationColumns));
                    });
                }
            });
        });

        /*
        | Match rows whose JSON column contains the term as a string value
        | anywhere in the document.
        |
        |   Post::whereJsonSearch('tags', 'laravel');
        |   Post::whereJsonSearch('posts.meta', 'draft%');
        |
        | The term is bound, never interpolated. JSON_SEARCH treats % and _ in
        | it as wildcards. The attribute must be a plain column or table.column
        | name; anything else throws.
        |
        | Note: needs JSON_SEARCH (MySQL 5.7+, MariaDB 10.2+).
        */
        Builder::macro('whereJsonSearch', function (string $attribute, string $searchTerm) {
            /** @var Builder $this */
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $attribute)) {
                throw new InvalidArgumentException('whereJsonSearch expects a column name, got [' . $attribute . '].');
            }

            $column = $this->getQuery()->getGrammar()->wrap($attribute);

            return $this->whereRaw("json_search({$column}, 'all', ?) is not null", [$searchTerm]);
        });

        /*
        | Swap a huge "WHERE ... IN (...)" for a join against a JSON_TABLE
        | derived table built from a single bound JSON array. Past a few
        | thousand ids MySQL tends to abandon the index on the IN clause and
        | fall back to a scan; driving the join from the derived rows gives an
        | eq_ref lookup per id on the indexed column, so the cost stays linear.
        | Small sets keep using whereIn, which is faster for them.
        |
        | Nothing is created on the server: no temporary table, no state left
        | on the connection, and no query runs until the builder executes, so
        | it is safe on persistent (Octane / queue worker) connections.
        |
        | Note: needs JSON_TABLE (MySQL 8.0.4+, MariaDB 10.6+) and integer keys.
        */
        Builder::macro('whereInLarge', function ($column, $ids, int $threshold = 1000) {
            /** @var Builder $this */
            $ids = collect($ids)
                ->reject(fn ($id) => is_null($id))
                ->unique()
                ->values();

            if ($ids->count() <= $threshold) {
                return $this->whereIn($column, $ids->all());
            }

            $ids = $ids->map(function ($id) {
                $int = filter_var($id, FILTER_VALIDATE_INT);

                if ($int === false) {
                    throw new InvalidArgumentException('whereInLarge only supports integer ids, got [' . var_export($id, true) . '].');
                }

                return $int;
            });

            $query = $this->getQuery();

            // Deterministic per builder, and distinct if the macro is used twice.
            $alias = 'grafite_in_ids_' . count($query->joins ?? []);
            $wrappedAlias = $query->getGrammar()->wrapTable($alias);

            if (! Str::contains($column, '.')) {
                $column = $this->qualifyColumn($column);
            }

            // Qualify the base table's columns so the join doesn't leak the
            // derived table's column into the results when no select was set.
            if (empty($query->columns)) {
                $this->select($this->getModel()->getTable() . '.*');
            }

            $query->addBinding($ids->toJson(), 'join');

            return $this->join(
                new Expression("json_table(?, '$[*]' columns (grafite_id bigint path '$')) as {$wrappedAlias}"),
                $column,
                '=',
                "{$alias}.grafite_id"
            );
        });

        /*
        | Ancestor / descendant lookups for adjacency-list trees (a
        | self-referencing parent column), resolved in a single query with a
        | recursive CTE. Accepts a model, a key, or an array/collection of either.
        |
        |   Category::whereDescendantOf($electronics)->get();
        |   Category::whereAncestorOf($phone, ordered: true)->pluck('name'); // root first
        |
        | $depth limits how many levels are walked; $ordered joins the CTE to
        | add a `tree_depth` column and sort top-down.
        |
        | Note: needs recursive CTEs (MySQL 8+, MariaDB 10.2+, Postgres, SQLite).
        */
        $treeMacros = [
            'whereDescendantOf' => [TreeQuery::DESCENDANTS, false],
            'whereDescendantOrSelfOf' => [TreeQuery::DESCENDANTS, true],
            'whereAncestorOf' => [TreeQuery::ANCESTORS, false],
            'whereAncestorOrSelfOf' => [TreeQuery::ANCESTORS, true],
        ];

        foreach ($treeMacros as $name => [$direction, $includeSelf]) {
            Builder::macro($name, function ($nodes, string $parentColumn = 'parent_id', ?int $depth = null, bool $ordered = false) use ($direction, $includeSelf) {
                /** @var Builder $this */
                return TreeQuery::apply($this, $nodes, $direction, $parentColumn, $depth, $includeSelf, $ordered);
            });
        }

        Builder::macro('deferredPaginate', function ($perPage = null, $columns = ['*'], $pageName = 'page', $page = null) {
            $model = $this->newModelInstance();
            $key = $model->getKeyName();
            $table = $model->getTable();

            $paginator = $this->clone()
                // We don't need them for this query, they'll remain
                // on the query that actually gets the records.
                ->setEagerLoads([])
                // Only select the primary key, we'll get the full
                // records in a second query below.
                ->paginate($perPage, ["$table.$key"], $pageName, $page);

            // Add our values in directly using "raw," instead of adding new bindings.
            // This is basically the `whereIntegerInRaw` that Laravel uses in some
            // places, but we're not guaranteed the primary keys are integers, so
            // we can't use that. We're sure that these values are safe because
            // they came directly from the database in the first place.
            $this->query->wheres[] = [
                'type'   => 'InRaw',
                'column' => "$table.$key",
                // Get the key values from the records on the *current* page, without mutating them.
                'values'  => $paginator->getCollection()->map->getRawOriginal($key)->toArray(),
                'boolean' => 'and'
            ];

            // simplePaginate increments by one to see if there's another page. We'll
            // decrement to counteract that since it's unnecessary in our situation.
            $page = $this->simplePaginate($paginator->perPage() - 1, $columns, null, 1);

            // Create a new paginator so that we can put our full records in,
            // not the ones that we modified to select only the primary key.
            return new LengthAwarePaginator(
                $page->items(),
                $paginator->total(),
                $paginator->perPage(),
                $paginator->currentPage(),
                $paginator->getOptions()
            );
        });

        Relation::macro('deferredPaginate', function ($perPage = null, $columns = ['*'], $pageName = 'page', $page = null) {
            if ($this instanceof HasManyThrough || $this instanceof BelongsToMany) {
                $this->query->addSelect($this->shouldSelect($columns));
            }

            return tap($this->query->deferredPaginate($perPage, $columns, $pageName, $page), function ($paginator) {
                if ($this instanceof BelongsToMany) {
                    $this->hydratePivotRelation($paginator->items());
                }
            });
        });
    }

    /**
     * Register the service provider.
     */
    public function register()
    {
        /*
        |--------------------------------------------------------------------------
        | Register the Commands
        |--------------------------------------------------------------------------
        */
        $this->commands([
            DatabaseBackup::class,
            DatabaseBackupPurge::class,
            DatabaseRestore::class,
            DatabaseCreate::class,
            DatabaseDrop::class,
            DatabaseDownload::class,
            DatabaseUpload::class,
            DatabaseSize::class,
            TableStart::class,
            TableEmpty::class,
            TableOptimize::class,
        ]);
    }
}
