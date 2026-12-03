@include('supertable::components.partials.styles')

@php
    $button = 'flex items-center justify-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700 transition-colors hover:bg-slate-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-900';
@endphp

<div
    {{ $attributes->class('st-table relative mb-5 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800') }}
    x-data="simpleTable(@js($config))"
    x-on:twc:filters-change="filterBarChanged($event)"
>
    <div x-show="loading" x-cloak x-transition.opacity class="st-progress z-10 text-primary-500"></div>

    @if($config['payload']['schema']['title'] || count($config['payload']['schema']['exports']) > 0)
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-gray-700">
            <div class="font-bold text-primary-700 dark:text-primary-300">
                <i x-show="schema.icon" :class="schema.icon" class="me-2"></i>
                <span x-text="schema.title"></span>
            </div>

            <div x-show="schema.exports.length > 0" x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape.window="open = false">
                <button type="button" class="{{ $button }}" @click="open = !open" :aria-expanded="open">
                    <i class="fa-solid fa-file-export"></i>
                    <span>{{ __('supertable::messages.export') }}</span>
                </button>
                <div
                    x-show="open"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                    class="absolute end-0 z-30 mt-2 w-56 rounded-lg border border-slate-200 bg-white p-2 shadow-lg dark:border-gray-700 dark:bg-gray-800"
                >
                    <template x-for="item in schema.exports" :key="item.key">
                        <a :href="exportUrl(item.key)" @click="open = false" class="flex items-center gap-2 rounded px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50 dark:text-gray-200 dark:hover:bg-gray-900">
                            <i x-show="item.icon" :class="item.icon"></i>
                            <span x-text="item.label"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    @endif

    @isset($filters)
        {{-- an <x-twc::filters.bar>, its changes reload the table --}}
        <div {{ $filters->attributes->class('border-b border-slate-200 px-4 py-3 dark:border-gray-700') }}>
            {{ $filters }}
        </div>
    @endisset

    @if($list)
        {{-- the row slot is one element per item, e.g. a card --}}
        <div :aria-busy="loading" class="transition-opacity duration-150" :class="loading && !skeleton && 'opacity-60'">
            <template x-for="n in (skeleton ? skeletonCount : 0)" :key="'skeleton-' + n">
                <div class="space-y-2 border-t border-slate-100 p-4 first:border-t-0 dark:border-gray-700">
                    <div class="st-shimmer w-2/5"></div>
                    <div class="st-shimmer w-4/5"></div>
                </div>
            </template>

            <template x-for="(row, index) in (skeleton ? [] : rows)" :key="row.id ?? 'row-' + index">
                <div class="st-row" :style="`animation-delay: ${Math.min(index * 20, 150)}ms`">
                    {{ $row }}
                </div>
            </template>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm" :aria-busy="loading">
                @isset($head)
                    <thead class="bg-slate-50 text-start text-slate-600 dark:bg-gray-900/60 dark:text-gray-300">
                        <tr>{{ $head }}</tr>
                    </thead>
                @endisset

                <tbody class="transition-opacity duration-150" :class="loading && !skeleton && 'opacity-60'">
                    <template x-for="n in (skeleton ? skeletonCount : 0)" :key="'skeleton-' + n">
                        <tr class="border-t border-slate-100 dark:border-gray-700">
                            <td colspan="100" class="px-4 py-3.5">
                                <div class="st-shimmer" :style="`width: ${60 + ((n * 11) % 35)}%; animation-delay: ${n * 60}ms`"></div>
                            </td>
                        </tr>
                    </template>

                    <template x-for="(row, index) in (skeleton ? [] : rows)" :key="row.id ?? 'row-' + index">
                        <tr
                            class="st-row border-t border-slate-100 transition-colors hover:bg-slate-50/70 dark:border-gray-700 dark:hover:bg-gray-900/40"
                            :style="`animation-delay: ${Math.min(index * 20, 150)}ms`"
                        >
                            {{ $row }}
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    @endif

    <div x-show="isEmpty" x-cloak class="px-4 py-12 text-center text-slate-500 dark:text-gray-400">
        <i class="fa-regular fa-folder-open mb-2 block text-2xl"></i>
        {{ __('supertable::messages.no_results') }}
    </div>

    @include('supertable::components.partials.footer')
</div>
