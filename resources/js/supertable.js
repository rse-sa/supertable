/**
 * SuperTable and SimpleTable for Alpine.js, fed by the package JSON API.
 *
 *   import '../../vendor/rse-sa/supertable/resources/js/supertable.js'
 *
 * Import it before Alpine.start(). It registers Alpine.data('superTable') and Alpine.data('simpleTable')
 * on alpine:init. Apps that start Alpine themselves can call registerSuperTable(Alpine) instead.
 */

// a response faster than this keeps the old rows (dimmed), a slower one shows the skeleton
const SLOW_RESPONSE_MS = 200

const BADGE_COLORS = {
    danger: 'bg-danger-100 text-danger-800',
    primary: 'bg-primary-100 text-primary-800',
    warning: 'bg-warning-100 text-warning-800',
    success: 'bg-success-alt-200 text-success-alt-800',
}

const BADGE_SIZES = {
    lg: 'px-3 py-1.5',
    md: 'px-2.5 py-1.5 text-sm',
    sm: 'px-2 py-1 text-xs',
}

function urlKey(prefix, name) {
    return prefix ? `${prefix}_${name}` : name
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;')
}

// like {...a, ...b}, but getters stay getters, so they stay reactive in Alpine
function extend(...sources) {
    const target = {}

    sources.forEach((source) => Object.defineProperties(target, Object.getOwnPropertyDescriptors(source)))

    return target
}

function csrfHeaders() {
    const token = document.querySelector('meta[name="csrf-token"]')?.content

    if (token) {
        return { 'X-CSRF-TOKEN': token }
    }

    const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))

    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.split('=')[1]) } : {}
}

async function request(url, { method = 'GET', body = null, signal = null } = {}) {
    const response = await fetch(url, {
        method,
        signal,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(method === 'GET' ? {} : csrfHeaders()),
        },
        body: body ? JSON.stringify(body) : null,
    })

    if (!response.ok) {
        const error = new Error(`SuperTable request failed with ${response.status}`)
        error.status = response.status
        error.data = await response.json().catch(() => null)
        throw error
    }

    return response.status === 204 ? null : response.json()
}

/**
 * Shared by both tables: loading with abort, the slow-response skeleton, pagination and URL sync.
 */
