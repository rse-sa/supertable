<?php

namespace RSE\SuperTable\Query;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use RSE\SuperTable\Column;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\TextFilter;
use stdClass;

/**
 * Filters, search, sort and pagination for a SuperTable. Livewire and the API both run through it,
 * so the same state always gives the same rows.
 */
class SuperTableQuery
{
    /** @var array<string, mixed> */
    protected array $filters = [];

    protected string $search = '';

    protected string $sort;

    protected string $direction;

    protected int $perPage = 10;

    protected ?int $page = null;

    protected string $pageName = 'page';

    protected bool $hasFilters = false;

    public function __construct(protected SuperTableConfig $config)
    {
        $this->sort      = $config->getOrderBy();
        $this->direction = $config->getOrderWay();
    }

    public static function for(SuperTableConfig $config): static
    {
        return new static($config);
    }

    /**
     * @param  array<string, mixed>  $filters  filter key => picked value, unknown keys are ignored
     */
    public function filters(array $filters): static
    {
        $this->filters = $filters;

        return $this;
    }

    public function search(?string $search): static
    {
        $this->search = (string) $search;

        return $this;
    }

    /**
     * Only sortable columns (or the table's default order) and asc/desc get through,
     * anything else keeps the current order.
     */
    public function sort(?string $column, ?string $direction = null): static
    {
        if ($column !== null && in_array($column, $this->sortableColumns(), true)) {
            $this->sort = $column;
        }

        if (in_array($direction, ['asc', 'desc'], true)) {
            $this->direction = $direction;
        }

        return $this;
    }

    public function perPage(int $perPage): static
    {
        $this->perPage = $perPage;

        return $this;
    }

    public function page(?int $page, string $pageName = 'page'): static
    {
        $this->page     = $page;
        $this->pageName = $pageName;

        return $this;
    }

    /** @return string[] */
    public function sortableColumns(): array
    {
        return collect($this->config->getColumns())
            ->filter(fn (Column $column) => $column->isSortable())
            ->map(fn (Column $column) => $column->getKey())
            ->push($this->config->getOrderBy())
            ->unique()
            ->values()
            ->all();
    }

    public function filterValue(TextFilter $filter): string
    {
        return (string) ($this->filters[$filter->getKey()] ?? $filter->getDefaultValue());
    }

    /**
     * The filtered and searched query, unordered and unpaginated.
     */
    public function query(): EloquentBuilder|QueryBuilder
    {
        $query = $this->config->getQuery()->clone();

        $queryBefore = $query->toSql();

        foreach ($this->config->getFilters() as $filter) {
            $query = $filter->state($this->filterValue($filter))->apply($query);
        }

        $this->hasFilters = $queryBefore != $query->toSql();

        if ($this->config->hasGlobalSearch() && $this->search !== '') {
            // filters go as a third argument, so a search can reuse them to narrow its own lookups
            $query = ($this->config->getSearchCallback())($query, $this->search, $this->filters);
        }

        return $query;
    }

    public function sorted(): EloquentBuilder|QueryBuilder
    {
        return $this->query()->reorder($this->sort, $this->direction);
    }

    public function paginate(): LengthAwarePaginator
    {
        $results = $this->sorted()->paginate($this->perPage, ['*'], $this->pageName, $this->page);

        // query builder rows come back as stdClass, the columns read them as arrays
        if ($results->isNotEmpty() && head($results->items()) instanceof stdClass) {
            $results->setCollection($results->getCollection()->map(fn (stdClass $row) => collect((array) $row)));
        }

        return $results;
    }

    /**
     * Set by query(), so read it after building the query.
     */
    public function hasFilters(): bool
    {
        return $this->hasFilters;
    }

    public function getSort(): string
    {
        return $this->sort;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /** @return array<string, mixed> */
    public function getFilters(): array
    {
        return $this->filters;
    }

    public function getSearch(): string
    {
        return $this->search;
    }
}
