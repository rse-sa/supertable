<?php

namespace RSE\SuperTable\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use RSE\SuperTable\Column;
use RSE\SuperTable\Exports\TableExport;
use RSE\SuperTable\Models\SuperTableFilter;
use RSE\SuperTable\Query\SuperTableQuery;
use RSE\SuperTable\Support\PreferenceStores;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\TextFilter;

/**
 * The JSON for a SuperTable: rows and meta on every request, the schema only when asked.
 * The API and the Blade component (for its first page) both build it here.
 */
class SuperTablePayload
{
    protected ?SuperTableQuery $query = null;

    public function __construct(
        protected SuperTableConfig $config,
        protected TableState $state,
        protected ?Model $user,
        protected Request $request,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $withSchema = false): array
    {
        $results = $this->query()->paginate();
        $columns = $this->config->visibleColumns($this->hidden());

        return array_filter([
            'schema'       => $withSchema ? $this->schema() : null,
            'savedFilters' => $withSchema && $this->config->hasSavedFilters() ? $this->savedFilters() : null,
            'data'         => $this->rows($results, $columns),
            'meta'         => $this->meta($results),
        ], fn ($value) => $value !== null);
    }

    public function query(): SuperTableQuery
    {
        $filterKeys = array_map(fn (TextFilter $filter) => $filter->getKey(), $this->config->getFilters());

        return $this->query ??= SuperTableQuery::for($this->config)
            ->filters(array_filter(Arr::only($this->state->filters, $filterKeys), is_string(...)))
            ->search($this->state->search)
            ->sort($this->state->sort, $this->state->direction)
            ->perPage($this->perPage())
            ->page($this->state->page);
    }

    /**
     * The asked size when it's an allowed option, else the stored one, else the default.
     */
    public function perPage(): int
    {
        $options = static::perPageOptions();

        if (in_array($this->state->perPage, $options, true)) {
            return $this->state->perPage;
        }

        $stored = PreferenceStores::perPage($this->request)
            ->get($this->config->preferenceKey('perpage'), static::defaultPerPage(), $this->user);

        return in_array($stored, $options, true) ? $stored : static::defaultPerPage();
    }

    /**
     * The hidden columns the client sent, else the stored choice. Only toggleable columns can hide.
     *
     * @return string[]
     */
    public function hidden(): array
    {
        if ($this->state->hidden !== null) {
            return array_values(array_intersect($this->state->hidden, $this->config->toggleableColumns()->keys()->all()));
        }

        return $this->config->hiddenColumns(
            PreferenceStores::columns($this->request)->get($this->config->preferenceKey('columns'), $this->user)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        return [
            'name'           => $this->config->tableName,
            'title'          => $this->config->getTitle(),
            'icon'           => $this->config->getIcon(),
            'columns'        => array_map(fn (Column $column) => $column->toArray(), array_values($this->config->getColumns())),
            'filters'        => array_map(fn (TextFilter $filter) => $filter->toArray(), array_values($this->config->getFilters())),
            'exports'        => static::exports($this->config->getExports()),
            'features'       => [
                'search'         => $this->config->hasGlobalSearch(),
                'savedFilters'   => $this->config->hasSavedFilters(),
                'columnsControl' => $this->config->hasColumnsControl(),
                'headerBar'      => ! $this->config->withoutHeaderBar(),
            ],
            'defaultSort'      => $this->config->getOrderBy(),
            'defaultDirection' => $this->config->getOrderWay(),
            'searchDebounce'   => $this->config->getSearchDebounce(),
            'filtersPerRow'    => $this->config->getFiltersPerRow(),
            'perPageOptions'   => static::perPageOptions(),
            'urlPrefix'        => $this->config->getUrlPrefix(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function savedFilters(): array
    {
        if (! $this->user) {
            return [];
        }

        return SuperTableFilter::query()
            ->where('userable_type', $this->user->getMorphClass())
            ->where('userable_id', $this->user->getKey())
            ->where('key', $this->config->tableName)
            ->latest()
            ->get()
            ->map(fn (SuperTableFilter $filter) => static::savedFilter($filter))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function savedFilter(SuperTableFilter $filter): array
    {
        return [
            'id'      => $filter->id,
            'name'    => $filter->name,
            'filters' => (object) ($filter->metadata['filters'] ?? []),
            'search'  => $filter->metadata['searchText'] ?? '',
        ];
    }

    /**
     * @param  Column[]  $columns
     * @return array<int, array<string, mixed>>
     */
    protected function rows(LengthAwarePaginator $results, array $columns): array
    {
        return $results->getCollection()
            ->map(fn (Model|Collection $row) => [
                'id'    => $row instanceof Model ? $row->getKey() : $row->get('id'),
                'cells' => collect($columns)->mapWithKeys(fn (Column $column) => [$column->getKey() => $column->toCell($row)])->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function meta(LengthAwarePaginator $results): array
    {
        return array_filter([
            'page'       => $results->currentPage(),
            'perPage'    => $results->perPage(),
            'total'      => $results->total(),
            'lastPage'   => $results->lastPage(),
            'sort'       => $this->query()->getSort(),
            'direction'  => $this->query()->getDirection(),
            'hasFilters' => $this->query()->hasFilters(),
            'hidden'     => $this->config->hasColumnsControl() ? $this->hidden() : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, TableExport>  $exports
     * @return array<int, array<string, string|null>>
     */
    public static function exports(array $exports): array
    {
        return array_values(array_map(fn (TableExport $export) => [
            'key'   => $export->getKey(),
            'label' => $export->getLabel(),
            'icon'  => $export->getIcon(),
        ], $exports));
    }

    /** @return int[] */
    public static function perPageOptions(): array
    {
        return array_map('intval', config('supertable.per_page_options', [5, 10, 25, 50, 100]));
    }

    public static function defaultPerPage(): int
    {
        return (int) config('supertable.default_per_page', 10);
    }
}