function baseTable(config) {
    return {
        schema: config.payload.schema,
        rows: config.payload.data,
        meta: config.payload.meta,
        urls: config.urls,
        messages: config.messages ?? {},
        token: config.token ?? null,

        filters: { ...(config.state?.filters ?? {}) },
        search: config.state?.search ?? '',
        page: config.payload.meta.page,
        perPage: config.payload.meta.perPage,

        loading: false,
        skeleton: false,
        skeletonCount: 5,
        failed: false,
        controller: null,
        slowTimer: null,

        get isEmpty() {
            return !this.skeleton && this.rows.length === 0
        },

        get from() {
            return this.meta.total === 0 ? 0 : (this.meta.page - 1) * this.meta.perPage + 1
        },

        get to() {
            return Math.min(this.meta.page * this.meta.perPage, this.meta.total)
        },

        get rangeText() {
            return (this.messages.results_range ?? ':from - :to / :total')
                .replace(':from', this.from)
                .replace(':to', this.to)
                .replace(':total', this.meta.total)
        },

        /**
         * Page numbers with two on each side of the current one, gaps as null.
         */
        get pages() {
            const last = this.meta.lastPage
            const current = this.meta.page
            const pages = []

            for (let page = 1; page <= last; page++) {
                if (page === 1 || page === last || Math.abs(page - current) <= 2) {
                    pages.push(page)
                } else if (pages[pages.length - 1] !== null) {
                    pages.push(null)
                }
            }

            return pages
        },

        query({ paginate = true } = {}) {
            const params = new URLSearchParams()

            Object.entries(this.filters).forEach(([key, value]) => {
                if (Array.isArray(value)) {
                    value.forEach((item) => params.append(`filters[${key}][]`, item))
                } else if (value !== null && value !== '') {
                    params.set(`filters[${key}]`, value)
                }
            })

            if (this.search !== '') {
                params.set('q', this.search)
            }

            if (this.token) {
                params.set('p', this.token)
            }

            if (paginate) {
                params.set('page', this.page)
                params.set('per_page', this.perPage)
            }

            return params
        },

        async load() {
            this.controller?.abort()
            this.controller = new AbortController()

            const controller = this.controller

            this.loading = true
            this.failed = false
            this.skeletonCount = Math.max(3, Math.min(this.rows.length || this.perPage, this.perPage))

            clearTimeout(this.slowTimer)
            this.slowTimer = setTimeout(() => (this.skeleton = true), SLOW_RESPONSE_MS)

            try {
                const payload = await request(`${this.urls.index}?${this.query()}`, { signal: controller.signal })

                // the filters left fewer pages than the one we're on
                if (payload.meta.lastPage > 0 && this.page > payload.meta.lastPage) {
                    this.page = payload.meta.lastPage

                    return this.load()
                }

                this.rows = payload.data
                this.meta = payload.meta
                this.received(payload)
                this.syncUrl()
            } catch (error) {
                if (error.name === 'AbortError') {
                    return
                }

                this.failed = true
                this.toast('error', this.messages.request_failed)
            } finally {
                // only the latest request may end the loading state
                if (controller === this.controller) {
                    clearTimeout(this.slowTimer)
                    this.loading = false
                    this.skeleton = false
                }
            }
        },

        received() {},

        escape(value) {
            return escapeHtml(value)
        },

        goTo(page) {
            if (page < 1 || page > this.meta.lastPage || page === this.meta.page) {
                return
            }

            this.page = page
            this.load()
        },

        setPerPage(perPage) {
            this.perPage = Number(perPage)
            this.page = 1
            this.load()
        },

        filtersChanged() {
            this.page = 1
            this.load()
        },

        /**
         * Same keys as the Livewire tables (prefix_name), replaceState so Back leaves the page.
         */
        syncUrl() {
            const url = new URL(window.location.href)
            const prefix = this.schema.urlPrefix ?? ''

            this.urlState().forEach(([name, value]) => {
                const key = urlKey(prefix, name)

                url.searchParams.delete(key)
                url.searchParams.delete(`${key}[]`)

                // a list goes as key[]=a&key[]=b, so PHP reads it back as an array
                if (Array.isArray(value)) {
                    value.forEach((item) => url.searchParams.append(`${key}[]`, item))
                } else if (value !== null && value !== '' && value !== undefined) {
                    url.searchParams.set(key, value)
                }
            })

            window.history.replaceState(window.history.state, '', url)
        },

        forgetUrlKeys(names) {
            const url = new URL(window.location.href)
            const prefix = this.schema.urlPrefix ?? ''

            names.forEach((name) => {
                url.searchParams.delete(urlKey(prefix, name))
                url.searchParams.delete(`${urlKey(prefix, name)}[]`)
            })

            window.history.replaceState(window.history.state, '', url)
        },

        urlState() {
            return [
                ...Object.entries(this.filters),
                ['q', this.search],
                ['page', this.page > 1 ? this.page : null],
            ]
        },

        exportUrl(key) {
            return `${this.urls.export.replace('__EXPORT__', encodeURIComponent(key))}?${this.query({ paginate: false })}`
        },

        toast(type, message) {
            if (message) {
                window.dispatchEvent(new CustomEvent('toast', { detail: [{ type, message }] }))
            }
        },

        /**
         * Lets other code on the page drive the table, like the Livewire listeners did.
         */
        listen(event, handler) {
            const listener = (e) => {
                if (e.detail?.table === this.schema.name) {
                    handler(e.detail)
                }
            }

            window.addEventListener(event, listener)

            return listener
        },
    }
}

