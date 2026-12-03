<?php

namespace RSE\SuperTable\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use RSE\SuperTable\SimpleTableConfig;

/**
 * Builds a SimpleTable's rows from its query closure. Livewire and the API both run through it.
 */
class SimpleTableQuery
{
    /** @var array<string, mixed> */
    protected array $parameters = [];

    /** @var array<string, mixed> */
    protected array $filters = [];

    protected ?string $search = null;

    protected int $perPage = 10;

    protected ?int $page = null;

    public function __construct(protected SimpleTableConfig $config) {}

    public static function for(SimpleTableConfig $config): static
    {
        return new static($config);
    }

    /**
     * Server-side values, e.g. the customer the table belongs to. They always win over filters.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function parameters(array $parameters): static
    {
        $this->parameters = $parameters;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filters(array $filters): static
    {
        $this->filters = $filters;

        return $this;
    }

    public function search(?string $search): static
    {
        $this->search = $search;

        return $this;
    }

    public function perPage(int $perPage): static
    {
        $this->perPage = $perPage;

        return $this;
    }

    public function page(?int $page): static
    {
        $this->page = $page;

        return $this;
    }

    /**
     * What the query closure receives. A client can't send a declared parameter key as a filter.
     *
     * @return array<string, mixed>
     */
    public function queryParameters(): array
    {
        return array_merge(
            $this->getFilters(),
            $this->parameters,
            $this->search !== null ? ['q' => $this->search] : [],
        );
    }

    /**
     * The filters the query applies, without the declared parameter keys a client tried to send.
     *
     * @return array<string, mixed>
     */
    public function getFilters(): array
    {
        return array_diff_key($this->filters, array_flip($this->config->getParameterKeys()));
    }

    public function query(): Builder|Relation
    {
        return $this->config->getQuery($this->queryParameters());
    }

    public function sorted(): Builder|Relation
    {
        return $this->query()->reorder($this->config->getOrderBy(), $this->config->getOrderWay());
    }

    public function paginate(): LengthAwarePaginator
    {
        return $this->sorted()->paginate($this->perPage, ['*'], $this->config->pageName, $this->page);
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }
}
