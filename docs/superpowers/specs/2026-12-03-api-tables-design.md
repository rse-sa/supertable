# JSON API and Alpine UI for SuperTable and SimpleTable

Date: 2026-12-03
Status: approved, implemented. Route registration is `Route::superTables()` (a Router macro, like `Route::resource`) instead of `SuperTable::routes()`.

## Intent

The owner is moving their apps away from Livewire. They want SuperTable and SimpleTable to work over a JSON API that is small on the wire. The owner's apps use it first, and mobile apps may use it later. A Blade UI built on Alpine.js ships with the package, together with a JS file that the app imports. That UI keeps skeleton loading (improved), adds better animations, and keeps full filter support.

Several apps have more than one side: multiple admin panels, client areas, and so on. One table can appear in more than one of them, with different guards and middleware.

## Goals

- A JSON API for SuperTable and SimpleTable with small responses.
- An Alpine.js Blade UI with the same features as the Livewire UI.
- Guards set per table, with more than one guard allowed per table.
- Middleware set per route, so one table can appear on different pages with different middleware.
- Table classes as a second way to define tables, next to the current registry.
- Mobile clients can use the same API later with no API changes.

## Non-goals

- Removing Livewire. Both UIs stay live. The owner deprecates Livewire later.
- A JS framework build in the package (Vue, React). The JS file is plain and needs no build step.
- A standard API format such as JSON:API. Only the owner's own apps are clients.

## Anti-goals

These would make the work a failure even if it runs:

- A registered table becomes reachable over the API without an explicit route.
- A client can change the server-side parameters of a SimpleTable (for example `customer_id`) and read another owner's rows.
- Livewire and API results differ for the same state.
- Existing Livewire tables break, or need code changes to keep working.

## Current state

- Query logic lives inside the Livewire components: `SuperTableComponent::prepareQuery()` and `results()` (src/Livewire/SuperTableComponent.php:247-285), `SimpleTableComponent::prepareQuery()` and `results()` (src/Livewire/SimpleTableComponent.php:114-177).
- Filters render HTML (`TextFilter::render()`, `SelectFilter::render()`). Columns render HTML through `Column::render()`, `BadgeColumn` and `AnchorColumn`.
- The user comes from one global `CurrentUserResolver`, which reads `Auth::user()` on the default guard (src/Support/AuthCurrentUserResolver.php:13). It is bound once in the service provider.
- Per-page and column visibility use session stores by default, bound once in the service provider.
- Saved filters live in `super_table_filters` with a polymorphic `userable`, so different user models already work.
- SimpleTable `$parameters` are `#[Locked]` in Livewire and always win over client filters (SimpleTableComponent.php:37, 105-112).
- SuperTable sort is limited to sortable columns and `asc`/`desc` (SuperTableComponent.php:175-188).
- Loading today is a gray overlay plus `animate-pulse` on the old rows (super-table.blade.php:137).

## Approaches considered

How API routes reach tables:

- **A. Generic endpoint per route group.** One controller serves `{prefix}/{table}` for the tables a route group lists. It uses the existing registry, so existing tables need no new definition code. All configs are built at boot, as today.
- **B. Table classes.** One class per table with `config()`, `guards()` and `authorize()`. They load lazily and give a clean surface for a versioned mobile API. They need new code for each table.
- **C. A trait on the app's own controllers.** It gives the most control, but each table needs boilerplate and endpoint shapes drift apart between apps.

The owner picked **A and B together**. Table classes register into the same registry and are served by the same endpoint. C was dropped.

On Livewire, the owner picked **both live**: one shared query engine behind the Livewire components and the API. Livewire is deprecated later.

## Design

### 1. Shared query engine

- Extract the query pipeline into one plain class (working name `TableQuery`). Input: a config plus state (filters, search, sort, direction, page, per page, and for SimpleTable the parameters). Output: a paginator.
- It applies filters, global search, sort and pagination exactly as the components do today, including `hasFilters` detection and the `stdClass` to collection mapping.
- Both Livewire components call it. Their public behaviour does not change, and the existing feature tests stay green.
- The API controller calls the same class.

### 2. Table definitions

