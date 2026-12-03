@include('supertable::components.partials.styles')

@php
    $schema   = $config['payload']['schema'];
    $debounce = (int) $schema['searchDebounce'];
    $button   = 'flex items-center justify-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700 transition-colors hover:bg-slate-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-900';
    $field    = 'w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 placeholder-slate-500 transition-shadow focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200';
    $menu     = 'absolute end-0 z-30 mt-2 w-56 origin-top-right rounded-lg border border-slate-200 bg-white p-2 shadow-lg dark:border-gray-700 dark:bg-gray-800';
@endphp

<div
    {{ $attributes->class('st-table relative mb-5 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800') }}
    x-data="superTable(@js($config))"
>
    {{-- thin bar while a request runs --}}
    <div x-show="loading" x-cloak x-transition.opacity class="st-progress z-10 text-primary-500"></div>

    {{-- header bar --}}
    <div x-show="schema.features.headerBar" class="flex flex-col gap-3 border-b border-slate-200 p-4 md:flex-row md:items-center md:justify-between dark:border-gray-700">
        <div class="font-bold text-primary-700 dark:text-primary-300">
            <i x-show="schema.icon" :class="schema.icon" class="me-2"></i>
            <span x-text="schema.title"></span>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <div x-show="schema.features.search" class="relative w-full md:w-auto">
                <i class="fa-solid fa-search pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-slate-400 dark:text-gray-500"></i>
                <input
                    type="search"
                    class="{{ $field }} ps-9 xl:w-96"
                    placeholder="{{ __('supertable::messages.search_placeholder') }}"
                    aria-label="{{ __('supertable::messages.search_placeholder') }}"
                    x-model="search"
                    @input.debounce.{{ $debounce }}ms="searchChanged()"
                />
            </div>

            <button
                x-show="schema.filters.length > 0"
                type="button"
                class="{{ $button }}"
                :class="filtersOpen && 'ring-2 ring-primary-200 dark:ring-primary-800'"
                @click="filtersOpen = !filtersOpen"
                :aria-expanded="filtersOpen"
            >
                <i class="fa-solid fa-filter"></i>
                <span>{{ __('supertable::messages.filters') }}</span>
                <span
                    x-show="activeCount > 0"
                    x-transition.scale.origin.center
                    x-text="activeCount"
                    class="min-w-5 rounded-full bg-primary-600 px-1.5 text-xs font-semibold text-white"
                ></span>
            </button>

            <button
                x-show="hasActiveFilters"
                x-cloak
                x-transition.scale.90
                type="button"
                class="{{ $button }}"
                @click="clearFilters()"
                title="{{ __('supertable::messages.clear_filters') }}"
                aria-label="{{ __('supertable::messages.clear_filters') }}"
            >
                <i class="fa-solid fa-filter-circle-xmark"></i>
            </button>

            <button
                x-show="schema.features.savedFilters && hasActiveFilters"
                x-cloak
                x-transition.scale.90
                type="button"
                class="{{ $button }}"
                @click="openSave()"
                title="{{ __('supertable::messages.save_filter') }}"
                aria-label="{{ __('supertable::messages.save_filter') }}"
            >
                <i class="fa-solid fa-save"></i>
            </button>

            <div x-show="toggleableColumns.length > 0" class="relative" @click.outside="columnsOpen = false" @keydown.escape.window="columnsOpen = false">
                <button
                    type="button"
                    class="{{ $button }}"
                    @click="columnsOpen = !columnsOpen"
                    title="{{ __('supertable::messages.shown_columns') }}"
                    aria-label="{{ __('supertable::messages.shown_columns') }}"
                    :aria-expanded="columnsOpen"
                >
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div
                    x-show="columnsOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0 scale-95"
                    class="{{ $menu }} max-h-80 overflow-y-auto"
                >
                    <div class="px-2 pb-2 text-xs font-semibold text-slate-500 dark:text-gray-400">{{ __('supertable::messages.shown_columns') }}</div>
                    <template x-for="column in toggleableColumns" :key="column.key">
                        <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50 dark:text-gray-200 dark:hover:bg-gray-900">
                            <input type="checkbox" class="rounded border-slate-300 text-primary-600" :checked="!hidden.includes(column.key)" @change="toggleColumn(column.key)" />
                            <span x-text="column.label"></span>
                        </label>
                    </template>
                </div>
            </div>

            <div x-show="schema.exports.length > 0" class="relative" @click.outside="exportsOpen = false" @keydown.escape.window="exportsOpen = false">
                <button type="button" class="{{ $button }}" @click="exportsOpen = !exportsOpen" :aria-expanded="exportsOpen">
                    <i class="fa-solid fa-file-export"></i>
                    <span>{{ __('supertable::messages.export') }}</span>
                    <i class="fa-solid fa-caret-down text-xs transition-transform" :class="exportsOpen && 'rotate-180'"></i>
                </button>
                <div
                    x-show="exportsOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0 scale-95"
                    class="{{ $menu }}"
                >
                    <template x-for="item in schema.exports" :key="item.key">
                        <a :href="exportUrl(item.key)" @click="exportsOpen = false" class="flex items-center gap-2 rounded px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50 dark:text-gray-200 dark:hover:bg-gray-900">
                            <i x-show="item.icon" :class="item.icon"></i>
                            <span x-text="item.label"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- saved filters --}}
    <div
        x-show="savedFilters.length > 0"
        x-cloak
        x-transition
        class="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-zinc-50/75 p-3 dark:border-gray-700 dark:bg-gray-800/75"
    >
        <div class="flex items-center gap-2 text-sm font-semibold text-slate-600 dark:text-gray-300">
            <i class="fa-solid fa-bookmark"></i>
            <span>{{ __('supertable::messages.saved_filters') }}:</span>
        </div>
        <template x-for="saved in savedFilters" :key="saved.id">
            <div
                class="st-pop flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm transition-colors"
                :class="selectedFilterId === saved.id
                    ? 'bg-primary-500 text-white'
                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-gray-900 dark:text-gray-200'"
            >
                <button type="button" class="font-medium" @click="loadSaved(saved)" x-text="saved.name"></button>
                <button type="button" class="transition-colors hover:text-red-600" @click="deleteSaved(saved)" title="{{ __('supertable::messages.delete') }}" aria-label="{{ __('supertable::messages.delete') }}">
                    <i class="fa-solid fa-times"></i>
                </button>
            </div>
        </template>
    </div>

    {{-- filters --}}
    @if(count($schema['filters']) > 0)
        <div
            x-show="filtersOpen"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            class="grid grid-cols-1 gap-3 border-b border-slate-200 p-3 md:grid-cols-2 lg:grid-cols-{{ $schema['filtersPerRow'] }} dark:border-gray-700"
        >
            @foreach($schema['filters'] as $filter)
                @if($filter['type'] === 'select')
                    <select
                        class="{{ $field }}"
                        aria-label="{{ $filter['label'] }}"
                        x-model="filters[{{ \Illuminate\Support\Js::from($filter['key']) }}]"
                        @change="filterChanged()"
                    >
                        <option value="">{{ $filter['label'] }}</option>
                        @foreach($filter['options'] as $option)
                            <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                @else
                    <input
                        type="text"
                        class="{{ $field }}"
                        placeholder="{{ $filter['label'] }}"
                        aria-label="{{ $filter['label'] }}"
                        x-model="filters[{{ \Illuminate\Support\Js::from($filter['key']) }}]"
                        @input.debounce.{{ $debounce }}ms="filterChanged()"
                    />
                @endif
            @endforeach
        </div>
    @endif

    {{-- active filter chips --}}
    <div x-show="chips.length > 0" x-cloak class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-3 py-2 dark:border-gray-700">
        <template x-for="chip in chips" :key="chip.key">
            <span
                class="st-pop inline-flex items-center gap-1.5 rounded-full bg-primary-50 py-1 ps-3 pe-1.5 text-xs text-primary-800 dark:bg-primary-900/40 dark:text-primary-200"
            >
                <span class="font-semibold" x-text="chip.label + ':'"></span>
                <span x-text="chip.value"></span>
                <button
                    type="button"
                    class="flex size-5 items-center justify-center rounded-full transition-colors hover:bg-primary-200 dark:hover:bg-primary-800"
                    @click="removeChip(chip.key)"
                    :aria-label="@js(__('supertable::messages.remove_filter')) + ' ' + chip.label"
                >
                    <i class="fa-solid fa-times text-[10px]"></i>
                </button>
            </span>
        </template>
        <button type="button" class="text-xs font-medium text-slate-500 underline-offset-2 hover:text-slate-700 hover:underline dark:text-gray-400" @click="clearFilters()">
            {{ __('supertable::messages.clear_filters') }}
        </button>
    </div>

    {{-- table --}}
    <div class="overflow-x-auto">
        <table class="w-full text-sm" :aria-busy="loading">
            <thead class="bg-slate-50 dark:bg-gray-900/60">
                <tr>
                    <template x-for="column in visibleColumns" :key="column.key">
                        <th
                            scope="col"
                            class="border-x border-slate-100 px-4 py-3 text-start font-semibold whitespace-nowrap text-slate-600 dark:border-gray-900 dark:text-gray-300"
                            :class="column.headerClass"
                            :style="(column.width ? 'width:' + column.width + ';' : '') + (column.style ?? '')"
                            :aria-sort="column.sortable ? sortState(column) : null"
                        >
                            <button x-show="column.sortable" type="button" class="group inline-flex w-full items-center justify-between gap-2" @click="sortBy(column)">
                                <span x-html="column.labelHtml ? column.label : escape(column.label)"></span>
                                <i
                                    class="fa-solid fa-arrow-down st-sort-icon"
                                    :class="{
                                        'text-primary-600 dark:text-primary-400': sort === column.key,
                                        'text-slate-300 group-hover:text-slate-500': sort !== column.key,
                                        'st-sort-asc': sort === column.key && direction === 'asc',
                                    }"
                                ></i>
                            </button>
                            <span x-show="!column.sortable" x-html="column.labelHtml ? column.label : escape(column.label)"></span>
                        </th>
                    </template>
                </tr>
            </thead>

            <tbody class="transition-opacity duration-150" :class="loading && !skeleton && 'opacity-60'">
                {{-- skeleton: same row count and column widths as the rows it replaces --}}
                <template x-for="n in (skeleton ? skeletonCount : 0)" :key="'skeleton-' + n">
                    <tr class="border-t border-slate-100 dark:border-gray-700">
                        <template x-for="(column, c) in visibleColumns" :key="column.key">
                            <td class="px-4 py-3.5">
                                <div class="st-shimmer" :style="`width: ${50 + ((n * 7 + c * 13) % 45)}%; animation-delay: ${n * 60}ms`"></div>
                            </td>
                        </template>
                    </tr>
                </template>

                <template x-for="(row, index) in (skeleton ? [] : rows)" :key="row.id ?? 'row-' + index">
                    <tr
                        class="st-row border-t border-slate-100 transition-colors hover:bg-slate-50/70 dark:border-gray-700 dark:hover:bg-gray-900/40"
                        :style="`animation-delay: ${Math.min(index * 20, 150)}ms`"
                    >
                        <template x-for="column in visibleColumns" :key="column.key">
                            <td class="border-x border-slate-50 px-4 py-3 align-middle text-slate-700 dark:border-gray-800 dark:text-gray-200" :class="column.class" :dir="cellDir(row, column)">
                                <template x-if="column.type === 'badge'">
                                    <span class="inline-block rounded-lg" :class="badgeClass(cell(row, column), column)">
                                        <i x-show="cell(row, column)?.icon" :class="cell(row, column)?.icon" class="me-2"></i>
                                        <span x-html="cell(row, column)?.html ?? escape(cell(row, column)?.label)"></span>
                                    </span>
                                </template>

                                <template x-if="column.type === 'boolean'">
                                    <i class="fa-regular fa-lg" :class="cell(row, column) ? 'fa-circle-check text-green-600' : 'fa-circle-xmark text-amber-600'"></i>
                                </template>

                                <template x-if="column.type === 'link'">
                                    <div class="flex justify-end">
                                        <a :href="cellHref(row, column)" class="inline-block rounded-lg p-2 px-4 transition-colors hover:bg-slate-200 dark:hover:bg-gray-900">
                                            <i class="fa fa-chevron-left ltr:rotate-180"></i>
                                        </a>
                                    </div>
                                </template>

                                <template x-if="isCustomType(column)">
                                    <span>
                                        <template x-if="cellHref(row, column)">
                                            <a
                                                :href="cellHref(row, column)"
                                                class="font-semibold text-primary-600 transition-colors hover:text-primary-800 dark:text-primary-200 dark:hover:text-primary-300"
                                                x-html="cellContent(row, column)"
                                            ></a>
                                        </template>
                                        <template x-if="!cellHref(row, column)">
                                            <span x-html="cellContent(row, column)"></span>
                                        </template>
                                    </span>
                                </template>
                            </td>
                        </template>
                    </tr>
                </template>

                <tr x-show="isEmpty" x-cloak>
                    <td :colspan="visibleColumns.length" class="px-4 py-12 text-center text-slate-500 dark:text-gray-400">
                        <i class="fa-regular fa-folder-open mb-2 block text-2xl"></i>
                        {{ __('supertable::messages.no_results') }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    @include('supertable::components.partials.footer')

    {{-- save filter dialog --}}
    <template x-if="schema.features.savedFilters">
        <div
            x-show="saveOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            @keydown.escape.window="saveOpen = false"
            @click.self="saveOpen = false"
        >
            <form
                x-show="saveOpen"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl dark:bg-gray-800"
                role="dialog"
                aria-modal="true"
                aria-labelledby="{{ $schema['name'] }}-save-filter-title"
                @submit.prevent="saveFilter()"
                x-effect="saveOpen && $nextTick(() => $refs.filterName.focus())"
            >
                <h2 id="{{ $schema['name'] }}-save-filter-title" class="mb-4 font-bold text-slate-800 dark:text-gray-100">{{ __('supertable::messages.save_filter') }}</h2>

                <input
                    x-ref="filterName"
                    type="text"
                    class="{{ $field }}"
                    placeholder="{{ __('supertable::messages.filter_name') }}"
                    aria-label="{{ __('supertable::messages.filter_name') }}"
                    x-model="filterName"
                    maxlength="255"
                />
                <p x-show="saveError" x-text="saveError" class="mt-1 text-sm text-red-600"></p>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="{{ $button }}" @click="saveOpen = false">{{ __('supertable::messages.cancel') }}</button>
                    <button type="submit" class="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-primary-700 disabled:opacity-60" :disabled="saving">
                        <i class="fa-solid fa-save"></i>
                        {{ __('supertable::messages.save_filter') }}
                    </button>
                </div>
            </form>
        </div>
    </template>
</div>
