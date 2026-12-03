<?php

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use RSE\SuperTable\AnchorColumn;
use RSE\SuperTable\BadgeColumn;
use RSE\SuperTable\BooleanColumn;
use RSE\SuperTable\Column;
use RSE\SuperTable\Exports\TableExport;
use RSE\SuperTable\Models\SuperTableFilter;
use RSE\SuperTable\Models\SuperTablePreference;
use RSE\SuperTable\SelectFilter;
use RSE\SuperTable\SimpleTableConfig;
use RSE\SuperTable\SimpleTableRepo;
use RSE\SuperTable\Support\ParameterToken;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\Tests\Post;
use RSE\SuperTable\Tests\User;
use RSE\SuperTable\TextFilter;

function apiPostsTable(string $name = 'posts'): SuperTableConfig
{
    $config = SuperTableConfig::make()
        ->setTitle('Posts')
        ->setQuery(fn () => Post::query())
        ->setSearchCallback(fn ($query, $search) => $query->where('title', 'like', "%{$search}%"))
        ->setOrderBy('id')
        ->setOrderWay('asc')
        ->setColumns([
            Column::make('title')->label('Title')->sortable(),
            BooleanColumn::make('active')->label('Active'),
        ])
        ->setFilters([
            TextFilter::make('title')->label('Title'),
            SelectFilter::make('active')->label('Active')->options(['1' => 'Yes', '0' => 'No']),
        ])
        ->authorize(fn ($user) => $user !== null);

    SuperTableRepo::register($name, $config);

    return $config;
}

class ApiPostResource extends JsonResource
{
    public function toArray($request): array
    {
        return ['id' => $this->id, 'title' => $this->title];
    }
}

function apiUser(string $name = 'Tester'): User
{
    return User::create(['name' => $name]);
}

it('serves rows, meta and the schema on the first load', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts'])->name('admin.tables');

    Post::create(['title' => 'Alpha', 'active' => true]);
    Post::create(['title' => 'Beta', 'active' => false]);

    $response = $this->actingAs(apiUser())->getJson('admin/tables/posts?schema=1')->assertOk();

    expect($response->json('schema.title'))->toBe('Posts');
    expect($response->json('schema.columns.0'))->toMatchArray(['key' => 'title', 'type' => 'text', 'sortable' => true]);
    expect($response->json('schema.filters.1.options'))->toBe([['value' => '1', 'label' => 'Yes'], ['value' => '0', 'label' => 'No']]);
    expect($response->json('data'))->toBe([
        ['id' => 1, 'cells' => ['title' => 'Alpha', 'active' => true]],
        ['id' => 2, 'cells' => ['title' => 'Beta', 'active' => false]],
    ]);
    expect($response->json('meta'))->toMatchArray(['page' => 1, 'perPage' => 10, 'total' => 2, 'sort' => 'id', 'direction' => 'asc']);
});

it('leaves the schema out of later requests', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts']);

    $response = $this->actingAs(apiUser())->getJson('admin/tables/posts')->assertOk();

    expect($response->json())->toHaveKeys(['data', 'meta'])->not->toHaveKey('schema');
});

it('applies filters, search, sort and page size from the query', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts']);

    foreach (['Gamma', 'Alpha', 'Beta', 'Alphabet'] as $title) {
        Post::create(['title' => $title, 'active' => $title !== 'Beta']);
    }

    $this->actingAs(apiUser());

    expect($this->getJson('admin/tables/posts?filters[active]=0')->json('data.*.cells.title'))->toBe(['Beta']);
    expect($this->getJson('admin/tables/posts?q=Alph&sort=title&direction=desc')->json('data.*.cells.title'))->toBe(['Alphabet', 'Alpha']);
    expect($this->getJson('admin/tables/posts?per_page=5')->json('meta.perPage'))->toBe(5);
});

it('ignores a sort on a column that is not sortable and an unknown page size', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts']);

    $meta = $this->actingAs(apiUser())->getJson('admin/tables/posts?sort=active&direction=sideways&per_page=100000')->json('meta');

    expect($meta)->toMatchArray(['sort' => 'id', 'direction' => 'asc', 'perPage' => 10]);
});

it('only serves the tables a route lists', function () {
    apiPostsTable('posts');
    apiPostsTable('secret');
    Route::superTables('admin/tables')->only(['posts']);

    $this->actingAs(apiUser())->getJson('admin/tables/secret')->assertNotFound();
});

it('refuses a route group with no tables listed', function () {
    Route::superTables('admin/tables');
})->throws(LogicException::class, 'List the tables served under [admin/tables]');

