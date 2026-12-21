<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Models\FeatureStorageMultiple;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\ResourceStorageOptionMulti;

class StorageRules
{
    /** @return int[] */
    public static function getPlayersAvailableResources(Player $player, ?Collection $nonFilledStorageLocations = null): array
    {
        $availableOptions = [];
        if (!$nonFilledStorageLocations) {
            $nonFilledStorageLocations = self::getAllNonFilledStorageLocations($player);
        }
        /** @var FeatureStorageMultiple $location */
        foreach ($nonFilledStorageLocations as $location) {
            $availableOptions = array_merge($availableOptions, $location->getResourcesOptionsNotFilled());
        }

        $availableResources = [];
        foreach ($availableOptions as $option) {
            /** @var ResourceStorageOptionMulti $option */
            $availableResources = array_merge($availableResources, $option->getResources());
        }
        return array_values(array_filter(array_unique($availableResources), function ($resource) use ($player) {
            return $player->getResource($resource) > 0;
        }));
    }

    public static function getAllNonFilledStorageLocations(Player $player): Collection
    {
        return $player->getBoard()->filter(function ($location) {
            return $location instanceof FeatureStorageMultiple &&
                !$location->isFullyFilled();
        });
    }

    public static function getFirstStorageLocationByResource(Player $player, int $resource): FeatureStorageMultiple
    {
        return $player->getBoard()->filter(function ($location) use ($resource) {
            return $location instanceof FeatureStorageMultiple
                && !$location->isFullyFilled()
                && $location->isCanStoreResource($resource);
        })->first();
    }
}
