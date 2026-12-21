<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;

/**
 * What the State's Features do when a Build or Develop brings a Type it did not have (`[H9]`).
 * A card does not react to its own arrival (`[H13]`).
 */
class NewTypeRules
{
    /** @return int[] what was gained without asking */
    public static function apply(Player $player, Location $built): array
    {
        $gained = [];
        if ($player->bringsNewType($built)) {
            foreach ($player->getAllPassiveLocations() as $passive) {
                if ($passive->getId() !== $built->getId()) {
                    array_push($gained, ...$passive->activatePassiveAbility($player, LOCATION_ACTION_NEW_TYPE));
                }
            }
        }

        return $gained;
    }

    /** Puts the gains the player picks on top of the Stack. */
    public static function offerGains(Player $player, Location $built): void
    {
        if (!$player->bringsNewType($built)) {
            return;
        }
        foreach ($player->getAllPassiveLocations() as $passive) {
            if ($passive->getId() !== $built->getId() && $passive->getGainsOnNewType() !== []) {
                Stack::insertOnTop(
                    ST_CHOOSE_GAIN,
                    ['source' => $passive->getId(), 'gains' => $passive->getGainsOnNewType()],
                );
            }
        }
    }
}
