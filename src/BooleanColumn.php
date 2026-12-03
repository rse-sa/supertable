<?php

namespace RSE\SuperTable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class BooleanColumn extends Column
{
    public function getType(): string
    {
        return 'boolean';
    }

    public function toCell(Model|Collection $row): mixed
    {
        $this->model($row);

        return (bool) $this->getValue();
    }

    public function render(): string|HtmlString
    {
        $value = (bool) $this->getValue();

        return $value
            ? new HtmlString('<i class="fa-regular fa-circle-check fa-lg text-green-600"></i>')
            : new HtmlString('<i class="fa-regular fa-circle-xmark fa-lg text-amber-600"></i>');
    }
}
