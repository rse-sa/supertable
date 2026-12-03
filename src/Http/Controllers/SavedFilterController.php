<?php

namespace RSE\SuperTable\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use RSE\SuperTable\Http\Controllers\Concerns\ResolvesTables;
use RSE\SuperTable\Http\SuperTablePayload;
use RSE\SuperTable\Http\TableState;
use RSE\SuperTable\Models\SuperTableFilter;
use RSE\SuperTable\Support\TableGate;
use RSE\SuperTable\SuperTableConfig;
use RSE\SuperTable\TextFilter;

class SavedFilterController extends Controller
{
    use ResolvesTables;

    public function index(Request $request): JsonResponse
    {
        [$config, $user] = $this->resolve($request);

        return response()->json([
            'data' => (new SuperTablePayload($config, new TableState, $user, $request))->savedFilters(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$config, $user] = $this->resolve($request);

        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'filters'   => ['nullable', 'array'],
            'search'    => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => __('supertable::messages.filter_name_required'),
            'name.max'      => __('supertable::messages.filter_name_max'),
        ]);

        $filterKeys = array_map(fn (TextFilter $filter) => $filter->getKey(), $config->getFilters());

        $filter = SuperTableFilter::create([
            'userable_type' => $user->getMorphClass(),
            'userable_id'   => $user->getKey(),
            'key'           => $config->tableName,
            'name'          => $validated['name'],
            'metadata'      => [
                // an empty value is kept, it's how a filter with a default gets cleared
                'filters'    => collect(Arr::only($validated['filters'] ?? [], $filterKeys))
                    ->filter(fn ($value) => is_scalar($value) || $value === null)
                    ->map(fn ($value) => (string) $value)
                    ->all(),
                'searchText' => $validated['search'] ?? '',
            ],
        ]);

        return response()->json(SuperTablePayload::savedFilter($filter), 201);
    }

    public function destroy(Request $request): Response
    {
        [$config, $user] = $this->resolve($request);

        SuperTableFilter::query()
            ->whereKey($request->route('filter'))
            ->where('userable_type', $user->getMorphClass())
            ->where('userable_id', $user->getKey())
            ->where('key', $config->tableName)
            ->firstOrFail()
            ->delete();

        return response()->noContent();
    }

    /**
     * @return array{0: SuperTableConfig, 1: \Illuminate\Database\Eloquent\Model}
     */
    protected function resolve(Request $request): array
    {
        $config = $this->superTable($request);
        $user   = TableGate::check($config, $request);

        abort_unless($config->hasSavedFilters(), 404);

        return [$config, $user];
    }
}
