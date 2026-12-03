<?php

namespace RSE\SuperTable\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use RSE\SuperTable\Http\SuperTablePayload;
use RSE\SuperTable\Http\TableState;
use RSE\SuperTable\Support\TableGate;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\View\Components\Concerns\BuildsTableUrls;

/**
 * <x-supertable::table name="orders" route="admin.tables" />
 *
 * The first page comes inside the HTML, so the table shows with no request and no skeleton.
 * Later changes go through the JSON API under the given route group.
 */
class Table extends Component
{
    use BuildsTableUrls;

    /**
     * @param  array<string, mixed>  $routeParameters
     */
    public function __construct(
        public string $name,
        public string $route,
        public array $routeParameters = [],
    ) {}

    public function render(): View
    {
        $config  = SuperTableRepo::getConfigInstance($this->name);
        $request = request();
        $user    = TableGate::check($config, $request);
        $state   = TableState::fromPageRequest($request, $config);

        return view('supertable::components.table', [
            'config' => [
                'payload'  => (new SuperTablePayload($config, $state, $user, $request))->toArray(withSchema: true),
                'state'    => ['filters' => $state->filters, 'search' => $state->search],
                'urls'     => $this->urls($this->route, $this->name, $this->routeParameters),
                'messages' => $this->messages(),
            ],
        ]);
    }
}
