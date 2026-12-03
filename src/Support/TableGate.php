<?php

namespace RSE\SuperTable\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SuperTableConfig;

/**
 * Who may read a table over the API or in the Alpine UI: a user on one of its guards,
 * passing its authorize() callback. A table without authorize() is never served.
 */
class TableGate
{
    /**
     * @throws AuthenticationException no user on the table's guards (401)
     * @throws AuthorizationException authorize() said no (403)
     */
    public static function check(SuperTableConfig|SimpleTableConfig $config, Request $request): Model
    {
        if (! $config->hasAuthorization()) {
            throw new LogicException("Table [{$config->tableName}] has no authorize() callback, so it can't be served over the API.");
        }

        $user = $config->resolveUser() ?? throw new AuthenticationException(guards: $config->getGuards());

        if (! $config->allows($user, $request)) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