- The current registration keeps working: `SuperTableRepo::register('orders', $config)` and `SimpleTableRepo::register(...)`.
- New: `register('orders', OrdersTable::class)`. The registry stores the class name and builds it on first use in a request.
- A table class extends a package base class for SuperTable or SimpleTable and provides:
  - `config()`, which returns the config builder.
  - `guards()`, which returns guard names (optional).
  - `authorize($user, Request $request): bool`.
- The config builder gets the same options for registry tables: `->guard('admin')` or `->guard(['admin', 'sanctum'])`, and `->authorize(fn ($user, $request) => ...)`.

### 3. Guards and current user

- A table can list one or more guards. The first guard that has a user is used.
- With no guard set, the default guard is used, which matches today's behaviour.
- `CurrentUserResolver` resolves per table: it receives the table's guards and returns the user from the first one that has one. Livewire uses the same logic, so saved filters and preferences belong to the correct user model in every panel.
- Apps that bound their own resolver keep working. The new guard-aware method has a default that falls back to the old `resolve()`.

### 4. Routes, exposure and middleware

The route decides whether a table is exposed and which middleware runs. A table is reachable only where a route lists it. Otherwise the endpoint returns 404.

```php
// a whole panel, with only the listed tables exposed
Route::superTables('admin/tables', ['web', 'auth:admin'])
    ->only(['orders', 'users']);

// the same table in another panel, with other middleware
Route::superTables('branch/tables', ['web', 'auth:manager', 'branch.scope'])
    ->only(['orders']);

// one route with extra middleware for one page
Route::superTable('admin/reports/orders', 'orders')
    ->middleware('can:view-order-reports');
```

- Every route group has a name, so a Blade page points at it: `<x-supertable::table name="orders" route="branch.tables" />`.
- On each request: resolve the user from the table's guards (no user returns 401), then call `authorize($user, $request)` (false returns 403).
- An exposed table must have `authorize`. If it has none, the route refuses to serve it and throws a clear exception, so the mistake shows in development.

### 5. Endpoints

For each exposed table, under the route prefix:

| Method | Path | Purpose |
|---|---|---|
| GET | `{table}` | Rows plus `meta`. With `?schema=1`, also columns, filters and labels. |
| GET | `{table}/export/{key}` | Runs a registered export with the current state. |
| GET | `{table}/filters` | Lists the user's saved filters (SuperTable). |
| POST | `{table}/filters` | Saves the current filters and search under a name. |
| DELETE | `{table}/filters/{id}` | Deletes a saved filter the user owns. |
| PUT | `{table}/preferences` | Stores per page and hidden columns. |

Request state uses query parameters: `q`, `filters[key]=value`, `sort`, `direction`, `page`, `per_page`, `hidden=a,b` (hidden columns, SuperTable only; an empty `hidden=` means none hidden, no `hidden` means the stored choice), and `p` (signed parameters token, SimpleTable only). An empty filter value is kept, so a client can clear a filter that has a default.

Validation:
- `sort` must be a sortable column, and `direction` must be `asc` or `desc`. Invalid values fall back to the table default.
- `per_page` must be in an allowed list, with a maximum (for example 10, 25, 50, 100).
- Unknown filter keys are ignored.

### 6. Response shape

First load, or when `schema=1`:

```json
{
  "schema": {
    "title": "Orders",
    "columns": [{ "key": "status", "label": "Status", "type": "badge", "sortable": true, "width": null, "alwaysVisible": false, "hiddenByDefault": false }],
    "filters": [{ "key": "branch", "type": "select", "label": "Branch", "default": "", "options": [{ "value": "1", "label": "Riyadh" }] }],
    "exports": [{ "key": "xlsx", "label": "Excel" }],
    "features": { "search": true, "savedFilters": true, "columnsControl": true }
  },
  "data": [{ "id": 7, "cells": { "status": { "label": "Paid", "color": "success" } } }],
  "meta": { "page": 1, "perPage": 10, "total": 93, "lastPage": 10, "sort": "id", "direction": "desc", "hasFilters": true }
}
```

Later requests return only `data` and `meta`.

