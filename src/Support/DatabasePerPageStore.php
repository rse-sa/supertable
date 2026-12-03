<?php

namespace RSE\SuperTable\Support;

use Illuminate\Database\Eloquent\Model;
use RSE\SuperTable\Contracts\PerPageStore;
use RSE\SuperTable\Models\SuperTablePreference;

/**
 * For requests without a session (API tokens). Guests get the default and nothing is stored.
 */
class DatabasePerPageStore implements PerPageStore
{
    public function get(string $key, int $default, ?Model $user): int
    {
        return $user ? (int) (SuperTablePreference::read($key, $user) ?? $default) : $default;
    }

    public function put(string $key, int $value, ?Model $user): void
    {
        if ($user) {
            SuperTablePreference::write($key, $value, $user);
        }
    }
}
