<?php

namespace Bga\Games\Fiftyfirststate\Helpers;

use Bga\GameFramework\SystemException;
use Bga\Games\Fiftyfirststate\Game;

class DB_Manager
{
    protected static $table = null;
    protected static $primary = null;
    protected static $log = null;

    protected static function cast($row)
    {
        return $row;
    }

    /** Every row as stored. */
    public static function rawRows(): array
    {
        return Game::get()->getObjectListFromDB('SELECT * FROM `' . static::$table . '`');
    }

    /** @param list<array<string, mixed>> $rows rows as rawRows() returned them */
    public static function replaceRows(array $rows): void
    {
        static::DB()->delete()->run();
        if ($rows !== []) {
            static::DB()->multipleInsert(array_keys($rows[0]))->values(array_map('array_values', $rows));
        }
    }

    public static function DB($table = null)
    {
        if (is_null($table)) {
            if (is_null(static::$table)) {
                throw new SystemException('You must specify the table you want to do the query on');
            }
            $table = static::$table;
        }

        $log = null;
        return new QueryBuilder(
            $table,
            function ($row) {
                return static::cast($row);
            },
            static::$primary,
            $log
        );
    }
}
