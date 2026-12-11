# SuperTable By RSE.SA

> Livewire-backed data-table abstraction for Laravel — a fluent config builder plus two ready-made
> Livewire components: a rich, filterable/sortable **SuperTable**, and a lightweight **SimpleTable**
> for when you just need pagination around a query and your own row markup.

---

## Requirements

| Dependency | Version        |
|------------|----------------|
| PHP        | ^8.2           |
| Laravel    | ^11.0 \| ^12.0 |
| Livewire   | ^3.0 \| ^4.0, optional |

Livewire is only needed for `<livewire:super-table>` and `<livewire:simple-table>`. The JSON API and the Alpine `<x-supertable::*>` components work without it.

The package's own Blade views hardcode the `x-twc::` component namespace (card, table, form
elements, modal). Your app needs to make that namespace resolve — either by requiring
`rse-sa/tw-components` directly, or by registering your own `Blade::anonymousComponentPath($path, 'twc')` /
`loadViewsFrom($path, 'twc')` pointing at equivalent components.

## Installation

Add a path repository if the package doesn't live in your global Composer path-repo config, then require it:

```json
"repositories": [
    { "type": "path", "url": "packages/supertable", "options": { "symlink": true } }
]
```

```bash
composer require rse-sa/supertable:dev-master
```

Publish the config if you want to override the defaults:

```bash
php artisan vendor:publish --tag=supertable-config
```

## SuperTable

Register a table once (typically from a service provider boot method or a controller's static
`registerTables()` method called from there):

```php
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\Column;
use RSE\SuperTable\AnchorColumn;
use RSE\SuperTable\TextFilter;
use RSE\SuperTable\SelectFilter;

SuperTableRepo::register('contracts', SuperTableConfig::make()
    ->setTitle(__('Contracts'))
    ->setQuery(fn () => Document::query()->where('type', 'contract'))
    ->setSearchCallback(fn ($query, $search) => $query->where('title', 'like', "%{$search}%"))
    ->setOrderBy('created_at')
    ->setOrderWay('desc')
    ->setColumns([
        Column::make('title')->label(__('Title'))->sortable(),
        Column::make('status')->label(__('Status')),
        AnchorColumn::make('link')->link(fn ($document) => route('contracts.show', $document)),
    ])
    ->setFilters([
        TextFilter::make('title')->label(__('Title')),
        SelectFilter::make('status')->label(__('Status'))->options(fn () => Status::options()),
    ])
);
```

Then render it anywhere:

```blade
<livewire:super-table table-name="contracts" />
```

Filters and search live in the URL, prefixed with the table name (`-` becomes `_`), so Back keeps them and a link can open the table pre-filtered: `/logs?system_logs_status=error&system_logs_q=timeout`. SimpleTable does the same. Change the prefix with `->setUrlPrefix('logs')`, or pass `''` for bare keys. Build links with `route('logs', $config->urlParams(['status' => 'error']))`.

### Saved filters

Off by default. Turn it on per table:

```php
SuperTableConfig::make()->withSavedFilters();
```

This activates a saved-filters strip (backed by the package's own `super_table_filters` table,
migrated automatically) and a save/load/delete UI, scoped to the user resolved by your bound
`CurrentUserResolver`.

### Columns control

Off by default: every column shows and there is no menu. Turn it on per table to give each user
a gear menu in the header bar with a checkbox per column:

```php
SuperTableConfig::make()
    ->setColumns([
        Column::make('number')->label(__('Number'))->alwaysVisible(), // no checkbox, never hidden
        Column::make('name')->label(__('Name')),
        Column::make('notes')->label(__('Notes'))->hiddenByDefault(), // off until the user ticks it
        AnchorColumn::make('open')->link(fn ($row) => route('contracts.show', $row)), // always visible
    ])
    ->withColumnsControl();
```

Only the user's own choices are stored (`column key => visible`), so a column marked
`hiddenByDefault()` later still starts hidden for users who never touched it. `hiddenByDefault()`
is ignored while the control is off. Choices go to the bound `ColumnVisibilityStore` (session by
default, see "Swappable seams"). Exports always include every column.

