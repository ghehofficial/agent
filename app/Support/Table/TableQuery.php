<?php

namespace App\Support\Table;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The part of a data table's state every table shares — search, sort and
 * page size — read from the query string and normalised, so a hand-typed
 * `?sort=password` or `?per_page=100000` is ignored rather than obeyed.
 *
 * The React `DataTable` writes these same keys; the page's own filters ride
 * alongside them in the query string and are each controller's business.
 */
final class TableQuery
{
    public const PER_PAGE = [10, 25, 50, 100];

    /**
     * @param  array<string, string|Closure(Builder<*>, bool): mixed>  $sorts
     * @param  'asc'|'desc'  $direction
     */
    private function __construct(
        public readonly string $search,
        public readonly ?string $sort,
        public readonly string $direction,
        public readonly int $perPage,
        private readonly array $sorts,
        private readonly ?string $defaultSort,
        public readonly string $prefix = '',
    ) {}

    /**
     * @param  array<string, string|Closure(Builder<*>, bool): mixed>  $sorts  sort key => column, or a closure given ($query, $descending)
     */
    public static function from(
        Request $request,
        array $sorts,
        ?string $defaultSort = null,
        string $defaultDirection = 'asc',
        int $defaultPerPage = 25,
        string $prefix = '',
    ): self {
        $sort = $request->query($prefix.'sort');
        $sort = is_string($sort) && array_key_exists($sort, $sorts) ? $sort : null;

        $direction = $request->query($prefix.'direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query($prefix.'per_page');

        return new self(
            search: $request->string($prefix.'search')->trim()->limit(200, '')->value(),
            sort: $sort,
            direction: ($sort === null ? $defaultDirection : $direction) === 'desc' ? 'desc' : 'asc',
            perPage: in_array($perPage, self::PER_PAGE, true) ? $perPage : $defaultPerPage,
            sorts: $sorts,
            defaultSort: $defaultSort,
            prefix: $prefix,
        );
    }

    /** Query-string key for this table's page number. */
    public function pageName(): string
    {
        return $this->prefix.'page';
    }

    /**
     * Paginates the query with this table's page name.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(Builder $query): LengthAwarePaginator
    {
        return $this->order($query)->paginate($this->perPage, pageName: $this->pageName())->withQueryString();
    }

    /**
     * Searches, sorts and pages an in-memory list. Sort values name array keys.
     *
     * @param  Collection<int, covariant array<string, mixed>>  $rows
     * @param  list<string>  $searchable
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateCollection(Collection $rows, array $searchable): LengthAwarePaginator
    {
        $needle = mb_strtolower($this->search);

        if ($needle !== '') {
            $rows = $rows->filter(fn (array $row) => collect($searchable)
                ->contains(fn (string $field) => str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)));
        }

        $key = $this->sort ?? $this->defaultSort;
        $field = $key !== null ? ($this->sorts[$key] ?? null) : null;

        if (is_string($field)) {
            $rows = $rows->sortBy(fn (array $row) => $row[$field] ?? null, SORT_NATURAL | SORT_FLAG_CASE, $this->direction === 'desc');
        }

        $page = LengthAwarePaginator::resolveCurrentPage($this->pageName());

        return new LengthAwarePaginator(
            $rows->values()->forPage($page, $this->perPage)->values(),
            $rows->count(),
            $this->perPage,
            $page,
            ['path' => request()->url(), 'pageName' => $this->pageName(), 'query' => request()->query()],
        );
    }

    /**
     * Order the query by the requested sort, else the default one. A final
     * order on the key keeps pages stable when the sorted values tie.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function order(Builder $query): Builder
    {
        $key = $this->sort ?? $this->defaultSort;

        if ($key !== null && isset($this->sorts[$key])) {
            $sort = $this->sorts[$key];

            $sort instanceof Closure ? $sort($query, $this->direction === 'desc') : $query->orderBy($sort, $this->direction);
        }

        return $query->orderBy($query->getModel()->getQualifiedKeyName(), $this->direction);
    }

    /**
     * What the page hands back to the table, so the controls show what the
     * query actually did.
     *
     * @return array{search: string, sort: ?string, direction: string, per_page: int}
     */
    public function toArray(): array
    {
        return [
            'search' => $this->search,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'per_page' => $this->perPage,
        ];
    }
}
