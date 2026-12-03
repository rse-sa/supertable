{{-- page size, range and pages, shared by both tables --}}
<div class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/60 p-3 text-sm md:flex-row dark:border-gray-700 dark:bg-gray-900/50">
    <div class="flex items-center gap-3 text-slate-600 dark:text-gray-300">
        <label class="flex items-center gap-2">
            <span class="sr-only md:not-sr-only">{{ __('supertable::messages.per_page') }}</span>
            <select
                class="rounded-lg border border-slate-200 bg-white py-1.5 ps-3 pe-8 text-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800"
                :value="perPage"
                @change="setPerPage($event.target.value)"
            >
                <template x-for="option in schema.perPageOptions" :key="option">
                    <option :value="option" x-text="option" :selected="option === perPage"></option>
                </template>
            </select>
        </label>
        <span x-show="meta.total > 0" x-text="rangeText" aria-live="polite"></span>
    </div>

    <nav x-show="meta.lastPage > 1" class="flex items-center gap-1" aria-label="{{ __('supertable::messages.pagination') }}">
        <button
            type="button"
            class="rounded-lg px-2.5 py-1.5 text-slate-600 transition-colors hover:bg-slate-200 disabled:opacity-40 disabled:hover:bg-transparent dark:text-gray-300 dark:hover:bg-gray-800"
            :disabled="meta.page <= 1"
            @click="goTo(meta.page - 1)"
            aria-label="{{ __('supertable::messages.previous') }}"
        >
            <i class="fa-solid fa-chevron-right ltr:rotate-180"></i>
        </button>

        {{-- not named "page": the loop variable would shadow the table's own page --}}
        <template x-for="(pageNumber, index) in pages" :key="pageNumber ?? 'gap' + index">
            <span>
                <span x-show="pageNumber === null" class="px-2 text-slate-400">&hellip;</span>
                <button
                    x-show="pageNumber !== null"
                    type="button"
                    class="min-w-9 rounded-lg px-2.5 py-1.5 transition-colors"
                    :class="pageNumber === meta.page
                        ? 'bg-primary-600 text-white shadow-sm'
                        : 'text-slate-600 hover:bg-slate-200 dark:text-gray-300 dark:hover:bg-gray-800'"
                    :aria-current="pageNumber === meta.page ? 'page' : null"
                    @click="goTo(pageNumber)"
                    x-text="pageNumber"
                ></button>
            </span>
        </template>

        <button
            type="button"
            class="rounded-lg px-2.5 py-1.5 text-slate-600 transition-colors hover:bg-slate-200 disabled:opacity-40 disabled:hover:bg-transparent dark:text-gray-300 dark:hover:bg-gray-800"
            :disabled="meta.page >= meta.lastPage"
            @click="goTo(meta.page + 1)"
            aria-label="{{ __('supertable::messages.next') }}"
        >
            <i class="fa-solid fa-chevron-left ltr:rotate-180"></i>
        </button>
    </nav>
</div>
