<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;

/** What a player may do with a location (raze, deal, build, open production). Shared by several states, no state of its own. */
class LocationRules
{
    public static function getFromCtx(): Location
    {
        return Locations::get(Stack::getCtx()['locationId']);
    }

    public static function isCouldBeUsedAsOpenProd($location, $player): bool
    {
        $isOpenProd = $location instanceof Production && $location->isOpen();
        $workersAmount = $player->getResource(RESOURCE_WORKER, false);
        return $isOpenProd && $location->isActivatable() && $workersAmount > 0;
    }

    public static function mapLocationsWithCardGetting(array $locations, Player $player): array
    {
        $locationsMapped = [];
        foreach ($locations as $location) {
            $locationsMapped[$location->getId()] = (
                self::isOpenProdProducingCards($location, $player)
                xor self::razeReachableCardInSpoils($location, $player)
            );
        }
        return $locationsMapped;
    }

    public static function isOpenProdProducingCards(Location $location, Player $player)
    {
        return $location instanceof Production && in_array(RESOURCE_CARD, $location->getProduct($player));
    }

    public static function razeReachableCardInSpoils(Location $location, Player $player, bool $strictCheckForRaze = true)
    {
        $reachableAndGivesACard = $location->getDistance() <= $player->getResource(RESOURCE_ARROW_RED)
            && in_array(RESOURCE_CARD, $location->getSpoils());
        $playerGetsCardOnRaze = $player->isReceiveNewCardOnRaze();
        $locationCouldBeUsedAsOpenProd = self::isCouldBeUsedAsOpenProd($location, $player);
        $couldBeRazed = $player->getResource(RESOURCE_ARROW_RED, false, true) >= $location->getDefenceValue();
        if ($strictCheckForRaze) {
            $locationCouldOnlyBeRazed = !$locationCouldBeUsedAsOpenProd && $couldBeRazed;
            return $reachableAndGivesACard || ($playerGetsCardOnRaze && $locationCouldOnlyBeRazed);
        } else {
            return $reachableAndGivesACard || $playerGetsCardOnRaze;
        }
    }

    public static function razeOtherPlayersLocation(Location $location): void
    {
        Stack::insertOnTop(ST_CREATE_RESOURCE_SOURCE_MAP, [
            'spend' => array_fill(0, $location->getDefenceValue(), RESOURCE_ARROW_RED),
            'bonus' => $location->getSpoils(),
            'postActions' => ['type' => LOCATION_ACTION_RAZE_OTHER, 'id' => $location->getId()],
        ]);
    }

    /** What Razing a Location in a State does to its owner: the Goods of the Deal field, and Ruins (RB p.10) */
    public static function giveDealAndRuin(Location $location, Player $owner): void
    {
        $resourcesChanged = ResourcesHelper::increaseResourcesAfterAction($owner, $location->getDeals());
        if (in_array(RESOURCE_CARD, $location->getDeals())) {
            // Victim got a card: show it to them, otherwise it is invisible until reload
            Notifications::locationsDrawn($owner);
            Notifications::deckChanged();
        }
        Notifications::resourcesChanged($owner, $owner->getResourcesWithNames($resourcesChanged));
        $location->ruin();
        Locations::resetActivatedTimes([$location->getId()]);
    }

    public static function razeBuildDealCommon(
        Location $location,
        int $decrease,
        string $actionType,
        ?string $increase = null
    ): void {
        $game = Game::get();
        $game->checkOffered($actionType, array_keys(Players::getActive()->getAvailableLocationActions($location)));
        $bonus = $increase ? $location->{$increase}() : [];
        Stack::insertOnTop(ST_CREATE_RESOURCE_SOURCE_MAP, [
            'spend' => array_fill(0, $location->getDistance(), $decrease),
            'bonus' => $bonus,
            'postActions' => ['type' => $actionType, 'id' => $location->getId()],
        ]);
        $game->giveExtraTime(Players::getActiveId());
        Stack::finishState();
    }
}
