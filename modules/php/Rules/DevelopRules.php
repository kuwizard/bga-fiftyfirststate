<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;

class DevelopRules
{
    public static function getLocationsAvailableToDevelop(int $resource): Collection
    {
        $player = Players::getActive();
        $board = $player->getBoard(true);
        $isRuins = !$board->filter(function (Location $location) {
            return $location->isRuined();
        })->empty();
        $isVoidIconOnBoard = !$board->filter(function (Location $location) {
            return in_array(ICON_VOID, $location->getIcons());
        })->empty();
        if ($resource === RESOURCE_DEVELOPMENT || $isRuins || $isVoidIconOnBoard) {
            $possibleHandLocations = $player->getHand();
        } else {
            $possibleHandLocations = $player->getHand()->filter(function (Location $location) use ($board) {
                $iconsOnBoard = array_merge(
                    ...$board->map(function (Location $location) {
                    return $location->getIcons();
                })->toArray()
                );
                $locationIsVoid = in_array(ICON_VOID, $location->getIcons());
                return !empty(array_intersect($location->getIcons(), $iconsOnBoard)) || $locationIsVoid;
            });
        }
        return $possibleHandLocations;
    }

    /** What the Action phase offers to Develop with, by resource. */
    public static function whatCanBeUsedForDevel(Player $player): array
    {
        $locationsToDevelopWithBrick = self::getLocationsAvailableToDevelop(RESOURCE_BRICK);
        return [
            'brick' => !$locationsToDevelopWithBrick->empty() && $player->getResource(RESOURCE_BRICK, false) >= 1,
            'development' => $player->getResource(RESOURCE_DEVELOPMENT, false) >= 1
                && !self::getLocationsAvailableToDevelop(RESOURCE_DEVELOPMENT)->empty(),
            'ammo' => !$locationsToDevelopWithBrick->empty()
                && $player->getResource(RESOURCE_AMMO, false) >= 1
                && $player->getResource(RESOURCE_BRICK, false) === 0,
        ];
    }

    /** @return array<int, bool> each id with whether the player must confirm drawing a card */
    public static function getMapWithCardConfirmation(array $ids, bool $confirmation): array
    {
        $idsMapped = [];
        foreach ($ids as $id) {
            $idsMapped[$id] = $confirmation;
        }
        return $idsMapped;
    }
}
