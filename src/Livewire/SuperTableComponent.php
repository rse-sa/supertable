<?php

namespace RSE\SuperTable\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RSE\SuperTable\Column;
use RSE\SuperTable\Contracts\ColumnVisibilityStore;
use RSE\SuperTable\Contracts\PerPageStore;
use RSE\SuperTable\Livewire\Concerns\SyncsFiltersWithUrl;
use RSE\SuperTable\Models\SuperTableFilter;
use RSE\SuperTable\Query\SuperTableQuery;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\TextFilter;

class SuperTableComponent extends Component
{
    use SyncsFiltersWithUrl;
    use WithPagination;

    #[Url]
    public string $orderBy = 'id';

    #[Url]
    public string $orderWay = 'desc';

    #[Url(except: 10)]
    public int $perPage = 10;

    protected bool $collapsible = false;

    public string $searchText = '';

    #[Locked]
    public bool $mounted = false;

    #[Locked]
    public bool $hasFilters = false;

    public array $filters = [];

    #[Locked]
    public string $tableName;

    public bool $showSaveFilterModal = false;

    public string $filterName = '';

    public ?int $selectedFilterId = null;

    /** @var string[] keys of the columns the user doesn't see (columns control only) */
    public array $hiddenColumns = [];

    protected $listeners = ['searchTextUpdated'];

    public function mount(string $tableName): void
    {
        $this->tableName = $tableName;

        if (request()->has('q')) {
            $this->searchText = request()->query('q') ?? '';
        }

        $this->searchText = $this->urlValue('q') ?? $this->searchText;

        $config = $this->getConfig();

        // same rules as the api: config default first, then whatever valid parts the url carries
        $query = SuperTableQuery::for($config)->sort(request('orderBy'), request('orderWay'));

        $this->orderBy  = $query->getSort();
        $this->orderWay = $query->getDirection();

        $this->perPage = app(PerPageStore::class)->get(
            $this->getPerpageKey(),
            10,
            $this->getConfig()->resolveUser()
        );

        foreach ($this->filters() as $filter) {
            $this->filters[$filter->getKey()] = $this->urlValue($filter->getKey()) ?? $filter->getDefaultValue();
        }

        $this->filters = $this->compactFilters($this->filters);

        $this->hiddenColumns = $this->resolveHiddenColumns();
    }

    public function getConfig(): SuperTableConfig
    {
        /** @noinspection PhpUnhandledExceptionInspection */
        return SuperTableRepo::getConfigInstance($this->tableName);
    }

    public function columns(): array
    {
        return $this->getConfig()->getColumns() ?? [];
    }

    public function filters(): array
    {
        return $this->getConfig()->getFilters() ?? [];
    }

    /**
     * @return array|Column[]
     */
    public function visibleColumns(): array
    {
        return $this->getConfig()->visibleColumns($this->hiddenColumns);
    }

    /**
     * Columns the user can show or hide, keyed by column key.
     */
    public function toggleableColumns(): SupportCollection
    {
        return $this->getConfig()->toggleableColumns();
    }

    public function toggleColumn(string $key): void
    {
        abort_unless($this->toggleableColumns()->has($key), 404);

        $visible = in_array($key, $this->hiddenColumns);

        $this->hiddenColumns = $visible
            ? array_values(array_diff($this->hiddenColumns, [$key]))
            : [...$this->hiddenColumns, $key];

        $store = app(ColumnVisibilityStore::class);
        $user  = $this->getConfig()->resolveUser();

        $store->put($this->getColumnsKey(), [...$store->get($this->getColumnsKey(), $user), $key => $visible], $user);
    }

    /**
     * Stored choices are the user's own (key => visible), the column defaults fill the rest.
     */
    protected function resolveHiddenColumns(): array
    {
        return $this->getConfig()->hiddenColumns(app(ColumnVisibilityStore::class)->get(
            $this->getColumnsKey(),
            $this->getConfig()->resolveUser()
        ));
    }

