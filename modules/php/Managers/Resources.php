<?php

namespace Bga\Games\Fiftyfirststate\Managers;

use Bga\Games\Fiftyfirststate\Helpers\DB_Manager;

class Resources extends DB_Manager
{
    protected static $table = 'resources';
    protected static $primary = 'id';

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
    }

    public static function add(int $locationId, int $resource): void
    {
        self::DB()
            ->insert(['location_id' => $locationId, 'type' => $resource]);
    }

    /** @return int[] */
    public static function get(int $locationId): array
    {
        return self::DB()
            ->select(['type'])
            ->where('location_id', $locationId)
            ->get()
            ->map(function ($resource) {
                return (int) $resource['type'];
            })
            ->toArray();
    }

    public static function getMultiple(array $ids): array
    {
        return self::DB()
            ->select(['type'])
            ->whereIn('location_id', $ids)
            ->get()
            ->map(function ($resource) {
                return (int) $resource['type'];
            })
            ->toArray();
    }

    public static function delete(int $locationId, int $resource): void
    {
        self::DB()
            ->deleteSingle()
            ->where('location_id', $locationId)
            ->where('type', $resource)
            ->run();
    }

    public static function deleteAll(int $locationId): void
    
    {
        self::DB()
            ->delete()
            ->where('location_id', $locationId)
            ->run();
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