### Search

The search callback also receives the active filter values as a third argument, handy when a
search has to look up related rows first:

```php
->setSearchCallback(fn ($query, string $search, array $filters) => $query->where('title', 'like', "{$search}%"))
->setSearchDebounce(600) // ms after typing stops, default 250; raise it for big tables
```

## SimpleTable

For cases where you'd rather write your own row markup than describe columns declaratively:

```php
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SimpleTableRepo;

SimpleTableRepo::register('recent-logins', SimpleTableConfig::make()
    ->setTitle(__('Recent logins'))
    ->setViewName('admin.partials.recent-logins-rows')
    ->setQuery(fn (array $parameters) => LoginLog::query()->where('user_id', $parameters['userId']))
);
```

```blade
<livewire:simple-table table-name="recent-logins" :parameters="['userId' => $user->id]" />
```

Your view receives `$results` (a `LengthAwarePaginator`) and `$tableName`.

## Exporting

Both `SuperTable` and `SimpleTable` support registering one or more export options. Each one
renders as an entry in an "Export" dropdown button, and can be handled by a closure, an invokable
class, or a `Maatwebsite\Excel` export class — the type is detected automatically:

```php
use RSE\SuperTable\Exports\TableExport;

SuperTableConfig::make()
    // ...
    ->setExports([
        // A Maatwebsite\Excel export — instantiated as `new $class($query)` and streamed via Excel::download().
        TableExport::make('excel')
            ->label(__('Export Excel'))
            ->icon('fa-solid fa-file-excel')
            ->handler(ContractsExport::class),

        // A closure — return anything Livewire can turn into a download response.
        TableExport::make('csv')
            ->label(__('Export CSV'))
            ->icon('fa-solid fa-file-csv')
            ->handler(function ($query, string $filename) {
                return response()->streamDownload(function () use ($query) {
                    // write CSV rows from $query->cursor() ...
                }, $filename);
            }),

        // An invokable class — same signature rules as a closure.
        TableExport::make('pdf')
            ->label(__('Export PDF'))
            ->icon('fa-solid fa-file-pdf')
            ->handler(ContractsPdfExport::class),
    ]);
```

`->handler()` is dispatched through `app()->call()` (except for `Maatwebsite\Excel` classes, which
are constructed directly), so closures and invokable classes can type-hint any subset of these by
parameter name:

| Parameter   | Type                | Description                                                                                         |
|-------------|---------------------|-----------------------------------------------------------------------------------------------------|
| `query`     | `Builder\|Relation` | The table's query with filters, search, and ordering applied — no pagination.                       |
| `filename`  | `string`            | Generated as `{tableName}-{exportKey}-{timestamp}.xlsx`, or whatever `->filename(...)` resolves to. |
| `tableName` | `string`            | The registered table key.                                                                           |
| `filters`   | `array`             | Current filter values (`SuperTable` only).                                                          |
| `search`    | `string`            | Current global search text (`SuperTable` only).                                                     |
| `export`    | `TableExport`       | The export definition itself.                                                                       |

`->label()`, `->icon()`, and `->filename()` all accept either a plain string or a closure (also
resolved via `app()->call()`).

`maatwebsite/excel` is only required if you actually register a `Maatwebsite\Excel` export class —
the package detects it via `interface_exists()` and works fine without it for closure/invokable-only
setups.

## Swappable seams

Both components need to know "who is the current user" (saved-filter ownership, per-page
preference key) and "where to persist the chosen page size." Both default to framework-native
behavior and are overridable via `config/supertable.php`:

```php
use RSE\SuperTable\Contracts\CurrentUserResolver;

class MyUserResolver implements CurrentUserResolver
{
    public function resolve(): ?\Illuminate\Database\Eloquent\Model
    {
        return getUser(); // or auth()->guard('admin')->user(), etc.
    }
}
```

