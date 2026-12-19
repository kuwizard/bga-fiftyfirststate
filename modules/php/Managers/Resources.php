<?php

namespace Bga\Games\Fiftyfirststate\Managers;

use Bga\Games\Fiftyfirststate\Helpers\DB_Manager;

class Resources extends DB_Manager
{
    protected static $table = 'resources';
    protected static $primary = 'id';

    /**
     * @var ?array<array{int, int}> [location id, resource type] of every row, read once per request:
     * each storage card asks for its own when built
     */
    private static ?array $cache = null;

    /** Call after anything else changed the table. */
    public static function forget(): void
    {
        self::$cache = null;
    }

    public static function replaceRows(array $rows): void
    {
        parent::replaceRows($rows);
        self::forget();
    }

    public static function place(int $locationId, array $resources): void
    {
        $values = [];
        foreach ($resources as $resource) {
            $values[] = [
                'location_id' => $locationId,
                'type' => $resource,
            ];
        }
        self::DB()
            ->multipleInsert(['location_id', 'type'])
            ->values($values);
        self::forget();
    }

    public static function add(int $locationId, int $resource): void
    {
        self::DB()
            ->insert(['location_id' => $locationId, 'type' => $resource]);
        self::forget();
    }

    /** @return int[] */
    public static function get(int $locationId): array
    {
        return self::getMultiple([$locationId]);
    }

    /** @return int[] */
    public static function getMultiple(array $ids): array
    {
        self::$cache ??= array_map(
            fn(array $row) => [(int) $row['location_id'], (int) $row['type']],
            array_values(self::rawRows()),
        );
        $wanted = array_flip($ids);

        return array_column(
            array_filter(self::$cache, fn(array $row) => isset($wanted[$row[0]])),
            1,
        );
    }

    public static function delete(int $locationId, int $resource): void
    {
        self::DB()
            ->deleteSingle()
            ->where('location_id', $locationId)
            ->where('type', $resource)
            ->run();
        self::forget();
    }

    public static function deleteAll(int $locationId): void
    
    {
        self::DB()
            ->delete()
            ->where('location_id', $locationId)
            ->run();
        self::forget();
    }

    public static function getLocationIdsByResource(int $resource): array
    {
        return array_unique(
            self::DB()
                ->select(['location_id'])
                ->where('type', $resource)
                ->get()
                ->map(function ($resource) {
                    return (int) $resource['location_id'];
                })
                ->toArray()
        );
    }

    public static function getJokerFor($resource)
    {
        $jokers = [
            RESOURCE_FUEL => RESOURCE_AMMO,
            RESOURCE_GUN => RESOURCE_AMMO,
            RESOURCE_IRON => RESOURCE_AMMO,
            RESOURCE_BRICK => RESOURCE_AMMO,
            RESOURCE_ARROW_GREY => RESOURCE_ARROW_UNIVERSAL,
            RESOURCE_ARROW_RED => RESOURCE_ARROW_UNIVERSAL,
            RESOURCE_ARROW_BLUE => RESOURCE_ARROW_UNIVERSAL,
        ];
        return $jokers[$resource] ?? null;
    }
}