    public function sortBy(string $column, string $direction): void
    {
        $sortableColumns = SuperTableQuery::for($this->getConfig())->sortableColumns();

        if (! in_array($direction, ['desc', 'asc'], true) || ! in_array($column, $sortableColumns, true)) {
            return;
        }

        $this->orderBy  = $column;
        $this->orderWay = $direction;
    }

    /**
     * Drop the values equal to the filter default, so the URL only carries what the user picked.
     */
    /**
     * Every configured filter goes in, so a filter back on its default drops out of the URL.
     */
    protected function urlState(): array
    {
        $values = [];

        foreach ($this->filters() as $filter) {
            $values[$filter->getKey()] = $this->filters[$filter->getKey()] ?? '';
        }

        return [...$values, 'q' => $this->searchText];
    }

    public function compactFilters(array $values): array
    {
        foreach ($this->filters() as $filter) {
            $key = $filter->getKey();

            if (array_key_exists($key, $values) && (string) $values[$key] === $filter->getDefaultValue()) {
                unset($values[$key]);
            }
        }

        return $values;
    }

    public function filterValue(TextFilter $filter): ?string
    {
        return $this->filters[$filter->getKey()] ?? $filter->getDefaultValue();
    }

    public function resetFilters(): void
    {
        $this->filters = [];

        $this->searchText       = '';
        $this->selectedFilterId = null;

        $this->syncUrl($this->urlState());

        $this->dispatch('input-reset');
    }

    public function getTitle(): string
    {
        return $this->getConfig()->getTitle();
    }

    public function getIcon(): ?string
    {
        return $this->getConfig()->getIcon();
    }

    public function query(): EloquentBuilder|QueryBuilder
    {
        return $this->getConfig()->getQuery();
    }

    protected function tableQuery(): SuperTableQuery
    {
        return SuperTableQuery::for($this->getConfig())
            ->filters($this->filters)
            ->search($this->searchText)
            ->sort($this->orderBy, $this->orderWay)
            ->perPage($this->perPage);
    }

    protected function prepareQuery(): EloquentBuilder|QueryBuilder
    {
        $tableQuery = $this->tableQuery();

        $query = $tableQuery->query();

        $this->hasFilters = $tableQuery->hasFilters();

        return $query;
    }

    public function results(): Collection|LengthAwarePaginator
    {
        $tableQuery = $this->tableQuery();

        $results = $tableQuery->paginate();

        $this->hasFilters = $tableQuery->hasFilters();

        return $results;
    }

    public function searchTextUpdated($query): void
    {
        $this->searchText = $query;

        $this->syncUrl($this->urlState());
    }

    public function export(string $exportKey): mixed
    {
        $export = $this->getConfig()->getExport($exportKey);

        abort_unless($export, 404);

        $query = $this->tableQuery()->sorted();

        return $export->run($query, [
            'tableName' => $this->tableName,
            'filters'   => $this->filters,
            'search'    => $this->searchText,
        ]);
    }

    protected function getPerpageKey(): string
    {
        return $this->getConfig()->preferenceKey('perpage');
    }

    protected function getColumnsKey(): string
    {
        return $this->getConfig()->preferenceKey('columns');
    }

    public function updatingPerPage(string $value): void
    {
        if (! is_numeric($value)) {
            $value         = 10;
            $this->perPage = 10;
        }

        app(PerPageStore::class)->put(
            $this->getPerpageKey(),
            (int) $value,
            $this->getConfig()->resolveUser()
        );
    }

    public function updatedFilters(): void
    {
        $this->filters = $this->compactFilters($this->filters);

        if ($this->selectedFilterId !== null) {
            $this->selectedFilterId = null;
        }

        $this->syncUrl($this->urlState());

        $this->resetPage();
    }

