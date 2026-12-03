<?php

/** @noinspection PhpUnused */

namespace RSE\SuperTable;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use RSE\SuperTable\Concerns\GuardsAccess;
use RSE\SuperTable\Concerns\HasUrlPrefix;
use RSE\SuperTable\Exports\TableExport;

class SimpleTableConfig
{
    use GuardsAccess;
    use HasUrlPrefix;

    public ?string $viewName = null;

    public ?string $title = null;

    public ?string $icon = null;

    public ?Closure $query = null;

    public string $orderBy = 'id';

    public string $orderWay = 'desc';

    public string $pageName = 'page';

    /** @var array<string, TableExport> */
    public array $exports = [];

    /** @var string[] keys the server sets, a client can never send them */
    public array $parameterKeys = [];

    /** @var class-string<JsonResource>|null */
    public ?string $resource = null;

    public ?Closure $parametersResolver = null;

    public static function make(): self
    {
        return new self;
    }

    /**
     * Declare the server-side parameter keys, e.g. ['customer_id']. Over the API they only come
     * from a signed token, and filters with the same keys are dropped.
     *
     * @param  string[]  $keys
     */
    public function parameters(array $keys): self
    {
        $this->parameterKeys = array_values($keys);

        return $this;
    }

    /**
     * Take the declared parameters from the request when no signed token comes with it,
     * e.g. fn (Request $request) => ['customer_id' => $request->route('customer')].
     * Check those values in authorize(), a client can put any id in the URL.
     */
    public function resolveParametersUsing(?Closure $callback): self
    {
        $this->parametersResolver = $callback;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveParameters(Request $request): ?array
    {
        return $this->parametersResolver ? ($this->parametersResolver)($request) : null;
    }

    /**
     * The JsonResource that turns each row into JSON for the API and the Alpine UI.
     *
     * @param  class-string<JsonResource>  $resource
     */
    public function resource(string $resource): self
    {
        $this->resource = $resource;

        return $this;
    }

    /** @return string[] */
    public function getParameterKeys(): array
    {
        return $this->parameterKeys;
    }

    /** @return class-string<JsonResource>|null */
    public function getResource(): ?string
    {
        return $this->resource;
    }

    public function setViewName(string|View $viewName): self
    {
        if ($viewName instanceof View) {
            $viewName = $viewName->name();
        }

        $this->viewName = $viewName;

        return $this;
    }

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function setIcon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function setQuery(Closure $query): self
    {
        $this->query = $query;

        return $this;
    }

    public function setOrderBy(string $orderBy): self
    {
        $this->orderBy = $orderBy;

        return $this;
    }

    public function setOrderWay(string $orderWay): self
    {
        $this->orderWay = $orderWay;

        return $this;
    }

    public function setPageName(string $pageName): self
    {
        $this->pageName = $pageName;

        return $this;
    }

    public function addExport(TableExport $export): self
    {
        $this->exports[$export->getKey()] = $export;

        return $this;
    }

    public function setExports(array $exports): self
    {
        foreach ($exports as $export) {
            $this->addExport($export);
        }

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getQuery(array $parameters): Builder|Relation|null
    {
        return ($this->query)($parameters);
    }

    public function getOrderBy(): string
    {
        return $this->orderBy;
    }

    public function getOrderWay(): string
    {
        return $this->orderWay;
    }

    public function getViewName(): string
    {
        return $this->viewName;
    }

    /** @return array<string, TableExport> */
    public function getExports(): array
    {
        return $this->exports;
    }

    public function getExport(string $key): ?TableExport
    {
        return $this->exports[$key] ?? null;
    }

    public function hasExports(): bool
    {
        return $this->exports !== [];
    }
}
