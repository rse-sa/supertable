<?php

namespace RSE\SuperTable\Concerns;

/**
 * Flat, prefixed query keys for a table's filters and search, e.g. ?system_logs_status=error&system_logs_q=foo,
 * so several tables on one page keep their own values.
 */
trait HasUrlPrefix
{
    public ?string $urlPrefix = null;

    /** set by the repo on register, the default url prefix */
    public ?string $tableName = null;

    public function setUrlPrefix(string $prefix): self
    {
        $this->urlPrefix = $prefix;

        return $this;
    }

    public function setTableName(string $tableName): self
    {
        $this->tableName = $tableName;

        return $this;
    }

    /**
     * PHP reads dots and spaces in query keys as underscores, so those go too.
     */
    public function getUrlPrefix(): string
    {
        return str_replace(['-', '.', ' '], '_', $this->urlPrefix ?? $this->tableName ?? '');
    }

    public function urlKey(string $name): string
    {
        $prefix = $this->getUrlPrefix();

        return $prefix === '' ? $name : $prefix . '_' . $name;
    }

    /**
     * Query params for a link that opens the table filtered, e.g. route('logs', $config->urlParams(['status' => 'error'])).
     *
     * @return array<string, string>
     */
    public function urlParams(array $filters): array
    {
        return collect($filters)
            ->filter(fn ($value) => is_scalar($value) && $value !== '')
            ->mapWithKeys(fn ($value, $name) => [$this->urlKey($name) => (string) $value])
            ->all();
    }
}
