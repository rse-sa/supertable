<?php

namespace RSE\SuperTable\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use RSE\SuperTable\Contracts\CurrentUserResolver;
use RSE\SuperTable\Contracts\ResolvesUserFromGuards;

class AuthCurrentUserResolver implements CurrentUserResolver, ResolvesUserFromGuards
{
    public function resolve(): ?Model
    {
        $user = Auth::user();

        return $user instanceof Model ? $user : null;
    }

    public function resolveFromGuards(array $guards): ?Model
    {
        foreach ($guards as $guard) {
            $user = Auth::guard($guard)->user();

            if ($user instanceof Model) {
                return $user;
            }
        }

        return null;
    }
}
