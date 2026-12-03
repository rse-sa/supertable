<?php

namespace RSE\SuperTable;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class Column
{
    /**
     * @var string|float|Closure
     */
    public mixed $state = null;

    public Model|Collection $model;

    protected ?string $key = null;

    protected ?string $label = null;

    protected ?string $style = null;

    protected ?string $headerClass = null;

    protected ?string $class = null;

    protected ?string $width = null;

    protected ?string $direction = null;

    protected bool $sortable = false;

    protected bool $alwaysVisible = false;

    protected bool $hiddenByDefault = false;

    public string|Closure|null $clickLink = null;

    public function __construct(string $key)
    {
        $this->key = $key;
    }

    public static function make(string $key): static
    {
        return new static($key);
    }

    public function model(Model|Collection $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function label(string|HtmlString $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function style(string $style): static
    {
        $this->style = $style;

        return $this;
    }

    public function width(string $width): static
    {
        $this->width = $width;

        return $this;
    }

    public function headerClass(string $headerClass): static
    {
        $this->headerClass = $headerClass;

        return $this;
    }

    public function class(string $class): static
    {
        $this->class = $class;

        return $this;
    }

    public function state(string|Closure $state): static
    {
        $this->state = $state;

        return $this;
    }

    public function direction(string|Closure $direction): static
    {
        $this->direction = $direction;

        return $this;
    }

    public function sortable(): static
    {
        $this->sortable = true;

        return $this;
    }

    /**
     * Keep the column out of the columns control, it can't be hidden.
     */
    public function alwaysVisible(bool $alwaysVisible = true): static
    {
        $this->alwaysVisible = $alwaysVisible;

        return $this;
    }

    /**
     * Hidden until the user turns it on from the columns control.
     * Only applies to tables with the columns control enabled.
     */
    public function hiddenByDefault(bool $hiddenByDefault = true): static
    {
        $this->hiddenByDefault = $hiddenByDefault;

        return $this;
    }

    public function isAlwaysVisible(): bool
    {
        // a column without a key can't be stored as hidden
        return $this->alwaysVisible || blank($this->key);
    }

    public function isHiddenByDefault(): bool
    {
        return $this->hiddenByDefault && ! $this->isAlwaysVisible();
    }

    public function clickLink(string|Closure $href): static
    {
        $this->clickLink = $href;

        return $this;
    }

    public function evaluate(string $key): string|HtmlString
    {
        if (property_exists($this, $key) && is_callable($this->$key)) {
            return call_user_func($this->$key, $this->model) ?? '';
        }

        if (property_exists($this, $key) && ! is_null($this->{$key})) {
            return $this->{$key};
        }

        if (
            $this->model instanceof Model
            && method_exists($this->model, $this->key)
            && is_object($this->model->{$this->key}())
        ) {
            return 'RELATION !';
        }

        $value = $this->model[$this->key];

        if (is_object($value)) {
            return 'ERROR';
        }

        return $value ?? '';
    }

    public function getValue(): string|HtmlString
    {
        return $this->evaluate('state');
    }

    public function getLabel(): string|HtmlString
    {
        return $this->label ?? $this->key;
    }

    public function getStyle(): ?string
    {
        return $this->style ?? '';
    }

    public function getHeaderClass(): ?string
    {
        return $this->headerClass ?? '';
    }

    public function getClass(): ?string
    {
        return $this->class ?? '';
    }

    public function getWidth(): ?string
    {
        return $this->width ?? null;
    }

    public function getDirection(): ?string
    {
        return $this->evaluate('direction') ?? null;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function render(): string|HtmlString
    {
        return $this->getValue();
    }

    /*
     * ---------------------
     * JSON (API and Alpine UI)
     * ---------------------
     */

    /**
     * Tells the client how to draw the cells: text, badge, link or boolean.
     */
    public function getType(): string
    {
        return 'text';
    }

    /**
     * The column in the table schema. Empty values are left out to keep the payload small.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $label = $this->getLabel();

        return array_filter([
            'key'             => $this->getKey(),
            'label'           => (string) $label,
            'labelHtml'       => $label instanceof HtmlString,
            'type'            => $this->getType(),
            'sortable'        => $this->isSortable(),
            'alwaysVisible'   => $this->isAlwaysVisible(),
            'hiddenByDefault' => $this->isHiddenByDefault(),
            'width'           => $this->getWidth(),
            'class'           => $this->getClass(),
            'headerClass'     => $this->getHeaderClass(),
            'style'           => $this->getStyle(),
        ], fn ($value) => $value !== null && $value !== '' && $value !== false);
    }

    /**
     * The cell for one row. A plain value stays a plain value; html, links and a text
     * direction turn it into an object.
     */
    public function toCell(Model|Collection $row): mixed
    {
        $this->model($row);

        $value = $this->getValue();
        $href  = $this->clickLink !== null ? (string) $this->evaluate('clickLink') : null;
        $dir   = $this->direction !== null ? $this->getDirection() : null;

        if (! $value instanceof HtmlString && $href === null && blank($dir)) {
            return $value;
        }

        return array_filter([
            'text' => $value instanceof HtmlString ? null : $value,
            'html' => $value instanceof HtmlString ? $value->toHtml() : null,
            'href' => $href,
            'dir'  => $dir,
        ], fn ($part) => ! blank($part));
    }
}
