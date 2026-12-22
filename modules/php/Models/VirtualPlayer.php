<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\GameOptions;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;

/**
 * The solo opponent (RB p.13). Not a BGA player: it has no row in `player`, its Locations lie on the
 * board of VIRTUAL_PLAYER_ID and the rest is in Globals. It has no hand, Goods, Deals or faction board.
 */
class VirtualPlayer
{
    /** As BGA's player colors, without the `#`. Black: no faction has it */
    private const COLOR = '000000';

    /** RB p.13 */
    private const CONNECTION_VP = 2;

    private const PILES = [
        'attack' => LOCATION_VP_ATTACK,
        'merchant' => LOCATION_VP_MERCHANT,
        'development' => LOCATION_VP_DEVELOPMENT,
    ];

    public static function setupNewGame(): void
    {
        Globals::setVpScore(0);
        self::resetForNewRound();
    }

    public static function resetForNewRound(): void
    {
        Globals::setVpPassed(false);
        Globals::setVpMode(VP_MODE_CONNECTIONS);
        Globals::setVpAttempts(0);
        Globals::setVpSuccess(false);
    }

    public static function getName(): string
    {
        return clienttranslate('Virtual Player');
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

    /** RB p.13, step 7, and p.15 for New York: how many cards it draws at the end of the Lookout */
    public static function getLookoutDraw(): int
    {
        return GameOptions::getSoloOpponent() === SOLO_NEW_YORK ? 2 : 1;
    }

    /** RB p.13, steps 4 and 6: one of the Lookout cards at random, or the last one */
    public static function takeFromLookout(): void
    {
        $ids = array_values(Locations::getInLocation(LOCATION_LOOKOUT)->getIds());
        // With the deck and the discard pile run out, the player may have taken the last card
        if ($ids === []) {
            return;
        }
        $id = $ids[bga_rand(0, count($ids) - 1)];
        Locations::move($id, [LOCATION_BOARD, VIRTUAL_PLAYER_ID]);
        Notifications::virtualPlayerGetsLocation(Locations::get($id), 'lookout', count($ids) > 1);
    }

    public static function takeFromDeck(int $amount): void
    {
        // One by one: a reshuffle in between is told in its place
        for ($i = 0; $i < $amount; $i++) {
            $location = Locations::pickOneForLocation(LOCATION_DECK, [LOCATION_BOARD, VIRTUAL_PLAYER_ID]);
            if ($location === null) {
                return;
            }
            Notifications::virtualPlayerGetsLocation($location, 'deck');
        }
    }

    /** Its turn in the Action phase, RB p.13. It is not asked for one once it has passed. */
    public static function takeTurn(): void
    {
        // "once you pass [...] the Virtual Player passes on his next Action", Connections left or not
        if (Players::isAllPassed()) {
            self::pass();
            return;
        }
        if (Globals::getVpMode() === VP_MODE_CONNECTIONS) {
            if (self::claimConnection()) {
                return;
            }
            Globals::setVpMode(VP_MODE_RAZE);
        }
        // TODO S1 commit 5: the attack. Until then its turn does nothing
    }

    private static function pass(): void
    {
        Globals::setVpMode(VP_MODE_PASS);
        Globals::setVpPassed(true);
        Notifications::virtualPlayerPassed();
    }

    /** @return bool false when there is none left to claim */
    private static function claimConnection(): bool
    {
        $ids = array_values(Connections::getBothAvailable()->getIds());
        if ($ids === []) {
            return false;
        }
        $id = $ids[bga_rand(0, count($ids) - 1)];
        Connections::discard($id);
        Globals::incVpScore(self::CONNECTION_VP);
        Notifications::virtualPlayerClaimsConnection($id, Connections::getDeckName($id), self::CONNECTION_VP, count($ids) > 1);
        return true;
    }

    public static function getUiData(): array
    {
        return [
            'id' => VIRTUAL_PLAYER_ID,
            'name' => self::getName(),
            'color' => self::COLOR,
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
