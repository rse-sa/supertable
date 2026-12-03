<?php

namespace RSE\SuperTable\Routing;

use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use LogicException;
use RSE\SuperTable\Http\Controllers\PreferenceController;
use RSE\SuperTable\Http\Controllers\SavedFilterController;
use RSE\SuperTable\Http\Controllers\TableController;

/**
 * Registers the API routes for a group of tables (Route::superTables) or a single one (Route::superTable).
 * Like Route::resource, the routes are added when this object goes out of scope.
 */
class PendingTableRoutes
{
    /** @var string[] */
    protected array $tables = [];

    /** @var string[] */
    protected array $middleware = [];

    protected ?string $name = null;

    protected bool $registered = false;

    public function __construct(
        protected Router $router,
        protected string $uri,
        array|string $middleware = [],
        protected ?string $table = null,
    ) {
        $this->middleware = (array) $middleware;
    }

    /**
     * The tables this group serves. Any other name gets a 404.
     *
     * @param  string|string[]  $tables
     */
    public function only(array|string $tables): static
    {
        $this->tables = (array) $tables;

        return $this;
    }

    /**
     * @param  string|string[]  $middleware
     */
    public function middleware(array|string $middleware): static
    {
        $this->middleware = [...$this->middleware, ...(array) $middleware];

        return $this;
    }

    /**
     * The route name prefix, e.g. 'admin.tables' gives admin.tables.index. Defaults to the uri with dots.
     */
    public function name(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function register(): void
    {
        $this->registered = true;

        $tables = $this->table !== null ? [$this->table] : $this->tables;

        if ($tables === []) {
            throw new LogicException("List the tables served under [{$this->uri}] with ->only([...]).");
        }

        $name = $this->name ?? $this->defaultName();
        $base = $this->table !== null ? '' : '{table}/';

        $this->router->group(['prefix' => $this->uri, 'middleware' => $this->middleware, 'as' => $name . '.'], function (Router $router) use ($base, $tables) {
            $routes = [
                $router->get(rtrim($base, '/'), [TableController::class, 'index'])->name('index'),
                $router->get($base . 'export/{export}', [TableController::class, 'export'])->name('export'),
                $router->get($base . 'filters', [SavedFilterController::class, 'index'])->name('filters.index'),
                $router->post($base . 'filters', [SavedFilterController::class, 'store'])->name('filters.store'),
                $router->delete($base . 'filters/{filter}', [SavedFilterController::class, 'destroy'])->name('filters.destroy'),
                $router->put($base . 'preferences', [PreferenceController::class, 'update'])->name('preferences'),
            ];

            // the full name, with any outer group names, is what the Blade component signs tokens for
            $groupName = Str::beforeLast($routes[0]->getName(), '.index');

            foreach ($routes as $route) {
                $route->defaults('supertable_route', $groupName);

                $this->table !== null
                    ? $route->defaults('table', $this->table)
                    : $route->where('table', implode('|', array_map(fn ($table) => preg_quote($table, '#'), $tables)));
            }
        });
    }

    protected function defaultName(): string
    {
        return collect(explode('/', trim($this->uri, '/')))
            ->reject(fn ($segment) => $segment === '' || str_starts_with($segment, '{'))
            ->implode('.');
    }

    public function __destruct()
    {
        if (! $this->registered) {
            $this->register();
        }
    }
}
