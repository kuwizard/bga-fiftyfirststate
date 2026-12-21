<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Resources;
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

    public static function getResourcesFromCards(Player $player, bool $sendNotification = false): array
    {
        $storageLocations = $player->getBoard()->filter(function ($location) {
            return $location instanceof FeatureStorageMultiple;
        });
        $resourcesFromCards = [];
        /** @var FeatureStorageMultiple $location */
        foreach ($storageLocations as $location) {
            $resources = $location->getResources();
            if (!empty($resources)) {
                ResourcesHelper::increaseResourcesAfterAction($player, $resources);
                Resources::deleteAll($location->getId());
                $resourcesToNotify = [];
                foreach (array_count_values($resources) as $resource => $amount) {
                    $resourcesFromCards[$resource] = ($resourcesFromCards[$resource] ?? 0) + $amount;
                    $resourcesToNotify[ResourcesHelper::getResourceName($resource)] = $amount;
                }
                if ($sendNotification) {
                    Notifications::playerGotResourcesFromStorage($player, $location, $resourcesToNotify);
                }
            }
        }
        return $resourcesFromCards;
    }
}
