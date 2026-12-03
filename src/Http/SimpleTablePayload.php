<?php

namespace RSE\SuperTable\Http;

use Illuminate\Http\Request;
use LogicException;
use RSE\SuperTable\Query\SimpleTableQuery;
use RSE\SuperTable\SimpleTableConfig;

/**
 * The JSON for a SimpleTable. Each row comes from the table's JsonResource.
 */
class SimpleTablePayload
{
    /**
     * @param  array<string, mixed>  $parameters  already checked: from a signed token or the route
     */
    public function __construct(
        protected SimpleTableConfig $config,
        protected TableState $state,
        protected array $parameters,
        protected Request $request,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $withSchema = false): array
    {
        $resource = $this->config->getResource()
            ?? throw new LogicException("SimpleTable [{$this->config->tableName}] needs ->resource(SomeResource::class) to be served as JSON.");

        $results = $this->query()->paginate();

        return array_filter([
            'schema' => $withSchema ? $this->schema() : null,
            'data'   => $resource::collection($results->getCollection())->resolve($this->request),
            'meta'   => [
                'page'     => $results->currentPage(),
                'perPage'  => $results->perPage(),
                'total'    => $results->total(),
                'lastPage' => $results->lastPage(),
            ],
        ], fn ($value) => $value !== null);
    }

    public function query(): SimpleTableQuery
    {
        $perPage = in_array($this->state->perPage, SuperTablePayload::perPageOptions(), true)
            ? $this->state->perPage
            : SuperTablePayload::defaultPerPage();

        return SimpleTableQuery::for($this->config)
            ->parameters($this->parameters)
            ->filters(array_filter($this->state->filters, fn ($value) => $value !== '' && $value !== []))
            ->search($this->state->search !== '' ? $this->state->search : null)
            ->perPage($perPage)
            ->page($this->state->page);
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
            'exports'        => SuperTablePayload::exports($this->config->getExports()),
            'perPageOptions' => SuperTablePayload::perPageOptions(),
            'urlPrefix'      => $this->config->getUrlPrefix(),
        ];
    }
}
