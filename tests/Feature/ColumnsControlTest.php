<?php

use RSE\SuperTable\AnchorColumn;
use RSE\SuperTable\Column;
use RSE\SuperTable\Livewire\SuperTableComponent;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\SuperTableRepo;
use RSE\SuperTable\Tests\Post;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function registerColumnsTable(bool $control = true): void
{
    SuperTableRepo::register('columns', SuperTableConfig::make()
        ->setTitle('Posts')
        ->setQuery(fn () => Post::query())
        ->setColumns([
            Column::make('id')->label('#')->alwaysVisible(),
            Column::make('title')->label('Title'),
            Column::make('active')->label('Active')->hiddenByDefault(),
            AnchorColumn::make('open')->link('#'),
        ])
        ->withColumnsControl($control));
}

function mountColumnsTable(): SuperTableComponent
{
    $component = new SuperTableComponent;
    $component->mount('columns');

    return $component;
}

function visibleKeys(SuperTableComponent $component): array
{
    return array_values(array_map(fn (Column $column) => $column->getKey(), $component->visibleColumns()));
}

it('shows every column and no control when the control is off', function () {
    registerColumnsTable(control: false);

    $component = mountColumnsTable();

    expect(visibleKeys($component))->toBe(['id', 'title', 'active', 'open'])
        ->and($component->toggleableColumns())->toBeEmpty();

    $component->toggleColumn('title');
})->throws(NotFoundHttpException::class);

it('hides default hidden columns until the user shows them', function () {
    registerColumnsTable();

    $component = mountColumnsTable();

    expect($component->hiddenColumns)->toBe(['active'])
        ->and(visibleKeys($component))->toBe(['id', 'title', 'open'])
        ->and($component->toggleableColumns()->keys()->all())->toBe(['title', 'active']);

    $component->toggleColumn('active');

    expect(visibleKeys($component))->toBe(['id', 'title', 'active', 'open']);
});

it('remembers the user choices on the next mount', function () {
    registerColumnsTable();

    $component = mountColumnsTable();
    $component->toggleColumn('title');
    $component->toggleColumn('active');

    expect(mountColumnsTable()->hiddenColumns)->toBe(['title']);
});

it('never lets always visible columns be hidden', function () {
    registerColumnsTable();

    mountColumnsTable()->toggleColumn('id');
})->throws(NotFoundHttpException::class);

it('passes the active filters to the search callback', function () {
    $received = null;

    SuperTableRepo::register('search_filters', SuperTableConfig::make()
        ->setQuery(fn () => Post::query())
        ->setColumns([Column::make('title')])
        ->setSearchCallback(function ($query, $search, $filters) use (&$received) {
            $received = $filters;

            return $query;
        }));

    $component             = new SuperTableComponent;
    $component->mount('search_filters');
    $component->filters    = ['active' => '1'];
    $component->searchText = 'x';
    $component->results();

    expect($received)->toBe(['active' => '1']);
});
