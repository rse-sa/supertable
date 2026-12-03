<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use RSE\SuperTable\Column;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SimpleTableRepo;
use RSE\SuperTable\Support\ParameterToken;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\Tests\Post;
use RSE\SuperTable\Tests\User;
use RSE\SuperTable\TextFilter;

class BladePostResource extends JsonResource
{
    public function toArray($request): array
    {
        return ['id' => $this->id, 'title' => $this->title];
    }
}

/**
 * Pulls the config object the component hands to Alpine out of the rendered html.
 */
function alpineConfig(string $html, string $component): array
{
    preg_match('/x-data="' . $component . '\((.*?)\)"/s', $html, $match);

    preg_match("/JSON\.parse\('(.*)'\)/s", html_entity_decode($match[1]), $json);

    return json_decode(json_decode('"' . $json[1] . '"'), true);
}

beforeEach(function () {
    $this->actingAs(User::create(['name' => 'Tester']));

    Post::create(['title' => 'Alpha', 'active' => true]);
    Post::create(['title' => 'Beta', 'active' => false]);
});

it('puts the schema and the first page in the html', function () {
    SuperTableRepo::register('posts', SuperTableConfig::make()
        ->setTitle('Posts')
        ->setQuery(fn () => Post::query())
        ->setColumns([Column::make('title')->label('Title')])
        ->setFilters([TextFilter::make('title')])
        ->authorize(fn () => true));

    Route::superTables('admin/tables')->only(['posts'])->name('admin.tables');
    app('router')->getRoutes()->refreshNameLookups();

    // the page url carries the table's prefixed filter, like the Livewire table reads it
    app()->instance('request', Request::create('/orders', 'GET', ['posts_title' => 'Alp']));

    $html   = Blade::render('<x-supertable::table name="posts" route="admin.tables" />');
    $config = alpineConfig($html, 'superTable');

    expect($config['payload']['schema']['title'])->toBe('Posts');
    expect($config['payload']['data'])->toBe([['id' => 1, 'cells' => ['title' => 'Alpha']]]);
    expect($config['state'])->toBe(['filters' => ['title' => 'Alp'], 'search' => '']);
    expect($config['urls']['index'])->toEndWith('/admin/tables/posts');
    expect($config['urls']['export'])->toEndWith('/admin/tables/posts/export/__EXPORT__');
    expect($config['messages']['no_results'])->toBe('No results found.');
});

it('checks authorize before it puts any rows in the page', function () {
    SuperTableRepo::register('posts', SuperTableConfig::make()
        ->setQuery(fn () => Post::query())
        ->authorize(fn () => false));

    Route::superTables('admin/tables')->only(['posts'])->name('admin.tables');

    Blade::render('<x-supertable::table name="posts" route="admin.tables" />');
})->throws(AuthorizationException::class);

it('signs the simple table parameters into a token for its route group', function () {
    SimpleTableRepo::register('simple-posts', SimpleTableConfig::make()
        ->setQuery(fn (array $parameters) => Post::query()->where('active', $parameters['active']))
        ->parameters(['active'])
        ->resource(BladePostResource::class)
        ->authorize(fn () => true));

    Route::superTables('admin/tables')->only(['simple-posts'])->name('admin.tables');
    app('router')->getRoutes()->refreshNameLookups();

    $html = Blade::render(<<<'BLADE'
        <x-supertable::simple-table name="simple-posts" route="admin.tables" :parameters="['active' => false]">
            <x-slot:row><td x-text="row.title"></td></x-slot:row>
        </x-supertable::simple-table>
        BLADE);

    $config = alpineConfig($html, 'simpleTable');

    expect($config['payload']['data'])->toBe([['id' => 2, 'title' => 'Beta']]);
    expect(ParameterToken::decode($config['token'], 'simple-posts', 'admin.tables', auth()->user()))->toBe(['active' => false]);
    expect($html)->toContain('<td x-text="row.title"></td>');
});

it('refuses parameters the simple table did not declare', function () {
    SimpleTableRepo::register('simple-posts', SimpleTableConfig::make()
        ->setQuery(fn (array $parameters) => Post::query())
        ->resource(BladePostResource::class)
        ->authorize(fn () => true));

    Route::superTables('admin/tables')->only(['simple-posts'])->name('admin.tables');

    Blade::render(<<<'BLADE'
        <x-supertable::simple-table name="simple-posts" route="admin.tables" :parameters="['active' => false]">
            <x-slot:row><td></td></x-slot:row>
        </x-supertable::simple-table>
        BLADE);
})->throws(Illuminate\View\ViewException::class, 'Declare the parameters [active]');

it('reads a multi select filter from the page url and renders the filters slot', function () {
    SimpleTableRepo::register('simple-posts', SimpleTableConfig::make()
        ->setQuery(fn (array $parameters) => Post::query()
            ->when($parameters['title'] ?? null, fn ($query, $titles) => $query->whereIn('title', $titles)))
        ->resource(BladePostResource::class)
        ->authorize(fn () => true));

    Route::superTables('admin/tables')->only(['simple-posts'])->name('admin.tables');
    app('router')->getRoutes()->refreshNameLookups();

    app()->instance('request', Request::create('/posts', 'GET', ['simple_posts_title' => ['Beta']]));

    $html = Blade::render(<<<'BLADE'
        <x-supertable::simple-table name="simple-posts" route="admin.tables">
            <x-slot:filters class="bg-slate-50"><div id="my-bar"></div></x-slot:filters>
            <x-slot:row><td x-text="row.title"></td></x-slot:row>
        </x-supertable::simple-table>
        BLADE);

    $config = alpineConfig($html, 'simpleTable');

    expect($config['state']['filters'])->toBe(['title' => ['Beta']]);
    expect($config['payload']['data'])->toBe([['id' => 2, 'title' => 'Beta']]);
    expect($html)->toContain('x-on:twc:filters-change="filterBarChanged($event)"')
        ->toContain('<div id="my-bar"></div>')
        ->toContain('bg-slate-50');
});
