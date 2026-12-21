<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Models\FeaturePassiveAbility;
use Bga\Games\Fiftyfirststate\Models\FeatureStorage;
use Bga\Games\Fiftyfirststate\Models\FeatureStorageSingle;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;

class ResourceSourceRules
{
    public static function getPlayerLocationsWithResource($resource, $player)
    {
        $locations = Resources::getLocationIdsByResource($resource);
        $playerLocations = $player->getBoard()->getIds();
        return array_values(array_map(function ($locationId) {
            return Locations::get($locationId);
        }, array_intersect($locations, $playerLocations)));
    }

    public static function getCommonChooseResourceData(array $ctx, array $sourcesRaw, array|null $processed): array
    {
        return [
            'bonus' => $ctx['bonus'],
            'postActions' => $ctx['postActions'] ?? null,
            'sourcesRaw' => $sourcesRaw,
            'processed' => $processed,
            'activatorId' => $ctx['activatorId'] ?? null,
            'isDeal' => $ctx['isDeal'] ?? null,
            'wrecks' => $ctx['wrecks'] ?? null,
            'wrecked' => $ctx['wrecked'] ?? null,
        ];
    }

    /** The Location these resources have just put on the board, if any */
    public static function getBuiltLocation(array $ctx): ?Location
    {
        return in_array($ctx['postActions']['type'] ?? null, [LOCATION_ACTION_BUILD, LOCATION_ACTION_DEVELOP])
            ? Locations::get($ctx['postActions']['id'])
            : null;
    }

    public static function gotNewLocations(array $ctx): bool
    {
        $location = isset($ctx['postActions']['id']) ? Locations::get($ctx['postActions']['id']) : null;
        return (isset($ctx['postActions']['type'])
                && in_array($ctx['postActions']['type'], [LOCATION_ACTION_BUILD, LOCATION_ACTION_DEVELOP])
                && $location
                && in_array(RESOURCE_CARD, $location->getBuildingBonus(Players::getActive())))
            || in_array(RESOURCE_CARD, $ctx['bonus']);
    }

    public static function addAtomToContinueProcessResources(array $ctx, array $newResource, array $additionalData = []): void
    {
        Stack::insertOnTopAndFinish(ST_CREATE_RESOURCE_SOURCE_MAP, [
            'bonus' => $ctx['bonus'],
            'postActions' => $ctx['postActions'],
            'spend' => empty($ctx['sourcesRaw']) ? [] : array_map('key', $ctx['sourcesRaw']),
            'processed' => array_merge($ctx['processed'], $newResource),
            'activatorId' => $ctx['activatorId'],
            'wrecks' => $ctx['wrecks'] ?? null,
            'wrecked' => $ctx['wrecked'] ?? null,
            ...$additionalData,
        ]);
    }

    // TODO: refactor this to mitigate difference between $sourceId and $resource as they seem to intersect thus confusing

    /**
     * @throws VisibleSystemException
     */
    public static function decreaseResource(int $sourceId, Player $player, int $resource, int|null $activatorId): void
    {
        if (in_array($sourceId, ALL_RESOURCES_LIST)) {
            $resource = $sourceId;
            $player->decreaseResource($sourceId);
            Notifications::resourcesChanged($player, $player->getResourcesWithNames([$sourceId]));
        } else if ($sourceId === 0) {
            $player->decreaseResource($resource);
            Notifications::resourcesChanged($player, $player->getResourcesWithNames([$resource]));
        } else {
            // Looks like $source is a card id
            $resourcesOnLocation = Resources::get($sourceId);
            if (!in_array($resource, $resourcesOnLocation)) {
                // Hmm, player must want to use a joker from this card
                $joker = Resources::getJokerFor($resource);
                if (!in_array($joker, $resourcesOnLocation)) {
                    throw new VisibleSystemException('Resource ' . $resource . ' not found on location ' . $sourceId);
                } else {
                    $resource = $joker;
                }
            }
            Resources::delete($sourceId, $resource);
            Notifications::resourcesLocationChanged($player, $sourceId, ResourcesHelper::getResourceName($resource));
        }
        if (!is_null($activatorId)) {
            if (self::isFactionAction($activatorId)) {
                $actionId = $activatorId - $player->getFaction();
                // We need to show a token from requirements there, not ammo
                $actionChosen = $player->getFactionActions()[$actionId];
                Notifications::resourcesSpentFaction($player, [$actionChosen->getSpendRequirementsUIRemoveCard()[0]], $actionId);
            } else if (!self::isWorkersAction($activatorId)) {
                Notifications::resourcesPlacedOnLocation($player, $activatorId, [ResourcesHelper::getResourceName($resource)]);
            }
        }
    }