**Cells (SuperTable)** are typed and contain only visible columns:
- `text`: a plain string or number.
- `badge`: `{ label, color, icon }`. `color` is a name such as `success` or `danger`, never CSS classes.
- `link`: `{ href }` for `AnchorColumn` and `clickLink`.
- `boolean`: `true` or `false`.
- `html`: used when a state closure returns `HtmlString`. Only the web UI draws it. A mobile client shows its text or ignores it.

Each column class gets `toArray()` for the schema and a method that returns its cell value. Filters get `toArray()`.

**Rows (SimpleTable)** come from a Laravel `JsonResource` that the table sets with `->resource(OrderResource::class)`. The Blade page supplies an Alpine `<template>` that draws one row. Tables without a resource still work in Livewire but cannot be exposed over the API.

### 7. Signed parameters (SimpleTable)

- The table declares its server parameter keys: `->parameters(['customer_id'])`.
- The Blade component encrypts the parameter values into a token, tied to table name, route name and user ID. The page sends it as `p`.
- The API rejects a request when the table declares parameters and the token is missing or invalid.
- Declared keys are removed from client filters before the merge, so a client cannot send `customer_id` as a filter.
- For mobile, a table class can read parameters from the route (`customers/{customer}/orders`) and check them in `authorize()`.

### 8. Preference stores

- The store is chosen per request: the session stores when the request has a session, DB stores when it does not (token requests).
- A new migration adds a preferences table keyed by `userable` and table name, for per page and hidden columns.
- Apps that bound their own stores keep them.

### 9. Blade and Alpine UI

Usage:

```blade
<x-supertable::table name="orders" route="admin.tables" />
<x-supertable::simple-table name="customer-orders" route="admin.tables" :parameters="['customer_id' => $customer->id]">
    <template x-slot:row>...</template>
</x-supertable::simple-table>
```

```js
import '../../vendor/rse-sa/supertable/resources/js/supertable.js'
```

- The JS file registers `Alpine.data('superTable')` and `Alpine.data('simpleTable')`. It needs no build step in the package.
- **First load:** the Blade component puts the schema and page 1 into the HTML as JSON. The table draws at once with no request and no skeleton.
- **Later changes:** if the response arrives within about 200 ms, the old rows stay, slightly dimmed. If it takes longer, shimmer skeleton rows replace them. Skeleton rows match the current row count and the real column widths, so the table does not jump.
- A new request cancels any running one with `AbortController`.
- **Animations:** rows fade in with a short stagger (about 150 ms total). Filter chips scale in and out. The filter and columns panels slide open. The sort arrow rotates. Everything is off under `prefers-reduced-motion`.
- **Features, same as Livewire:** search with configurable debounce, text and select filters with active-filter chips and "clear all", saved filters (save, load, delete), columns control, per page, sort, pagination, exports, URL sync with the URL prefix, RTL and Arabic.
- **Host events:** the same names as browser events: `toast`, `input-reset`, `simple-table-filter`, `simple-table-search`, `simple-table-clear-filters`, `simple-table-filters`. The save filter dialog is built in, so `modal_custom_open` and `modal_custom_close` are not used.
- **URL keys:** filters, search, sort, direction and page use the table's prefix (`orders_sort`, `orders_direction`, `orders_page`). The Livewire table reads unprefixed `orderBy` and `orderWay`, so a sorted link does not carry over between the two UIs.
- **Styling:** Tailwind classes with the app's color names (`primary`, `danger`, `warning`, `success`), as today. Icons stay Font Awesome.

### 10. Phases

1. Guards and `authorize` on configs, plus the guard-aware resolver. Livewire uses them.
2. Extract `TableQuery`. Livewire components call it. All existing tests stay green.
3. API: routes, controller, endpoints, response shape, signed parameters, preference stores.
4. Blade components and the Alpine JS file.
5. Table classes with lazy loading.

## Left to the builder

- Class and method names, except the public APIs shown above.
- The exact JSON keys, as long as the shape above holds and stays small.
- The token format for signed parameters, as long as it is encrypted and tied to table, route and user.
- How the JS file is split internally.
- Test layout. Each phase adds feature tests, and Livewire tests stay green after every phase.
