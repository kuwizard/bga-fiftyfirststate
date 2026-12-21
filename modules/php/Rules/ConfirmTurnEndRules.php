<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Players;

class ConfirmTurnEndRules
{
    /** The args of Confirm Turn End; Discard Cards at the game start sends the same ones. */
    public static function args(): array
    {
        $player = Players::getActive();
        $showPassNextTurn = Stack::getCtx()['showPassNextTurn'] ?? true;
        return [
            'mayPlaceDefence' => $player ? $player->getResource(RESOURCE_DEFENCE) > 0 && $player->getBoard()->count() > 0 : null,
            'forceTimer' => Stack::getCtx()['forceTimer'] ?? false,
            'willPlayNextTurn' => $showPassNextTurn ? Globals::willPlayNextTurn() : null,
        ];
    }
}
