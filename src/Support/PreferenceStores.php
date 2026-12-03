<?php

namespace RSE\SuperTable\Support;

use Illuminate\Http\Request;
use RSE\SuperTable\Contracts\ColumnVisibilityStore;
use RSE\SuperTable\Contracts\PerPageStore;

/**
 * Token requests have no session, so the default session stores give way to the database ones.
 * Stores an app bound itself are always kept.
 */
class PreferenceStores
{
    public static function perPage(Request $request): PerPageStore
    {
        $store = app(PerPageStore::class);

        return $store instanceof SessionPerPageStore && ! $request->hasSession()
            ? app(DatabasePerPageStore::class)
            : $store;
    }

    public static function columns(Request $request): ColumnVisibilityStore
    {
        $store = app(ColumnVisibilityStore::class);

        return $store instanceof SessionColumnVisibilityStore && ! $request->hasSession()
            ? app(DatabaseColumnVisibilityStore::class)
            : $store;
    }
}