    public static function isFactionAction(int $activatorId): bool
    {
        return $activatorId >= FACTION_NEW_YORK && $activatorId <= FACTION_MERCHANTS + 2 && $activatorId % 10 <= 2;
    }

    public static function isWorkersAction(int $activatorId): bool
    {
        return $activatorId >= FACTION_NEW_YORK && $activatorId <= FACTION_MERCHANTS + 3 && $activatorId % 10 === 3;
    }

    public static function postActions(Player $player, array $processed): bool
    {
        $ctx = Stack::getCtx();
        $resourcesChanged = [];
        $gotNewLocations = false;
        if (isset($ctx['postActions'])) {
            $type = $ctx['postActions']['type'];
            $locationId = $ctx['postActions']['id'];
            $location = Locations::get($locationId);
            switch ($type) {
                case LOCATION_ACTION_DEVELOP:
                    $oldLocationId = $ctx['postActions']['old'];
                    $oldLocation = Locations::get($oldLocationId);
                    $resourcesPlaced = $oldLocation instanceof FeatureStorage && $oldLocation->getResourcesAmount() > 0;
                    if ($resourcesPlaced) {
                        $resourcesFromOldLocation = ResourcesHelper::increaseResourcesAfterAction(
                            $player,
                            $oldLocation->getResources()
                        );
                        Resources::deleteAll($oldLocation->getId());
                        $resourcesChanged = array_merge($resourcesChanged, $resourcesFromOldLocation);
                    }
                    $player->discardSingle($oldLocationId);
                    Locations::move($locationId, [LOCATION_BOARD, $player->getId()]);
                    $oldLocation->unruin();
                    Locations::resetActivatedTimes([$oldLocation->getId()]);
                    Notifications::locationDiscarded($player, $oldLocation, $resourcesPlaced);
                    Notifications::locationBuilt($player, $location, $processed, $ctx['postActions']['resource'], $oldLocation);
                    $gotNewLocations = self::getProductionAfterBuildAndPlaceResources($location, $player);
                    $resourcesChanged[] = RESOURCE_CARD;
                    Stats::incPlayer($player, STAT_LOCATIONS_DEVELOPED);
                    break;
                case LOCATION_ACTION_RAZE:
                    Locations::move($location->getId(), LOCATION_DISCARD);
                    Notifications::locationRazed($player, $location, $processed);
                    $gotNewLocations = in_array(RESOURCE_CARD, $location->getSpoils());
                    $resourcesChanged[] = RESOURCE_CARD;
                    Stats::incPlayer($player, STAT_LOCATIONS_RAZED_FROM_HAND);
                    break;
                case LOCATION_ACTION_BUILD:
                    Notifications::locationBuilt($player, $location, $processed);
                    Locations::move($location->getId(), [LOCATION_BOARD, $player->getId()]);
                    $gotNewLocations = self::getProductionAfterBuildAndPlaceResources($location, $player);
                    $resourcesChanged[] = RESOURCE_CARD;
                    Stats::locationBuilt($player, $location);
                    break;
                case LOCATION_ACTION_DEAL:
                    if (count($location->getDeals()) > 1) {
                        throw new VisibleSystemException('More than 1 resource in deals, that should be impossible');
                    }
                    Locations::move($location->getId(), [LOCATION_DEALS, $player->getId()]);
                    Notifications::locationDealMade(
                        $player,
                        $location,
                        $processed
                    );
                    $gotNewLocations = in_array(RESOURCE_CARD, $location->getDeals());
                    $resourcesChanged[] = RESOURCE_CARD;
                    Stats::incPlayer($player, STAT_LOCATIONS_DEAL);
                    break;
                case LOCATION_ACTION_RAZE_OTHER:
                    $owner = Players::getOwner($location->getId());
                    $ownerResourcesChanged = ResourcesHelper::increaseResourcesAfterAction($owner, $location->getDeals());
                    if (in_array(RESOURCE_CARD, $location->getDeals())) {
                        // Victim got a card: show it to them, otherwise it is invisible until reload
                        Notifications::locationsDrawn($owner);
                        Notifications::deckChanged();
                    }
                    Notifications::resourcesChanged($owner, $owner->getResourcesWithNames($ownerResourcesChanged));
                    $location->ruin();
                    Locations::resetActivatedTimes([$location->getId()]);
                    $gotNewLocations = in_array(RESOURCE_CARD, $location->getSpoils());
                    Notifications::locationRuined($owner, $location, $player, $location->getDefenceValue());
                    Stats::incPlayer($player, STAT_LOCATIONS_RAZED_OPPONENTS);
                    Stats::incPlayer($owner, STAT_PLAYER_VICTIM_OF_RAZE);
                    break;
                default:
                    throw new VisibleSystemException('Unknown action ' . $type);
            }
            /** @var FeaturePassiveAbility $location */
            foreach ($player->getAllPassiveLocations() as $location) {
                if ($type === LOCATION_ACTION_RAZE_OTHER) {
                    $type = LOCATION_ACTION_RAZE;
                }
                $resourcesAdded = $location->activatePassiveAbility($player, $type);
                $resourcesChanged = array_merge($resourcesChanged, $resourcesAdded);
                if (in_array(RESOURCE_CARD, $resourcesAdded)) {
                    $gotNewLocations = true;
                }
            }
            if ($built = self::getBuiltLocation($ctx)) {
                $resourcesChanged = array_merge($resourcesChanged, NewTypeRules::apply($player, $built));
            }
        }
        if (isset($ctx['bonus']) && $ctx['bonus']) {
            /** @var int[] $bonuses */
            $bonuses = $ctx['bonus'];
            foreach (array_count_values($bonuses) as $bonus => $amount) {
                $player->increaseResource($bonus, $amount);
                $resourcesChanged[] = $bonus;
                if ($bonus === RESOURCE_CARD) {
                    $gotNewLocations = true;
                }
            }
        }
        if (isset($ctx['activatorId']) && $ctx['activatorId'] < FACTION_NEW_YORK) {
            Locations::get($ctx['activatorId'])->postActivation();
        }
        if (!empty($resourcesChanged)) {
            if ($gotNewLocations) {
                Notifications::locationsDrawn($player);
                Notifications::deckChanged();
            }
            Notifications::resourcesChanged($player, $player->getResourcesWithNames(array_unique($resourcesChanged)));
        }
        if (Globals::getLastRoundNotify()) {
            Globals::setLastRoundNotify(false);
            Notifications::lastRound($player);
        }

        return $gotNewLocations;
    }

