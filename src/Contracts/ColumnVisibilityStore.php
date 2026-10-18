<?php

namespace RSE\SuperTable\Contracts;

use Illuminate\Database\Eloquent\Model;

interface ColumnVisibilityStore
{
    /**
     * The user's own column choices for a table, as column key => visible.
     *
     * @return array<string, bool>
     */
    public function get(string $key, ?Model $user): array;

    /**
     * @param  array<string, bool>  $choices
     */
    public function put(string $key, array $choices, ?Model $user): void;
}
