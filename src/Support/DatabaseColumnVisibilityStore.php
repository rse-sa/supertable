<?php

namespace RSE\SuperTable\Support;

use Illuminate\Database\Eloquent\Model;
use RSE\SuperTable\Contracts\ColumnVisibilityStore;
use RSE\SuperTable\Models\SuperTablePreference;

/**
 * For requests without a session (API tokens). Guests get no choices and nothing is stored.
 */
class DatabaseColumnVisibilityStore implements ColumnVisibilityStore
{
    public function get(string $key, ?Model $user): array
    {
        return $user ? (array) (SuperTablePreference::read($key, $user) ?? []) : [];
    }

    public function put(string $key, array $choices, ?Model $user): void
    {
        if ($user) {
            SuperTablePreference::write($key, $choices, $user);
        }
    }
}