it('returns 401 without a user and 403 when authorize says no', function () {
    apiPostsTable()->authorize(fn ($user) => $user->name === 'Admin');
    Route::superTables('admin/tables')->only(['posts']);

    $this->getJson('admin/tables/posts')->assertUnauthorized();
    $this->actingAs(apiUser('Client'))->getJson('admin/tables/posts')->assertForbidden();
    $this->actingAs(apiUser('Admin'))->getJson('admin/tables/posts')->assertOk();
});

it('never serves a table without authorize', function () {
    SuperTableRepo::register('open', SuperTableConfig::make()->setQuery(fn () => Post::query()));
    Route::superTables('admin/tables')->only(['open']);

    $this->withoutExceptionHandling()->actingAs(apiUser())->getJson('admin/tables/open');
})->throws(LogicException::class, 'has no authorize() callback');

it('reads the user from the table guards, the first one with a user wins', function () {
    apiPostsTable()->guard(['admin', 'client']);
    Route::superTables('admin/tables')->only(['posts']);

    $user = apiUser();

    $this->actingAs($user, 'web')->getJson('admin/tables/posts')->assertUnauthorized();

    auth()->forgetGuards();

    $this->actingAs($user, 'client')->getJson('admin/tables/posts')->assertOk();
});

it('runs different middleware for the same table on different routes', function () {
    apiPostsTable();

    Route::aliasMiddleware('teapot', fn ($request, $next) => abort(418));

    Route::superTables('admin/tables')->only(['posts']);
    Route::superTables('branch/tables', ['teapot'])->only(['posts']);
    Route::superTable('admin/reports/posts', 'posts')->middleware('teapot');

    $this->actingAs(apiUser());

    $this->getJson('admin/tables/posts')->assertOk();
    $this->getJson('branch/tables/posts')->assertStatus(418);
    $this->getJson('admin/reports/posts')->assertStatus(418);
});

it('names the routes after the group', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts']);
    Route::superTable('admin/reports/posts', 'posts')->name('reports.posts');

    app('router')->getRoutes()->refreshNameLookups();

    expect(route('admin.tables.index', ['table' => 'posts'], false))->toBe('/admin/tables/posts');
    expect(route('reports.posts.index', [], false))->toBe('/admin/reports/posts');
});

it('sends typed cells', function () {
    SuperTableRepo::register('cells', SuperTableConfig::make()
        ->setQuery(fn () => Post::query())
        ->setColumns([
            BadgeColumn::make('title')->colors(fn ($post) => $post->active ? 'success' : 'danger'),
            Column::make('html')->state(fn ($post) => new HtmlString("<b>{$post->title}</b>")),
            Column::make('linked')->state(fn ($post) => $post->title)->clickLink(fn ($post) => "/posts/{$post->id}"),
            AnchorColumn::make('open')->link(fn ($post) => "/posts/{$post->id}/edit"),
        ])
        ->authorize(fn () => true));
    Route::superTables('admin/tables')->only(['cells']);

    Post::create(['title' => 'Alpha', 'active' => true]);

    $response = $this->actingAs(apiUser())->getJson('admin/tables/cells?schema=1');

    expect($response->json('data.0.cells'))->toBe([
        'title'  => ['label' => 'Alpha', 'color' => 'success'],
        'html'   => ['html' => '<b>Alpha</b>'],
        'linked' => ['text' => 'Alpha', 'href' => '/posts/1'],
        'open'   => ['href' => '/posts/1/edit'],
    ]);
    expect($response->json('schema.columns.*.type'))->toBe(['badge', 'text', 'text', 'link']);
});

it('hides columns from the query or the stored choice', function () {
    apiPostsTable()->withColumnsControl()->setColumns([
        Column::make('title')->label('Title')->alwaysVisible(),
        Column::make('active')->label('Active'),
        Column::make('created_at')->label('Created')->hiddenByDefault(),
    ]);
    Route::superTables('admin/tables')->only(['posts']);

    Post::create(['title' => 'Alpha', 'active' => true]);

    $this->actingAs(apiUser());

    expect(array_keys($this->getJson('admin/tables/posts')->json('data.0.cells')))->toBe(['title', 'active']);
    expect(array_keys($this->getJson('admin/tables/posts?hidden=active,title')->json('data.0.cells')))->toBe(['title', 'created_at']);
});

it('shows every column when hidden is sent empty', function () {
    apiPostsTable()->withColumnsControl();
    Route::superTables('admin/tables')->only(['posts']);

    Post::create(['title' => 'Alpha', 'active' => true]);

    $user = apiUser();
    SuperTablePreference::write('columns_posts', ['active' => false], $user);

    expect(array_keys($this->actingAs($user)->getJson('admin/tables/posts?hidden=')->json('data.0.cells')))->toBe(['title', 'active']);
});

