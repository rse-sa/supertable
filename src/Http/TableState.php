<?php

namespace RSE\SuperTable\Http;

use Illuminate\Http\Request;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SuperTableConfig;

/**
 * What the client asked for: filters, search, sort, page, page size and hidden columns.
 * Nothing here is trusted yet, the query and the payload check every value.
 */
class TableState
{
    protected const RESERVED = ['q', 'sort', 'direction', 'page'];

    /**
     * @param  array<string, string|string[]>  $filters  lists only reach a SimpleTable
     * @param  string[]|null  $hidden  null means use the stored choice
     */
    public function __construct(
        public array $filters = [],
        public string $search = '',
        public ?string $sort = null,
        public ?string $direction = null,
        public ?int $page = null,
        public ?int $perPage = null,
        public ?array $hidden = null,
    ) {}

    /**
     * API query: ?filters[status]=paid&q=..&sort=..&direction=..&page=..&per_page=..&hidden=a,b
     */
    public static function fromRequest(Request $request): static
    {
        // ?hidden= means none hidden; ConvertEmptyStringsToNull turns its value into null, so check the key
        $hidden = $request->query->has('hidden') ? (string) $request->query('hidden') : null;

        return new static(
            filters: static::scalars((array) $request->query('filters', [])),
            search: static::string($request->query('q')) ?? '',
            sort: static::string($request->query('sort')),
            direction: static::string($request->query('direction')),
            page: static::positive($request->query('page')),
            perPage: static::positive($request->query('per_page')),
            hidden: is_string($hidden) ? array_values(array_filter(explode(',', $hidden))) : null,
        );
    }

    /**
     * A page URL with the table's prefixed keys (?orders_status=paid&orders_q=..), the same keys
     * the Livewire tables and the Alpine UI keep in the address bar.
     */
    public static function fromPageRequest(Request $request, SuperTableConfig|SimpleTableConfig $config): static
    {
        $value = fn (string $name) => static::string($request->query($config->urlKey($name)));

        // only a SimpleTable takes lists, a SuperTable filter holds one value
        $filter = fn (string $name) => $config instanceof SimpleTableConfig
            ? static::filterValue($request->query($config->urlKey($name)))
            : $value($name);

        return new static(
            filters: collect(static::filterNames($request, $config))
                ->mapWithKeys(fn ($name) => [$name => $filter($name)])
                ->filter(fn ($filter) => $filter !== null && $filter !== '' && $filter !== [])
                ->all(),
            search: $value('q') ?? '',
            sort: $value('sort'),
            direction: $value('direction'),
            page: static::positive($request->query($config->urlKey('page'))),
        );
    }

    /**
     * A SuperTable knows its filters. A SimpleTable takes every key under its prefix,
     * and with an empty prefix none, or every param on the page would become a filter.
     *
     * @return string[]
     */
    protected static function filterNames(Request $request, SuperTableConfig|SimpleTableConfig $config): array
    {
        if ($config instanceof SuperTableConfig) {
            return array_map(fn ($filter) => $filter->getKey(), $config->getFilters());
        }

        $prefix = $config->getUrlPrefix();

        if ($prefix === '') {
            return [];
        }

        return collect(array_keys($request->query()))
            ->filter(fn ($key) => str_starts_with($key, $prefix . '_'))
            ->map(fn ($key) => substr($key, strlen($prefix) + 1))
            ->reject(fn ($name) => in_array($name, static::RESERVED, true))
            ->values()
            ->all();
    }

    /**
     * An empty value stays: it clears a filter that has a default, like in the Livewire table.
     *
     * @return array<string, string|string[]>
     */
    protected static function scalars(array $values): array
    {
        return collect($values)
            ->filter(fn ($value, $key) => is_string($key))
            ->map(fn ($value) => $value === null ? '' : static::filterValue($value))
            ->reject(fn ($value) => $value === null)
            ->all();
    }

    /**
     * A plain value, or a list of them for a multi select (?status[]=a&status[]=b).
     *
     * @return string|string[]|null
     */
    protected static function filterValue(mixed $value): string|array|null
    {
        if (! is_array($value)) {
            return static::string($value);
        }

        return array_is_list($value) && collect($value)->every(fn ($item) => is_scalar($item))
            ? array_map(strval(...), $value)
            : null;
    }

    protected static function string(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    protected static function positive(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
