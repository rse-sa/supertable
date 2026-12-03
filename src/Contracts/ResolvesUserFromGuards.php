<?php

namespace RSE\SuperTable\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * For resolvers that can read the user from a table's own guards.
 * Resolvers without it keep using resolve() for every table.
 */
interface ResolvesUserFromGuards
{
    /**
     * @param  string[]  $guards  tried in order, the first one with a user wins
     */
    public function resolveFromGuards(array $guards): ?Model;
}
