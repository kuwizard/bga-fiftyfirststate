<?php

namespace Bga\Games\Fiftyfirststate\Helpers;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;

class GameOptions
{
    public static function getExpansion()
    {
        return (int) Game::get()->getGameStateValue('expansion');
    }

    /** SOLO_*, never SOLO_RANDOM but the faction drawn for it. Only a 1-player table has it, see Players::isSolo() */
    public static function getSoloOpponent(): int
    {
        $option = self::getSoloOption();

        return $option === SOLO_RANDOM ? Globals::getVpRandomOpponent() : $option;
    }

    /** SOLO_*, as chosen at the table */
    public static function getSoloOption(): int
    {
        return (int) Game::get()->getGameStateValue('soloOpponent', SOLO_STANDARD);
    }
}