it('lets the client clear a filter that has a default value', function () {
    apiPostsTable()->setFilters([
        SelectFilter::make('active')->options(['1' => 'Yes', '0' => 'No'])->defaultValue('1'),
    ]);
    Route::superTables('admin/tables')->only(['posts']);

    Post::create(['title' => 'Alpha', 'active' => true]);
    Post::create(['title' => 'Beta', 'active' => false]);

    $this->actingAs(apiUser());

    expect($this->getJson('admin/tables/posts')->json('data.*.cells.title'))->toBe(['Alpha']);
    expect($this->getJson('admin/tables/posts?filters[active]=')->json('data.*.cells.title'))->toBe(['Alpha', 'Beta']);
});

it('stores preferences in the database for requests without a session', function () {
    apiPostsTable()->withColumnsControl();
    Route::superTables('admin/tables')->only(['posts']);

    $user = apiUser();
    $this->actingAs($user);

    $this->putJson('admin/tables/posts/preferences', ['per_page' => 25, 'hidden' => ['active']])->assertNoContent();

    expect(SuperTablePreference::read('perpage_posts', $user))->toBe(25);
    expect(SuperTablePreference::read('columns_posts', $user))->toBe(['title' => true, 'active' => false]);

    $response = $this->getJson('admin/tables/posts');

    expect($response->json('meta.perPage'))->toBe(25);
    expect($response->json('meta.hidden'))->toBe(['active']);

    $this->putJson('admin/tables/posts/preferences', ['per_page' => 7])->assertUnprocessable();
});

it('saves, lists and deletes saved filters for their owner only', function () {
    apiPostsTable()->withSavedFilters();
    Route::superTables('admin/tables')->only(['posts']);

    $owner = apiUser('Owner');
    $other = apiUser('Other');

    $this->actingAs($owner)
        ->postJson('admin/tables/posts/filters', ['name' => 'Inactive', 'filters' => ['active' => '0', 'unknown' => 'x'], 'search' => 'Be'])
        ->assertCreated()
        ->assertJson(['name' => 'Inactive', 'filters' => ['active' => '0'], 'search' => 'Be']);

    $this->postJson('admin/tables/posts/filters', [])->assertUnprocessable()->assertJsonValidationErrors('name');

    $saved = SuperTableFilter::first();

    expect($this->getJson('admin/tables/posts/filters')->json('data.*.name'))->toBe(['Inactive']);
    expect($this->getJson('admin/tables/posts?schema=1')->json('savedFilters.0.id'))->toBe($saved->id);

    $this->actingAs($other)->deleteJson("admin/tables/posts/filters/{$saved->id}")->assertNotFound();
    $this->actingAs($owner)->deleteJson("admin/tables/posts/filters/{$saved->id}")->assertNoContent();

    expect(SuperTableFilter::count())->toBe(0);
});

it('has no saved filter routes when the table does not use them', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts']);

    $this->actingAs(apiUser())->getJson('admin/tables/posts/filters')->assertNotFound();
});

it('runs an export with the current state', function () {
    $count = null;

    apiPostsTable()->addExport(TableExport::make('csv')->handler(function ($query, $filters) use (&$count) {
        $count = $query->count();

        return response('exported:' . json_encode($filters));
    }));
    Route::superTables('admin/tables')->only(['posts']);

    Post::create(['title' => 'Alpha', 'active' => true]);
    Post::create(['title' => 'Beta', 'active' => false]);

    // the handler gets only the filters the query applied: no lists, no unknown keys
    $this->actingAs(apiUser())
        ->get('admin/tables/posts/export/csv?filters[active]=1&filters[title][]=Alpha&filters[unknown]=x')
        ->assertSee('exported:{"active":"1"}', false);

    expect($count)->toBe(1);

    $this->get('admin/tables/posts/export/pdf')->assertNotFound();
});

