<?php

namespace RSE\SuperTable;

use Exception;
use RSE\SuperTable\Support\TableRegistry;
use RSE\SuperTable\Tables\SimpleTable;

class SimpleTableRepo
{
    /**
     * @param  SimpleTableConfig|class-string<SimpleTable>  $config  a table class is built on first use
     */
    public static function register(string $tableName, SimpleTableConfig|string $config): void
    {
        app(TableRegistry::class)->put(
            'simpletable.' . $tableName,
            $config instanceof SimpleTableConfig ? $config->setTableName($tableName) : $config,
        );
    }

    public static function find(string $tableName): ?SimpleTableConfig
    {
        $registry = app(TableRegistry::class);
        $config   = $registry->get('simpletable.' . $tableName);

        if (is_string($config) && is_subclass_of($config, SimpleTable::class)) {
            $config = app($config)->toConfig()->setTableName($tableName);

            $registry->put('simpletable.' . $tableName, $config);
        }

        return $config instanceof SimpleTableConfig ? $config : null;
    }

    /** @noinspection PhpUnhandledExceptionInspection */
    public static function getConfigInstance(string $tableName): SimpleTableConfig
    {
        return static::find($tableName) ?? throw new Exception('Config Not found for simpleTable : ' . $tableName);
    }
}
