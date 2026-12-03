<?php

namespace RSE\SuperTable\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Carries a SimpleTable's server-side parameters through the browser. It's encrypted, and only
 * opens for the same table, route group and user it was made for.
 */
class ParameterToken
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function encode(string $table, string $route, ?Model $user, array $parameters): string
    {
        return Crypt::encryptString(json_encode([
            't' => $table,
            'r' => $route,
            'u' => static::owner($user),
            'p' => $parameters,
        ]));
    }

    /**
     * @return array<string, mixed>|null null when the token is broken or made for something else
     */
    public static function decode(string $token, string $table, string $route, ?Model $user): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        $valid = is_array($payload)
            && ($payload['t'] ?? null) === $table
            && ($payload['r'] ?? null) === $route
            && ($payload['u'] ?? null) === static::owner($user)
            && is_array($payload['p'] ?? null);

        return $valid ? $payload['p'] : null;
    }

    protected static function owner(?Model $user): ?string
    {
        return $user ? $user->getMorphClass() . ':' . $user->getKey() : null;
    }
}
