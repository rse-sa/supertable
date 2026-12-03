<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use RSE\SuperTable\Column;
use RSE\SuperTable\Livewire\SuperTableComponent;
use RSE\SuperTable\Models\SuperTableFilter;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\Tables\SuperTable;
use RSE\SuperTable\Tests\Post;
use RSE\SuperTable\Tests\User;

class AdminPostsTable extends SuperTable
{
    public static int $built = 0;

    public function __construct()
    {
        static::$built++;
    }

    public function config(): SuperTableConfig
    {
        return SuperTableConfig::make()
            ->setQuery(fn () => Post::query())
            ->setColumns([Column::make('title')])
            ->withSavedFilters();
    }

    public function guards(): array
    {
        return ['admin'];
    }

    public function authorize(?Model $user, Request $request): bool
    {
        return $user?->name === 'Admin';
    }
}

beforeEach(fn () => AdminPostsTable::$built = 0);

it('builds a table class only when a request needs it', function () {
    SuperTableRepo::register('admin-posts', AdminPostsTable::class);

    expect(AdminPostsTable::$built)->toBe(0);

    Route::superTables('admin/tables')->only(['admin-posts']);
    Post::create(['title' => 'Alpha']);

    $this->actingAs(User::create(['name' => 'Admin']), 'admin')
        ->getJson('admin/tables/admin-posts')
        ->assertOk()
        ->assertJsonPath('data.0.cells.title', 'Alpha');

    SuperTableRepo::find('admin-posts');

    expect(AdminPostsTable::$built)->toBe(1);
});

it('applies the table class guards and authorize', function () {
    SuperTableRepo::register('admin-posts', AdminPostsTable::class);
    Route::superTables('admin/tables')->only(['admin-posts']);

    $this->actingAs(User::create(['name' => 'Admin']), 'web')->getJson('admin/tables/admin-posts')->assertUnauthorized();

    Auth::forgetGuards();

    $this->actingAs(User::create(['name' => 'Client']), 'admin')->getJson('admin/tables/admin-posts')->assertForbidden();
});

it('gives Livewire saved filters to the user on the table guard', function () {
    SuperTableRepo::register('admin-posts', AdminPostsTable::class);

    $webUser   = User::create(['name' => 'Web']);
    $adminUser = User::create(['name' => 'Admin']);

    Auth::guard('web')->login($webUser);
    Auth::guard('admin')->login($adminUser);

    $component = new SuperTableComponent;
    $component->mount('admin-posts');
    $component->filterName = 'Mine';
    $component->saveCustomFilter();

    expect(SuperTableFilter::first()->userable_id)->toBe((string) $adminUser->id);
});
