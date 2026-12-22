<?php

namespace Bga\Games\Fiftyfirststate\Helpers;

use Bga\Games\Fiftyfirststate\Game;

class GameOptions
{
    public static function getExpansion()
    {
        return (int) Game::get()->getGameStateValue('expansion');
    }

    /** SOLO_*: only a 1-player table has it, see Players::isSolo() */
    public static function getSoloOpponent(): int
    {
        return (int) Game::get()->getGameStateValue('soloOpponent', SOLO_STANDARD);
    }
}
