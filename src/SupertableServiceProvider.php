<?php

namespace RSE\SuperTable;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use RSE\SuperTable\Routing\PendingTableRoutes;
use Livewire\Livewire;
use RSE\SuperTable\Contracts\ColumnVisibilityStore;
use RSE\SuperTable\Contracts\CurrentUserResolver;
use RSE\SuperTable\Contracts\PerPageStore;
use RSE\SuperTable\Livewire\SimpleTableComponent;
use RSE\SuperTable\Livewire\SuperTableComponent;
use RSE\SuperTable\Support\SessionColumnVisibilityStore;
use RSE\SuperTable\Support\TableRegistry;

class SupertableServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/supertable.php', 'supertable');

        $this->app->singleton(TableRegistry::class);

        $this->app->bind(CurrentUserResolver::class, config('supertable.user_resolver'));
        $this->app->bind(PerPageStore::class, config('supertable.per_page_store'));
        $this->app->bind(ColumnVisibilityStore::class, config('supertable.column_visibility_store', SessionColumnVisibilityStore::class));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'supertable');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'supertable');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // Livewire is optional (composer "suggest"); the API mode and <x-supertable::*> need none
        if (class_exists(Livewire::class) && $this->app->bound('livewire')) {
            Livewire::component('super-table', SuperTableComponent::class);
            Livewire::component('simple-table', SimpleTableComponent::class);
        }

        // <x-supertable::table> and <x-supertable::simple-table>
        Blade::componentNamespace('RSE\\SuperTable\\View\\Components', 'supertable');

        Router::macro('superTables', function (string $prefix, array|string $middleware = []) {
            /** @var Router $this */
            return new PendingTableRoutes($this, $prefix, $middleware);
        });

        Router::macro('superTable', function (string $uri, string $table, array|string $middleware = []) {
            /** @var Router $this */
            return new PendingTableRoutes($this, $uri, $middleware, $table);
        });

        $this->publishes([
            __DIR__ . '/../resources/js' => resource_path('js/vendor/supertable'),
        ], 'supertable-js');

        $this->publishes([
            __DIR__ . '/../config/supertable.php' => config_path('supertable.php'),
        ], 'supertable-config');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/supertable'),
        ], 'supertable-views');
    }
}
