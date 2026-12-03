<?php

namespace RSE\SuperTable\View\Components\Concerns;

use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * The API urls for a table under a route group named by Route::superTables() or Route::superTable().
 */
trait BuildsTableUrls
{
    /**
     * @param  array<string, mixed>  $routeParameters  values for other route parameters, e.g. ['customer' => 5]
     * @return array<string, string>
     */
    protected function urls(string $route, string $table, array $routeParameters = []): array
    {
        $index = Route::getRoutes()->getByName("{$route}.index")
            ?? throw new InvalidArgumentException("No SuperTable routes are named [{$route}]. Register them with Route::superTables(...)->name('{$route}').");

        $parameters = in_array('table', $index->parameterNames(), true)
            ? [...$routeParameters, 'table' => $table]
            : $routeParameters;

        return [
            'index'       => route("{$route}.index", $parameters),
            'export'      => route("{$route}.export", [...$parameters, 'export' => '__EXPORT__']),
            'filters'     => route("{$route}.filters.store", $parameters),
            'filter'      => route("{$route}.filters.destroy", [...$parameters, 'filter' => '__FILTER__']),
            'preferences' => route("{$route}.preferences", $parameters),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return (array) trans('supertable::messages');
    }
}
