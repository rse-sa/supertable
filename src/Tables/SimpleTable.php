<?php

namespace RSE\SuperTable\Tables;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RSE\SuperTable\SimpleTableConfig;

/**
 * A SimpleTable in its own class. Register it with SimpleTableRepo::register('customer-orders', CustomerOrdersTable::class);
 * it's built only when a request needs it.
 */
abstract class SimpleTable
{
    abstract public function config(): SimpleTableConfig;

    /**
     * Check route values here too: a client can put any id in the URL.
     */
    abstract public function authorize(?Model $user, Request $request): bool;

    /**
     * @return string|string[]
     */
    public function guards(): string|array
    {
        return [];
    }

    /**
     * The declared parameters taken from the route, e.g. ['customer_id' => $request->route('customer')]
     * for a customers/{customer}/orders route. Null means they come from the signed token only.
     *
     * @return array<string, mixed>|null
     */
    public function parameters(Request $request): ?array
    {
        return null;
    }

    public function toConfig(): SimpleTableConfig
    {
        $config = $this->config()
            ->authorize($this->authorize(...))
            ->resolveParametersUsing($this->parameters(...));

        return $this->guards() === [] ? $config : $config->guard($this->guards());
    }
}