```php
// config/supertable.php
'user_resolver' => \App\Support\MyUserResolver::class,
'per_page_store' => \App\Support\MySettingsPerPageStore::class,
'column_visibility_store' => \App\Support\MySettingsColumnVisibilityStore::class,
```

Implement `RSE\SuperTable\Contracts\PerPageStore` and `RSE\SuperTable\Contracts\ColumnVisibilityStore`
the same way to plug in an existing settings/preferences system instead of the session-based defaults.

## Guards and authorization

Each table reads its user from its own guards. The first guard with a user wins. With no guard set, the default guard is used.

```php
SuperTableConfig::make()
    ->guard(['admin', 'sanctum'])          // web panel session, then mobile token
    ->authorize(fn ($user, Request $request) => $user->can('view-orders'));
```

Livewire tables use these guards for saved filters and preferences. The JSON API and the Alpine UI also require `authorize()`. A table without it is never served.

A custom `CurrentUserResolver` keeps working. Implement `RSE\SuperTable\Contracts\ResolvesUserFromGuards` on it to support per-table guards.

## JSON API

The route file decides which tables are exposed and which middleware runs. Any table a route does not list returns 404.

```php
// routes/web.php

// a whole panel; only the listed tables are served
Route::superTables('admin/tables', ['web', 'auth:admin'])
    ->only(['orders', 'users'])
    ->name('admin.tables');

// the same table in another panel, with other middleware
Route::superTables('branch/tables', ['web', 'auth:manager', 'branch.scope'])
    ->only(['orders']);

// one table on its own route, with extra middleware
Route::superTable('admin/reports/orders', 'orders')
    ->middleware('can:view-order-reports');
```

The name defaults to the uri with dots (`admin.tables`). Each group registers these routes:

| Method | Path | Purpose |
|---|---|---|
| GET | `{table}` | Rows and `meta`. Add `?schema=1` for columns, filters, exports and saved filters. |
| GET | `{table}/export/{key}` | Runs an export with the current state. |
| GET | `{table}/filters` | The user's saved filters. |
| POST | `{table}/filters` | Saves `name`, `filters`, `search`. |
| DELETE | `{table}/filters/{id}` | Deletes one of the user's saved filters. |
| PUT | `{table}/preferences` | Stores `per_page` and `hidden` columns. |

Query parameters: `filters[key]=value`, `q`, `sort`, `direction`, `page`, `per_page`, `hidden=a,b` and `p` (SimpleTable token). Sort only accepts sortable columns. `per_page` only accepts the values in `supertable.per_page_options`.

```json
{
  "data": [{ "id": 7, "cells": { "title": "Order 7", "status": { "label": "Paid", "color": "success" }, "paid": true } }],
  "meta": { "page": 1, "perPage": 10, "total": 93, "lastPage": 10, "sort": "id", "direction": "desc", "hasFilters": false }
}
```

Cells are plain values unless they need more: `badge` gives `{label, color, icon}`, `link` gives `{href}`, a `clickLink` gives `{text, href}`, and a state closure that returns `HtmlString` gives `{html}`. Mobile clients can show the text of an html cell or skip it.

Requests without a session (API tokens) store preferences in the `super_table_preferences` table. Run the package migrations after updating.

### SimpleTable over the API

A SimpleTable needs a `JsonResource` for its rows, and must declare the parameters the server sets:

```php
SimpleTableConfig::make()
    ->setQuery(fn (array $parameters) => Order::where('customer_id', $parameters['customer_id']))
    ->parameters(['customer_id'])
    ->resource(OrderResource::class)
    ->authorize(fn ($user) => $user->can('view-orders'));
```

Declared parameters only come from a signed token that the Blade component makes. The token works only for the same table, route group and user. A client that sends `filters[customer_id]` has that value dropped.

For mobile, take them from the route instead and check them in `authorize()`, since a client can put any id in the URL:

```php
->resolveParametersUsing(fn (Request $request) => ['customer_id' => $request->route('customer')])
```

