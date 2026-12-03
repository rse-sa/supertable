<?php

namespace RSE\SuperTable\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;
use RSE\SuperTable\Http\SimpleTablePayload;
use RSE\SuperTable\Http\TableState;
use RSE\SuperTable\SimpleTableRepo;
use RSE\SuperTable\Support\ParameterToken;
use RSE\SuperTable\Support\TableGate;
use RSE\SuperTable\View\Components\Concerns\BuildsTableUrls;

/**
 * <x-supertable::simple-table name="customer-orders" route="admin.tables" :parameters="['customer_id' => $customer->id]">
 *     <x-slot:head><th>#</th><th>Title</th></x-slot:head>
 *     <x-slot:row><td x-text="row.id"></td><td x-text="row.title"></td></x-slot:row>
 * </x-supertable::simple-table>
 *
 * The row slot is an Alpine template, `row` is one item from the table's JsonResource.
 */
class SimpleTable extends Component
{
    use BuildsTableUrls;

    /**
     * @param  array<string, mixed>  $parameters  server-side values, only the keys the table declares
     * @param  array<string, mixed>  $routeParameters
     * @param  bool  $list  draw the rows as a list of elements (cards...) instead of table rows
     */
    public function __construct(
        public string $name,
        public string $route,
        public array $parameters = [],
        public array $routeParameters = [],
        public bool $list = false,
    ) {}

    public function render(): View
    {
        $config  = SimpleTableRepo::getConfigInstance($this->name);
        $request = request();
        $user    = TableGate::check($config, $request);
        $state   = TableState::fromPageRequest($request, $config);

        // undeclared parameters would reach the API as plain filters, a client could change them
        $undeclared = array_diff(array_keys($this->parameters), $config->getParameterKeys());
        $missing    = array_diff($config->getParameterKeys(), array_keys($this->parameters));

        if ($undeclared !== []) {
            throw new InvalidArgumentException('Declare the parameters [' . implode(', ', $undeclared) . "] with ->parameters([...]) on the [{$this->name}] table.");
        }

        if ($missing !== []) {
            throw new InvalidArgumentException("The [{$this->name}] table needs the parameters [" . implode(', ', $missing) . '].');
        }

        return view('supertable::components.simple-table', [
            'config' => [
                'payload'  => (new SimpleTablePayload($config, $state, $this->parameters, $request))->toArray(withSchema: true),
                'state'    => ['filters' => $state->filters, 'search' => $state->search],
                'urls'     => $this->urls($this->route, $this->name, $this->routeParameters),
                'messages' => $this->messages(),
                'token'    => $config->getParameterKeys() === []
                    ? null
                    : ParameterToken::encode($this->name, $this->route, $user, $this->parameters),
            ],
        ]);
    }
}