describe('simple tables', function () {
    beforeEach(function () {
        SimpleTableRepo::register('simple-posts', SimpleTableConfig::make()
            ->setQuery(fn (array $parameters) => Post::query()
                ->where('active', $parameters['active'])
                ->when($parameters['q'] ?? null, fn ($query, $q) => $query->where('title', 'like', "%{$q}%")))
            ->setOrderBy('id')
            ->setOrderWay('asc')
            ->parameters(['active'])
            ->resource(ApiPostResource::class)
            ->authorize(fn () => true));

        Route::superTables('admin/tables')->only(['simple-posts']);
        Route::superTables('client/tables')->only(['simple-posts']);

        Post::create(['title' => 'Active', 'active' => true]);
        Post::create(['title' => 'Inactive', 'active' => false]);
    });

    it('takes the declared parameters from the signed token only', function () {
        $user = apiUser();
        $this->actingAs($user);

        $token = urlencode(ParameterToken::encode('simple-posts', 'admin.tables', $user, ['active' => false]));

        $this->getJson("admin/tables/simple-posts?p={$token}")
            ->assertOk()
            ->assertJsonPath('data', [['id' => 2, 'title' => 'Inactive']]);

        // a declared key sent as a filter is dropped, the token still wins
        $this->getJson("admin/tables/simple-posts?p={$token}&filters[active]=1")->assertJsonPath('data.0.title', 'Inactive');

        $this->getJson('admin/tables/simple-posts?filters[active]=1')->assertForbidden();
    });

    it('accepts the token inside an outer named route group', function () {
        Route::name('panel.')->prefix('panel')->group(fn () => Route::superTables('tables')->only(['simple-posts']));

        $user  = apiUser();
        $token = urlencode(ParameterToken::encode('simple-posts', 'panel.tables', $user, ['active' => false]));

        $this->actingAs($user)->getJson("panel/tables/simple-posts?p={$token}")->assertOk()->assertJsonPath('data.0.title', 'Inactive');
    });

    it('treats a null parameter from the resolver as missing', function () {
        SimpleTableRepo::find('simple-posts')->resolveParametersUsing(fn () => ['active' => null]);

        $this->actingAs(apiUser())->getJson('admin/tables/simple-posts')->assertForbidden();
    });

    it('rejects a token made for another route group or user', function () {
        $user = apiUser();

        $otherRoute = urlencode(ParameterToken::encode('simple-posts', 'client.tables', $user, ['active' => true]));
        $otherUser  = urlencode(ParameterToken::encode('simple-posts', 'admin.tables', apiUser('Other'), ['active' => true]));

        $this->actingAs($user);

        $this->getJson("admin/tables/simple-posts?p={$otherRoute}")->assertForbidden();
        $this->getJson("admin/tables/simple-posts?p={$otherUser}")->assertForbidden();
        $this->getJson('admin/tables/simple-posts?p=garbage')->assertForbidden();
    });

    it('takes the parameters from the route when the table resolves them', function () {
        SimpleTableRepo::find('simple-posts')->resolveParametersUsing(fn (Request $request) => ['active' => $request->route('state') === 'on']);

        Route::superTable('states/{state}/posts', 'simple-posts')->name('states.posts');

        $this->actingAs(apiUser())
            ->getJson('states/off/posts?q=Inact')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Inactive')
            ->assertJsonPath('meta.total', 1);
    });

    it('needs a resource to be served as JSON', function () {
        SimpleTableRepo::find('simple-posts')->resource = null;

        $token = urlencode(ParameterToken::encode('simple-posts', 'admin.tables', $user = apiUser(), ['active' => true]));

        $this->withoutExceptionHandling()->actingAs($user)->getJson("admin/tables/simple-posts?p={$token}");
    })->throws(LogicException::class, 'needs ->resource(');
});

it('passes a multi select filter to the simple table query as a list', function () {
    SimpleTableRepo::register('simple-titles', SimpleTableConfig::make()
        ->setQuery(fn (array $parameters) => Post::query()
            ->when($parameters['title'] ?? null, fn ($query, $titles) => $query->whereIn('title', $titles)))
        ->setOrderBy('id')
        ->setOrderWay('asc')
        ->resource(ApiPostResource::class)
        ->authorize(fn () => true));

    Route::superTables('admin/tables')->only(['simple-titles']);

    collect(['Alpha', 'Beta', 'Gamma'])->each(fn ($title) => Post::create(['title' => $title, 'active' => true]));

    $response = $this->actingAs(apiUser())
        ->getJson('admin/tables/simple-titles?filters[title][]=Alpha&filters[title][]=Gamma')
        ->assertOk();

    expect($response->json('data'))->toBe([['id' => 1, 'title' => 'Alpha'], ['id' => 3, 'title' => 'Gamma']]);
});

it('ignores a list sent to a super table filter', function () {
    apiPostsTable();
    Route::superTables('admin/tables')->only(['posts']);

    Post::create(['title' => 'Alpha', 'active' => true]);
    Post::create(['title' => 'Beta', 'active' => false]);

    $response = $this->actingAs(apiUser())->getJson('admin/tables/posts?filters[title][]=Alpha')->assertOk();

    expect($response->json('meta.total'))->toBe(2);
});
