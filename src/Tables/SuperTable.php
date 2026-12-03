<?php

namespace RSE\SuperTable\Tables;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RSE\SuperTable\SuperTableConfig;

/**
 * A SuperTable in its own class. Register it with SuperTableRepo::register('orders', OrdersTable::class);
 * it's built only when a request needs it.
 */
abstract class SuperTable
{
    abstract public function config(): SuperTableConfig;

    abstract public function authorize(?Model $user, Request $request): bool;

    /**
     * Tried in order, the first one with a user wins. Empty means the default guard.
     *
     * @return string|string[]
     */
    public function guards(): string|array
    {
        return [];
    }

    public function toConfig(): SuperTableConfig
    {
        $config = $this->config()->authorize($this->authorize(...));

        return $this->guards() === [] ? $config : $config->guard($this->guards());
    }
}
