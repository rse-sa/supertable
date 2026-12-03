<?php

namespace RSE\SuperTable\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use RSE\SuperTable\Http\Controllers\Concerns\ResolvesTables;
use RSE\SuperTable\Http\SimpleTablePayload;
use RSE\SuperTable\Http\SuperTablePayload;
use RSE\SuperTable\Http\TableState;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\Support\TableGate;
use RSE\SuperTable\SuperTableConfig;

class TableController extends Controller
{
    use ResolvesTables;

    /**
     * Rows and meta. Send ?schema=1 on the first load to get the columns, filters and labels too.
     */
    public function index(Request $request): JsonResponse
    {
        $config = $this->table($request);
        $user   = TableGate::check($config, $request);

        return response()->json(
            $this->payload($config, $request, $user)->toArray($request->boolean('schema'))
        );
    }

    /**
     * Runs a registered export over every row the current state matches.
     */
    public function export(Request $request): mixed
    {
        $config = $this->table($request);
        $user   = TableGate::check($config, $request);
        $export = $config->getExport((string) $request->route('export')) ?? abort(404);
        $query  = $this->payload($config, $request, $user)->query();

        return $export->run($query->sorted(), [
            'tableName' => $config->tableName,
            'filters'   => $query->getFilters(),
            'search'    => TableState::fromRequest($request)->search,
        ]);
    }

    protected function payload(SuperTableConfig|SimpleTableConfig $config, Request $request, Model $user): SuperTablePayload|SimpleTablePayload
    {
        $state = TableState::fromRequest($request);

        return $config instanceof SuperTableConfig
            ? new SuperTablePayload($config, $state, $user, $request)
            : new SimpleTablePayload($config, $state, $this->parameters($config, $request, $user), $request);
    }
}
