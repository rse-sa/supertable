<?php

namespace RSE\SuperTable\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SuperTablePreference extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    public function userable(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeOwnedBy(Builder $query, Model $user): Builder
    {
        return $query
            ->where('userable_type', $user->getMorphClass())
            ->where('userable_id', $user->getKey());
    }

    public static function read(string $key, Model $user): mixed
    {
        return static::query()->ownedBy($user)->where('key', $key)->value('value');
    }

    public static function write(string $key, mixed $value, Model $user): void
    {
        static::query()->updateOrCreate(
            ['userable_type' => $user->getMorphClass(), 'userable_id' => $user->getKey(), 'key' => $key],
            ['value' => $value],
        );
    }
}