## Table classes

A table can live in its own class. It is built only when a request needs it.

```php
use RSE\SuperTable\Tables\SuperTable;

class OrdersTable extends SuperTable
{
    public function config(): SuperTableConfig
    {
        return SuperTableConfig::make()->setQuery(fn () => Order::query())->setColumns([...]);
    }

    public function guards(): array
    {
        return ['admin', 'sanctum'];
    }

    public function authorize(?Model $user, Request $request): bool
    {
        return $user?->can('view-orders') ?? false;
    }
}

SuperTableRepo::register('orders', OrdersTable::class);
```

`RSE\SuperTable\Tables\SimpleTable` works the same way and adds `parameters(Request $request)` to read declared parameters from the route.

## Alpine.js UI

Import the script before `Alpine.start()`:

```js
// resources/js/app.js
import '../../vendor/rse-sa/supertable/resources/js/supertable.js'
```

Add the package files to Tailwind so it keeps their classes, for example in Tailwind 4:

```css
@source '../../vendor/rse-sa/supertable/resources/**/*.{blade.php,js}';
```

Then place a table on any page. `route` is the name of the route group that serves it:

```blade
<x-supertable::table name="orders" route="admin.tables" />

<x-supertable::simple-table name="customer-orders" route="admin.tables" :parameters="['customer_id' => $customer->id]">
    <x-slot:head><th class="px-4 py-3 text-start">#</th><th class="px-4 py-3 text-start">Total</th></x-slot:head>
    <x-slot:row><td class="px-4 py-3" x-text="row.id"></td><td class="px-4 py-3" x-text="row.total"></td></x-slot:row>
</x-supertable::simple-table>
```

- The first page comes inside the HTML, so the table shows with no extra request.
- Later responses under 200 ms keep the old rows, dimmed. Slower ones show skeleton rows with the same row count and column widths.
- A new request cancels the one still running.
- Filters, search, sort and page stay in the address bar under the table's URL prefix, the same keys the Livewire tables use.
- All animation is off when the user has `prefers-reduced-motion` set.
- Add `list` to `simple-table` to draw each row as a card or other element instead of a table row.

### Filters on a SimpleTable

Put an `<x-twc::filters.bar>` in the `filters` slot. Every change reloads the table:

```blade
<x-supertable::simple-table name="orders" route="admin.tables">
    <x-slot:filters>
        <x-twc::filters.bar>
            <x-twc::filters.select name="status[]" label="Status" :multiple="true" :options="$statuses" />
            <x-twc::filters.range name="total" label="Total" />
        </x-twc::filters.bar>
    </x-slot:filters>
    <x-slot:row>...</x-slot:row>
</x-supertable::simple-table>
```

The query closure gets the filters with the keys a plain GET form would send. `status[]` arrives as a list under `status`, and a range arrives as `total_min` and `total_max`:

```php
->setQuery(fn (array $parameters) => Order::query()
    ->when($parameters['status'] ?? null, fn ($query, $statuses) => $query->whereIn('status', $statuses))
    ->when($parameters['total_min'] ?? null, fn ($query, $min) => $query->where('total', '>=', $min)))
```

- The table owns the URL (`?orders_status[]=paid`), so leave `sync-url` off on the bar. The bar shows the filters from the URL when the page opens.
- A SimpleTable always sorts by `setOrderBy()`, so `x-twc::filters.order-by` has no effect.
- Over the API, send a list as `filters[status][]=paid&filters[status][]=sent`. SuperTable filters take one value and ignore lists.

Browser events: the UI sends `toast` (`detail: [{type, message}]`), `input-reset` and `simple-table-filters`. It listens for `simple-table-filter`, `simple-table-search` and `simple-table-clear-filters` (each with `detail.table`), plus `supertable-filter` and `supertable-search` for SuperTables. The save filter dialog is built in, so `modal_custom_open` is not used.

## Testing

```bash
cd packages/supertable
composer install
vendor/bin/pest
```
