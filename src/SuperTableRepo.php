<?php

namespace RSE\SuperTable;

use Exception;
use RSE\SuperTable\Support\TableRegistry;
use RSE\SuperTable\Tables\SuperTable;

class SuperTableRepo
{
    /**
     * @param  SuperTableConfig|class-string<SuperTable>  $config  a table class is built on first use
     */
    public static function register(string $tableName, SuperTableConfig|string $config): void
    {
        app(TableRegistry::class)->put(
            'supertable.' . $tableName,
            $config instanceof SuperTableConfig ? $config->setTableName($tableName) : $config,
        );
    }

    public static function find(string $tableName): ?SuperTableConfig
    {
        $registry = app(TableRegistry::class);
        $config   = $registry->get('supertable.' . $tableName);

        if (is_string($config) && is_subclass_of($config, SuperTable::class)) {
            $config = app($config)->toConfig()->setTableName($tableName);

            $registry->put('supertable.' . $tableName, $config);
        }

        return $config instanceof SuperTableConfig ? $config : null;
    }

    /** @noinspection PhpUnhandledExceptionInspection */
    public static function getConfigInstance(string $tableName): SuperTableConfig
    {
        return static::find($tableName) ?? throw new Exception('Config Not found for superTable : ' . $tableName);
    }
}
