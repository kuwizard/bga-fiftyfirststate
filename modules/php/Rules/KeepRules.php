<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\Player;

/** Draw some Locations, keep 1 and discard the rest (Dead Zone Scout) */
class KeepRules
{
    public static function draw(Player $player, int $source, int $amount): void
    {
        $drawn = Locations::pickForLocation($amount, LOCATION_DECK, [LOCATION_KEEP, $player->getId()]);
        Notifications::deckChanged();
        if ($drawn->empty()) {
            Notifications::message(clienttranslate('There are no Locations left to draw'));

            return;
        }
        // The cards have been seen: "Reset turn" must not put them back
        Snapshots::savepoint();
        Stack::insertOnTop(ST_KEEP_ONE_CARD, ['source' => $source]);
    }
}
