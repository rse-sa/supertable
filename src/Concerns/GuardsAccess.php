<?php

namespace RSE\SuperTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RSE\SuperTable\Contracts\CurrentUserResolver;
use RSE\SuperTable\Contracts\ResolvesUserFromGuards;

/**
 * Which guards a table reads its user from, and who may see it over the API.
 */
trait GuardsAccess
{
    /** @var string[] empty means the default guard */
    public array $guards = [];

    public ?Closure $authorizeCallback = null;

    /**
     * The first guard with a user wins, e.g. ->guard(['admin', 'sanctum']) for the web panel and mobile.
     */
    public function guard(string|array $guards): self
    {
        $this->guards = (array) $guards;

        return $this;
    }

    /**
     * Receives the user and the request, returns whether the user may see the table.
     * Required for tables served by the API.
     */
    public function authorize(Closure $callback): self
    {
        $this->authorizeCallback = $callback;

        return $this;
    }

    /** @return string[] */
    public function getGuards(): array
    {
        return $this->guards;
    }

    public function hasAuthorization(): bool
    {
        return $this->authorizeCallback !== null;
    }

    public function allows(?Model $user, Request $request): bool
    {
        return $this->hasAuthorization() && (bool) ($this->authorizeCallback)($user, $request);
    }

    public function resolveUser(): ?Model
    {
        $resolver = app(CurrentUserResolver::class);

        if ($this->guards !== [] && $resolver instanceof ResolvesUserFromGuards) {
            return $resolver->resolveFromGuards($this->guards);
        }

        return $resolver->resolve();
    }
}
