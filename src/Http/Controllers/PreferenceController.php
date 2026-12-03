<?php

namespace RSE\SuperTable\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use RSE\SuperTable\Http\Controllers\Concerns\ResolvesTables;
use RSE\SuperTable\Http\SuperTablePayload;
use RSE\SuperTable\Support\PreferenceStores;
use RSE\SuperTable\Support\TableGate;

class PreferenceController extends Controller
{
    use ResolvesTables;

    /**
     * Stores the page size and, with the columns control on, the hidden columns.
     */
    public function update(Request $request): Response
    {
        $config = $this->superTable($request);
        $user   = TableGate::check($config, $request);

        $toggleable = $config->toggleableColumns()->keys()->all();

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', Rule::in(SuperTablePayload::perPageOptions())],
            'hidden'   => ['nullable', 'array'],
            'hidden.*' => ['string', Rule::in($toggleable)],
        ]);

        if (isset($validated['per_page'])) {
            PreferenceStores::perPage($request)->put($config->preferenceKey('perpage'), (int) $validated['per_page'], $user);
        }

        if ($config->hasColumnsControl() && $request->has('hidden')) {
            $hidden = $validated['hidden'] ?? [];

            // every toggleable column gets a choice, so later default changes don't flip what the user picked
            $choices = collect($toggleable)->mapWithKeys(fn ($key) => [$key => ! in_array($key, $hidden, true)])->all();

            PreferenceStores::columns($request)->put($config->preferenceKey('columns'), $choices, $user);
        }

        return response()->noContent();
    }
}