export function superTable(config) {
    const base = baseTable(config)

    return extend(base, {
        savedFilters: config.payload.savedFilters ?? [],
        selectedFilterId: null,
        hidden: config.payload.meta.hidden ?? [],
        sort: config.payload.meta.sort,
        direction: config.payload.meta.direction,
        filtersOpen: true,
        columnsOpen: false,
        exportsOpen: false,
        saveOpen: false,
        filterName: '',
        saveError: null,
        saving: false,

        init() {
            this.schema.filters.forEach((filter) => {
                this.filters[filter.key] ??= filter.default ?? ''
            })

            this.listen('supertable-search', ({ q }) => {
                this.search = q ?? ''
                this.searchChanged()
            })

            this.listen('supertable-filter', ({ key, value }) => {
                this.filters[key] = value ?? ''
                this.filtersChanged()
            })
        },

        get visibleColumns() {
            if (!this.schema.features.columnsControl) {
                return this.schema.columns
            }

            return this.schema.columns.filter((column) => column.alwaysVisible || !this.hidden.includes(column.key))
        },

        get toggleableColumns() {
            return this.schema.features.columnsControl
                ? this.schema.columns.filter((column) => !column.alwaysVisible)
                : []
        },

        /**
         * One chip per filter that isn't on its default value.
         */
        get chips() {
            return this.schema.filters
                .filter((filter) => (this.filters[filter.key] ?? '') !== '' && this.filters[filter.key] !== (filter.default ?? ''))
                .map((filter) => ({
                    key: filter.key,
                    label: filter.label,
                    value: filter.options?.find((option) => option.value === String(this.filters[filter.key]))?.label
                        ?? this.filters[filter.key],
                }))
        },

        get activeCount() {
            return this.chips.length
        },

        get hasActiveFilters() {
            return this.activeCount > 0 || this.search !== ''
        },

        query(options = {}) {
            const params = base.query.call(this, options)

            // an empty value has to be sent for a filter with a default, or the default applies again
            this.schema.filters
                .filter((filter) => (filter.default ?? '') !== '' && (this.filters[filter.key] ?? '') === '')
                .forEach((filter) => params.set(`filters[${filter.key}]`, ''))

            params.set('sort', this.sort)
            params.set('direction', this.direction)

            if (this.schema.features.columnsControl) {
                params.set('hidden', this.hidden.join(','))
            }

            return params
        },

        urlState() {
            return [
                ...base.urlState.call(this).map(([name, value]) => {
                    const filter = this.schema.filters.find((filter) => filter.key === name)

                    // a filter back on its default leaves the URL
                    return filter && value === (filter.default ?? '') ? [name, null] : [name, value]
                }),
                ['sort', this.sort !== this.schema.defaultSort ? this.sort : null],
                ['direction', this.direction !== this.schema.defaultDirection ? this.direction : null],
            ]
        },

        received(payload) {
            this.sort = payload.meta.sort
            this.direction = payload.meta.direction
        },

        searchChanged() {
            this.selectedFilterId = null
            this.filtersChanged()
        },

        filterChanged() {
            this.selectedFilterId = null
            this.filtersChanged()
        },

        removeChip(key) {
            const filter = this.schema.filters.find((filter) => filter.key === key)

            this.filters[key] = filter?.default ?? ''
            this.filterChanged()
        },

        clearFilters() {
            this.schema.filters.forEach((filter) => (this.filters[filter.key] = filter.default ?? ''))
            this.search = ''
            this.selectedFilterId = null
            this.filtersChanged()

            window.dispatchEvent(new CustomEvent('input-reset'))
        },

        sortBy(column) {
            if (!column.sortable) {
                return
            }

            // a new column starts descending, like the Livewire table
            this.direction = this.sort === column.key && this.direction === 'desc' ? 'asc' : 'desc'
            this.sort = column.key
            this.load()
        },

        sortState(column) {
            if (this.sort !== column.key) {
                return 'none'
            }

            return this.direction === 'asc' ? 'ascending' : 'descending'
        },

        setPerPage(perPage) {
            base.setPerPage.call(this, perPage)
            this.savePreferences({ per_page: this.perPage })
        },

        toggleColumn(key) {
            this.hidden = this.hidden.includes(key)
                ? this.hidden.filter((hidden) => hidden !== key)
                : [...this.hidden, key]

            this.load()
            this.savePreferences({ hidden: this.hidden })
        },

        savePreferences(preferences) {
            request(this.urls.preferences, { method: 'PUT', body: preferences }).catch(() => {})
        },

        openSave() {
            this.filterName = ''
            this.saveError = null
            this.saveOpen = true
        },

        async saveFilter() {
            this.saving = true
            this.saveError = null

            try {
                const saved = await request(this.urls.filters, {
                    method: 'POST',
                    body: { name: this.filterName, filters: this.filters, search: this.search },
                })

                this.savedFilters = [saved, ...this.savedFilters]
                this.selectedFilterId = saved.id
                this.saveOpen = false
            } catch (error) {
                this.saveError = error.data?.errors?.name?.[0] ?? this.messages.request_failed
            } finally {
                this.saving = false
            }
        },

        loadSaved(saved) {
            this.schema.filters.forEach((filter) => (this.filters[filter.key] = filter.default ?? ''))
            Object.assign(this.filters, saved.filters)
            this.search = saved.search ?? ''
            this.selectedFilterId = saved.id
            this.filtersChanged()

            window.dispatchEvent(new CustomEvent('input-reset'))
            this.toast('success', this.messages.filter_loaded)
        },

        async deleteSaved(saved) {
            if (!window.confirm(this.messages.confirm_delete_filter)) {
                return
            }

            try {
                await request(this.urls.filter.replace('__FILTER__', saved.id), { method: 'DELETE' })

                this.savedFilters = this.savedFilters.filter((filter) => filter.id !== saved.id)

                if (this.selectedFilterId === saved.id) {
                    this.selectedFilterId = null
                }

                this.toast('success', this.messages.filter_deleted)
            } catch (error) {
                this.toast('error', error.status === 404 ? this.messages.filter_not_found : this.messages.request_failed)
            }
        },

        cell(row, column) {
            return row.cells[column.key]
        },

        isObject(value) {
            return value !== null && typeof value === 'object'
        },

        /**
         * Html the server marked as html goes in as is, everything else is escaped.
         */
        cellContent(row, column) {
            const cell = this.cell(row, column)

            if (!this.isObject(cell)) {
                return escapeHtml(cell)
            }

            return cell.html ?? escapeHtml(cell.text ?? cell.label)
        },

        cellHref(row, column) {
            const cell = this.cell(row, column)

            return this.isObject(cell) ? (cell.href ?? null) : null
        },

        cellDir(row, column) {
            const cell = this.cell(row, column)

            return this.isObject(cell) ? (cell.dir ?? null) : null
        },

        isCustomType(column) {
            return !['badge', 'boolean', 'link'].includes(column.type)
        },

        badgeClass(cell, column) {
            return `${BADGE_SIZES[column.size] ?? BADGE_SIZES.lg} ${BADGE_COLORS[cell?.color] ?? cell?.color ?? ''}`
        },
    })
}

