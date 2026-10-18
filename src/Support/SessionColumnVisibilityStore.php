<?php

namespace RSE\SuperTable\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;
use RSE\SuperTable\Contracts\ColumnVisibilityStore;

class SessionColumnVisibilityStore implements ColumnVisibilityStore
{
    public function get(string $key, ?Model $user): array
    {
        return (array) Session::get($this->sessionKey($key), []);
    }

    public function put(string $key, array $choices, ?Model $user): void
    {
        Session::put($this->sessionKey($key), $choices);
    }

    protected function sessionKey(string $key): string
    {
        return 'supertable.columns.' . $key;
    }
}
