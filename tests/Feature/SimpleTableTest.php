<?php

use Illuminate\Http\Request;
use RSE\SuperTable\Exports\TableExport;
use RSE\SuperTable\Livewire\SimpleTableComponent;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SimpleTableRepo;
use RSE\SuperTable\Tests\Post;

it('resolves the query through the parameters closure and paginates it', function () {
    $config = SimpleTableConfig::make()
        ->setTitle('Simple posts')
        ->setViewName('some-app-supplied-view')
        ->setQuery(fn (array $parameters) => Post::query()->where('active', $parameters['active'] ?? true))
        ->setOrderBy('id')
        ->setOrderWay('asc');

    SimpleTableRepo::register('simple-posts', $config);

    collect(range(1, 3))->each(fn ($i) => Post::create(['title' => "Post {$i}", 'active' => true]));
    Post::create(['title' => 'Inactive post', 'active' => false]);

    $component = new SimpleTableComponent;
    $component->mount('simple-posts', ['active' => true]);

    $results = $component->results();

    expect($results->total())->toBe(3);
    expect($results->pluck('title'))->not->toContain('Inactive post');
    expect($component->getConfig()->getViewName())->toBe('some-app-supplied-view');
});

it('respects the parameters passed at mount time', function () {
    $config = SimpleTableConfig::make()
        ->setViewName('unused')
        ->setQuery(fn (array $parameters) => Post::query()->where('active', $parameters['active'] ?? true));

    SimpleTableRepo::register('simple-posts-inactive', $config);

    Post::create(['title' => 'Active post', 'active' => true]);
    Post::create(['title' => 'Inactive post', 'active' => false]);

    $component = new SimpleTableComponent;
    $component->mount('simple-posts-inactive', ['active' => false]);

    expect($component->results()->pluck('title'))->toContain('Inactive post');
});

it('round-trips filters and search through its own url key', function () {
    $config = fn () => SimpleTableConfig::make()
        ->setViewName('unused')
        ->setQuery(fn (array $parameters) => Post::query()
            ->when(isset($parameters['active']), fn ($query) => $query->where('active', $parameters['active']))
            ->when($parameters['q'] ?? null, fn ($query, $q) => $query->where('title', 'like', "%{$q}%")));

    SimpleTableRepo::register('simple-a', $config());
    SimpleTableRepo::register('simple-b', $config()->setUrlPrefix('b'));
    SimpleTableRepo::register('simple-bare', $config()->setUrlPrefix(''));

    Post::create(['title' => 'Active post', 'active' => true]);
    Post::create(['title' => 'Inactive post', 'active' => false]);
    Post::create(['title' => 'Other inactive', 'active' => false]);

    app()->instance('request', Request::create('/', 'GET', [
        'simple_a_active' => '0',
        'simple_a_empty'  => '',
        'simple_a_q'      => 'Other',
        'b_active'        => '1',
        'type'            => 'blog',
    ]));

    $a = new SimpleTableComponent;
    $a->mount('simple-a', [], ['active' => '1', 'type' => 'news']);

    $b = new SimpleTableComponent;
    $b->mount('simple-b');

    // empty prefix reads only the names it was given, not every param on the page
    $bare = new SimpleTableComponent;
    $bare->mount('simple-bare', [], ['type' => 'news']);

    expect($a->filters)->toBe(['active' => '0', 'type' => 'news']);
    expect($a->search)->toBe('Other');
    expect($b->filters)->toBe(['active' => '1']);
    expect($b->search)->toBeNull();
    expect($bare->filters)->toBe(['type' => 'blog']);

    expect($a->results()->pluck('title')->all())->toBe(['Other inactive']);

    $a->applyFilter('simple-a', 'active', '');
    expect($a->filters)->toBe(['type' => 'news']);

    $b->clearFilters('simple-b');
    expect($b->filters)->toBe([]);
});

it('throws when a table name was never registered', function () {
    (new SimpleTableComponent)->mount('never-registered', []);
})->throws(Exception::class, 'Config Not found for simpleTable : never-registered');

it('runs a registered export handler against the unpaginated query', function () {
    $received = null;

    $config = SimpleTableConfig::make()
        ->setViewName('unused')
        ->setQuery(fn (array $parameters) => Post::query())
        ->setExports([
            TableExport::make('csv')->handler(function ($query) use (&$received) {
                $received = $query->count();

                return 'exported';
            }),
        ]);

    SimpleTableRepo::register('simple-posts-exportable', $config);

    Post::create(['title' => 'A', 'active' => true]);
    Post::create(['title' => 'B', 'active' => true]);

    $component = new SimpleTableComponent;
    $component->mount('simple-posts-exportable', []);

    expect($component->export('csv'))->toBe('exported');
    expect($received)->toBe(2);
});