function isBlank(value) {
    return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)
}

/**
 * Has no filter list of its own. An <x-twc::filters.bar> in its `filters` slot drives it,
 * and so do the events the Livewire SimpleTable listened to: simple-table-filter,
 * simple-table-search, simple-table-clear-filters.
 */
export function simpleTable(config) {
    return extend(baseTable(config), {
        init() {
            // children init after us, so wait for the bar and its pills to register
            this.$nextTick(() => this.hydrateFilterBar())

            this.listen('simple-table-filter', ({ key, value }) => {
                if (isBlank(value)) {
                    delete this.filters[key]
                    this.forgetUrlKeys([key])
                } else {
                    this.filters[key] = value
                }

                this.filtersChanged()
                this.announceFilters()
            })

            this.listen('simple-table-search', ({ q }) => {
                this.search = q ?? ''
                this.filtersChanged()
            })

            this.listen('simple-table-clear-filters', () => {
                this.forgetUrlKeys(Object.keys(this.filters))
                this.filters = {}
                this.filtersChanged()
                this.announceFilters()
            })
        },

        filterBar() {
            const element = this.$el.querySelector('[x-data^="twcFiltersBar"]')

            return element ? window.Alpine.$data(element) : null
        },

        /**
         * Shows the filters from the page URL in the bar's pills.
         */
        hydrateFilterBar() {
            this.filterBar()?.children.forEach((child) => child.hydrateFrom(this.filters))
        },

        /**
         * twc:filters-change from the bar. The filters reach the query closure as a plain GET form
         * would send them: status[] becomes a list under status, a range gives price_min and price_max.
         */
        filterBarChanged(event) {
            const bar = window.Alpine.$data(event.target)
            const filters = {}

            bar.children.flatMap((child) => child.serializeParams()).forEach(([key, value]) => {
                if (isBlank(value)) {
                    return
                }

                if (key.endsWith('[]')) {
                    (filters[key.slice(0, -2)] ??= []).push(value)
                } else {
                    filters[key] = value
                }
            })

            this.forgetUrlKeys(Object.keys(this.filters).filter((key) => !(key in filters)))
            this.filters = filters
            this.filtersChanged()
            this.announceFilters()
        },

        announceFilters() {
            window.dispatchEvent(new CustomEvent('simple-table-filters', {
                detail: { table: this.schema.name, filters: { ...this.filters } },
            }))
        },
    })
}

export function registerSuperTable(Alpine) {
    Alpine.data('superTable', superTable)
    Alpine.data('simpleTable', simpleTable)
}

document.addEventListener('alpine:init', () => registerSuperTable(window.Alpine))