    public static function getProductionAfterBuildAndPlaceResources($location, $player): bool
    {
        $resourcesChanged = [];
        // Gain resources (production or building bonus)
        if ($location instanceof Production || !empty($location->getBuildingBonus($player))) {
            if ($location instanceof Production) {
                $resourcesChanged = ResourcesHelper::increaseResourcesAfterAction(
                    $player,
                    $location->getProduct($player)
                );
            }
            Notifications::gotProductionAndOrBuildingBonuses(
                $player,
                $location,
                $location instanceof Production ? $location->getProduct($player) : [],
                $location->getBuildingBonus($player)
            );
            if (!empty($location->getBuildingBonus($player))) {
                $resourcesChangedAgain = ResourcesHelper::increaseResourcesAfterAction(
                    $player,
                    $location->getBuildingBonus($player)
                );
                $resourcesChanged = array_unique(array_merge($resourcesChanged, $resourcesChangedAgain));
            }
            Notifications::resourcesChanged($player, $player->getResourcesWithNames($resourcesChanged));
        }
        // Place resources on a card
        if ($location instanceof FeatureStorageSingle) {
            $location->placeResources();
            Notifications::resourcesPlacedOnLocation(
                $player,
                $location->getId(),
                $location->getResourcesUI(),
                $location
            );
        }
        return in_array(RESOURCE_CARD, $resourcesChanged);
    }
}