    public function updatedSearchText(): void
    {
        if ($this->selectedFilterId !== null) {
            $this->selectedFilterId = null;
        }

        $this->syncUrl($this->urlState());

        $this->resetPage();
    }

    /*
     * ---------------------
     * Saved filters
     * ---------------------
     */

    public function getSavedFilters(): SupportCollection
    {
        if (! $this->getConfig()->hasSavedFilters()) {
            return collect();
        }

        $user = $this->getConfig()->resolveUser();

        if (! $user) {
            return collect();
        }

        return SuperTableFilter::query()
            ->where('userable_type', $user->getMorphClass())
            ->where('userable_id', $user->getKey())
            ->where('key', $this->tableName)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function openSaveFilterModal(): void
    {
        $this->showSaveFilterModal = true;
        $this->filterName          = '';

        $this->dispatch('modal_custom_open', ['saveFilterModal']);
    }

    public function closeSaveFilterModal(): void
    {
        $this->showSaveFilterModal = false;
        $this->filterName          = '';

        $this->dispatch('modal_custom_close', ['saveFilterModal']);
    }

    public function saveCustomFilter(): void
    {
        $this->validate([
            'filterName' => 'required|string|max:255',
        ], [
            'filterName.required' => __('supertable::messages.filter_name_required'),
            'filterName.max'      => __('supertable::messages.filter_name_max'),
        ]);

        $user = $this->getConfig()->resolveUser();

        if (! $user) {
            $this->closeSaveFilterModal();

            return;
        }

        SuperTableFilter::create([
            'userable_type' => $user->getMorphClass(),
            'userable_id'   => $user->getKey(),
            'key'           => $this->tableName,
            'name'          => $this->filterName,
            'metadata'      => [
                'filters'    => $this->filters,
                'searchText' => $this->searchText,
            ],
        ]);

        $this->closeSaveFilterModal();
    }

    public function loadCustomFilter(int $filterId): void
    {
        $filter = $this->findOwnedFilter($filterId);

        if (! $filter) {
            $this->dispatch('toast', [
                'type'    => 'error',
                'message' => __('supertable::messages.filter_not_found'),
            ]);

            return;
        }

        $metadata = $filter->metadata;

        $this->filters          = $this->compactFilters($metadata['filters'] ?? []);
        $this->searchText       = $metadata['searchText'] ?? '';
        $this->selectedFilterId = $filterId;

        $this->syncUrl($this->urlState());

        $this->dispatch('input-reset');

        $this->dispatch('toast', [
            'type'    => 'success',
            'message' => __('supertable::messages.filter_loaded'),
        ]);
    }

    public function deleteCustomFilter(int $filterId): void
    {
        $filter = $this->findOwnedFilter($filterId);

        if (! $filter) {
            $this->dispatch('toast', [
                'type'    => 'error',
                'message' => __('supertable::messages.filter_not_found'),
            ]);

            return;
        }

        $filter->delete();

        if ($this->selectedFilterId === $filterId) {
            $this->selectedFilterId = null;
        }

        $this->dispatch('toast', [
            'type'    => 'success',
            'message' => __('supertable::messages.filter_deleted'),
        ]);
    }

    public function clearSelectedFilter(): void
    {
        $this->selectedFilterId = null;
        $this->resetFilters();
    }

    protected function findOwnedFilter(int $filterId): ?SuperTableFilter
    {
        $user = $this->getConfig()->resolveUser();

        if (! $user) {
            return null;
        }

        return SuperTableFilter::query()
            ->where('id', $filterId)
            ->where('userable_type', $user->getMorphClass())
            ->where('userable_id', $user->getKey())
            ->where('key', $this->tableName)
            ->first();
    }

    public function render(): View
    {
        $render = view('supertable::livewire.super-table', [
            'results'      => $this->results(),
            'savedFilters' => $this->getSavedFilters(),
        ]);

        $this->mounted = true;

        return $render;
    }
}
