<?php

namespace RSE\SuperTable\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use LogicException;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SimpleTableRepo;
use RSE\SuperTable\Support\ParameterToken;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;

trait ResolvesTables
{
    /**
     * The route only matches the tables it lists, so a name here is always one the app exposed.
     */
    protected function table(Request $request): SuperTableConfig|SimpleTableConfig
    {
        $name   = (string) $request->route('table');
        $super  = SuperTableRepo::find($name);
        $simple = SimpleTableRepo::find($name);

        if ($super && $simple) {
            throw new LogicException("Both a SuperTable and a SimpleTable are registered as [{$name}], rename one to serve it over the API.");
        }

        return $super ?? $simple ?? abort(404);
    }

    protected function superTable(Request $request): SuperTableConfig
    {
        $config = $this->table($request);

        abort_unless($config instanceof SuperTableConfig, 404);

        return $config;
    }

    /**
     * The route group's name, signed parameter tokens are only valid inside it.
     */
    protected function routeGroup(Request $request): string
    {
        return (string) $request->route('supertable_route');
    }

    /**
     * The declared parameters, from the signed token the Blade component made, or from the
     * table's own resolver (route values for mobile). All declared keys must be there.
     *
     * @return array<string, mixed>
     */
    protected function parameters(SimpleTableConfig $config, Request $request, ?Model $user): array
    {
        $keys = $config->getParameterKeys();

        if ($keys === []) {
            return [];
        }

        $token = $request->query('p');

        $parameters = is_string($token) && $token !== ''
            ? ParameterToken::decode($token, $config->tableName, $this->routeGroup($request), $user)
            : $config->resolveParameters($request);

        $parameters = array_filter(Arr::only($parameters ?? [], $keys), fn ($value) => $value !== null);

        abort_unless(count($parameters) === count($keys), 403, 'Missing or invalid table parameters.');

        return $parameters;
    }
}
