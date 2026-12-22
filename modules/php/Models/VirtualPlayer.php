<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\GameOptions;
use Bga\Games\Fiftyfirststate\Managers\Locations;

/**
 * The solo opponent (RB p.13). Not a BGA player: it has no row in `player`, its Locations lie on the
 * board of VIRTUAL_PLAYER_ID and the rest is in Globals. It has no hand, Goods, Deals or faction board.
 */
class VirtualPlayer
{
    private const PILES = [
        'attack' => LOCATION_VP_ATTACK,
        'merchant' => LOCATION_VP_MERCHANT,
        'development' => LOCATION_VP_DEVELOPMENT,
    ];

    public static function setupNewGame(): void
    {
        Globals::setVpScore(0);
        Globals::setVpPassed(false);
        Globals::setVpMode(VP_MODE_CONNECTIONS);
        Globals::setVpAttempts(0);
        Globals::setVpSuccess(false);
    }

    public static function getScore(): int
    {
        return Globals::getVpScore();
    }

    public static function isPassed(): bool
    {
        return Globals::isVpPassed();
    }

    public static function getBoard(): Collection
    {
        return Locations::getBoard(VIRTUAL_PLAYER_ID);
    }

    public static function getUiData(): array
    {
        return [
            'opponent' => GameOptions::getSoloOpponent(),
            'score' => self::getScore(),
            'passed' => self::isPassed(),
            'locations' => Locations::getBoardUI(VIRTUAL_PLAYER_ID),
            'piles' => array_map(
                // In the order they were revealed
                fn(string $pile) => Locations::getInLocation($pile, null, 'location_state')->toArray(),
                self::PILES
            ),
        ];
    }
}
