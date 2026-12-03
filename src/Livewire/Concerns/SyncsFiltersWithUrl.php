<?php

namespace RSE\SuperTable\Livewire\Concerns;

use Illuminate\Support\Js;

/**
 * Keeps filters and search in the URL under the table's url prefix (see HasUrlPrefix),
 * so Back returns to the filtered list and a link can open a table pre-filtered.
 */
trait SyncsFiltersWithUrl
{
    public function urlKey(string $name): string
    {
        return $this->getConfig()->urlKey($name);
    }

    protected function urlValue(string $name): ?string
    {
        $value = request()->query($this->urlKey($name));

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @param  array<string, mixed>  $values  name => value, a blank value removes the param
     */
    protected function syncUrl(array $values): void
    {
        $params = collect($values)
            ->mapWithKeys(fn ($value, $name) => [$this->urlKey($name) => is_scalar($value) ? (string) $value : ''])
            ->all();

        // replaceState, not pushState: Back should leave the page, not step through every keystroke
        $this->js(sprintf(<<<'JS'
            const url = new URL(location.href);
            Object.entries(%s).forEach(([key, value]) => value === '' ? url.searchParams.delete(key) : url.searchParams.set(key, value));
            history.replaceState(history.state, '', url);
            JS,
            Js::from((object) $params),
        ));
    }
}
