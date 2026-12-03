<?php

use RSE\SuperTable\Support\AuthCurrentUserResolver;
use RSE\SuperTable\Support\SessionColumnVisibilityStore;
use RSE\SuperTable\Support\SessionPerPageStore;

return [

    /*
    |--------------------------------------------------------------------------
    | Current User Resolver
    |--------------------------------------------------------------------------
    |
    | Resolves the "current user" for saved-filter ownership and per-page
    | preference persistence. Defaults to the framework's default guard.
    | Apps using a custom auth helper (multi-guard setups, etc.) should
    | bind their own RSE\SuperTable\Contracts\CurrentUserResolver here.
    |
    */

    'user_resolver' => AuthCurrentUserResolver::class,

    /*
    |--------------------------------------------------------------------------
    | Per-Page Store
    |--------------------------------------------------------------------------
    |
    | Persists the user's chosen page size per table. Defaults to the
    | session. Apps that already have a settings/preferences system should
    | bind their own RSE\SuperTable\Contracts\PerPageStore here.
    |
    */

    'per_page_store' => SessionPerPageStore::class,

    /*
    |--------------------------------------------------------------------------
    | Column Visibility Store
    |--------------------------------------------------------------------------
    |
    | Persists each user's shown/hidden columns for tables that enable the
    | columns control (SuperTableConfig::withColumnsControl()). Defaults to
    | the session. Bind your own RSE\SuperTable\Contracts\ColumnVisibilityStore
    | to keep the choices in a settings table instead.
    |
    */

    'column_visibility_store' => SessionColumnVisibilityStore::class,

    /*
    |--------------------------------------------------------------------------
    | Page sizes (API and Alpine UI)
    |--------------------------------------------------------------------------
    |
    | The page sizes a client may ask for. Anything else falls back to the
    | default, so nobody can pull a whole table in one request.
    |
    */

    'per_page_options' => [5, 10, 25, 50, 100],

    'default_per_page' => 10,

];
