<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\GameOptions;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Rules\LocationRules;
use Bga\Games\Fiftyfirststate\Rules\VirtualAttack;

/**
 * The solo opponent (RB p.13). Not a BGA player: it has no row in `player`, its Locations lie on the
 * board of VIRTUAL_PLAYER_ID and the rest is in Globals. It has no hand, Goods, Deals or faction board.
 */
class VirtualPlayer
{
    /** As BGA's player colors, without the `#`, when it is of no faction: black, which no faction has */
    private const COLOR = '000000';

    /** RB p.13 */
    private const CONNECTION_VP = 2;

    /** RB p.13 */
    private const RAZE_VP = 2;

    /** RB p.13 */
    private const OPEN_PRODUCTION_VP = 1;

    /** RB p.15 */
    private const REBUILD_VP = 1;

    /** What SOLO_RANDOM draws from */
    private const FACTION_OPPONENTS = [SOLO_MUTANTS, SOLO_NEW_YORK, SOLO_MERCHANTS, SOLO_APPALACHIANS];

    /** Where the cards it reveals in each mode go */
    private const MODE_PILES = [
        VP_MODE_REBUILD => LOCATION_VP_DEVELOPMENT,
        VP_MODE_RAZE => LOCATION_VP_ATTACK,
        VP_MODE_MERCHANT => LOCATION_VP_MERCHANT,
    ];

    private const PILES = [
        'attack' => LOCATION_VP_ATTACK,
        'merchant' => LOCATION_VP_MERCHANT,
        'development' => LOCATION_VP_DEVELOPMENT,
    ];

    public static function setupNewGame(): void
    {
        if (GameOptions::getSoloOption() === SOLO_RANDOM) {
            Globals::setVpRandomOpponent(self::FACTION_OPPONENTS[bga_rand(0, count(self::FACTION_OPPONENTS) - 1)]);
        }
        Globals::setVpScore(0);
        self::resetForNewRound();
    }

    public static function resetForNewRound(): void
    {
        Globals::setVpPassed(false);
        Globals::setVpMode(VP_MODE_CONNECTIONS);
        Globals::setVpAttempts(0);
        Globals::setVpSuccess(false);
        Locations::resetActivatedTimes(self::getBoard()->getIds());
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

    public static function owns(int $locationId): bool
    {
        return in_array($locationId, self::getBoard()->getIds(), true);
    }

    /** What the player may Raze, use as Open Production or Wreck: nothing once it has passed (RB p.13, p.14) */
    public static function getReachableBoard(): Collection
    {
        return self::isPassed() ? new Collection() : self::getBoard();
    }

    /** RB p.13: "the Virtual Player gains 1 [VP] instead of a [worker]" */
    public static function gainFromOpenProduction(): void
    {
        Globals::incVpScore(self::OPEN_PRODUCTION_VP);
        Notifications::virtualPlayerScoreChanged();
        self::triggerEndOfGame();
    }

    /** RB p.14: "The game ends when either you or the Virtual Player reaches 25 Victory Points" */
    private static function triggerEndOfGame(): void
    {
        if (self::getScore() >= GLOBAL_END_OF_GAME_VP && !Globals::isLastRound()) {
            Globals::setLastRound(true);
            Notifications::virtualPlayerTriggersLastRound();
        }
    }

    /** RB p.14: 1 VP for each Location in its State, as for the player */
    public static function scoreLocations(): void
    {
        $count = self::getBoard()->count();
        Globals::incVpScore($count);
        Notifications::virtualPlayerEndOfGameVPGained($count);
    }

    /** RB p.13: "it is discarded. They don't keep the card as a Ruins nor gain Goods depicted in the Deal field." */
    public static function loseLocation(Location $location): void
    {
        Locations::discard([$location->getId()]);
        Locations::resetActivatedTimes([$location->getId()]);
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
            self::startMode(GameOptions::getSoloOpponent() === SOLO_APPALACHIANS ? VP_MODE_REBUILD : VP_MODE_RAZE);
        }
        // A success, or the last attempt, ends a mode: its next turn is the first of the next mode, or a pass
        if (Globals::isVpSuccess() || Globals::getVpAttempts() >= self::getMaxAttempts()) {
            $next = self::getNextMode();
            if ($next === null) {
                self::pass();
                return;
            }
            self::startMode($next);
        }
        $card = self::revealCard();
        // The deck and the discard pile have both run out: it has nothing to act with
        if ($card === null) {
            self::pass();
            return;
        }
        $mode = Globals::getVpMode();
        match ($mode) {
            VP_MODE_REBUILD => self::rebuild($card),
            VP_MODE_RAZE => self::attack($card),
            VP_MODE_MERCHANT => self::attackDeals($card),
            default => throw new VisibleSystemException("No card is revealed in the mode {$mode}"),
        };
    }

    private static function startMode(string $mode): void
    {
        self::discardPile();
        Globals::setVpMode($mode);
        Globals::setVpAttempts(0);
        Globals::setVpSuccess(false);
    }

    /** RB p.15 @return ?string null: it passes */
    private static function getNextMode(): ?string
    {
        return match (true) {
            Globals::getVpMode() === VP_MODE_REBUILD => VP_MODE_RAZE,
            // `[H15]`: only when every Raze attempt has failed
            Globals::getVpMode() === VP_MODE_RAZE
                && !Globals::isVpSuccess()
                && GameOptions::getSoloOpponent() === SOLO_MERCHANTS => VP_MODE_MERCHANT,
            default => null,
        };
    }

    /** Of the current mode: RB p.13, and p.15 for the Mutants */
    private static function getMaxAttempts(): int
    {
        return Globals::getVpMode() === VP_MODE_RAZE && GameOptions::getSoloOpponent() === SOLO_MUTANTS ? 5 : 3;
    }

    /** The next attempt's card, onto the pile of the current mode */
    private static function revealCard(): ?Location
    {
        $attempt = Globals::getVpAttempts() + 1;
        $card = Locations::pickOneForLocation(LOCATION_DECK, self::MODE_PILES[Globals::getVpMode()], $attempt);
        if ($card !== null) {
            Globals::setVpAttempts($attempt);
            $mode = Globals::getVpMode();
            $pile = array_search(self::MODE_PILES[$mode], self::PILES, true);
            Notifications::virtualPlayerRevealsCard($card, $mode, $pile, $attempt, self::getMaxAttempts());
        }

        return $card;
    }

    /** Appalachians, RB p.15 */
    private static function rebuild(Location $card): void
    {
        // `[H16]`: the whole pile counts, the card just revealed first
        $pile = [$card, ...Locations::getInLocation(LOCATION_VP_DEVELOPMENT)->toArray()];
        $match = VirtualAttack::findRebuildMatch($pile, self::getBoard()->toArray());
        if ($match === null) {
            Notifications::virtualPlayerFailsToRebuild();
            return;
        }
        Globals::setVpSuccess(true);
        Globals::incVpScore(self::REBUILD_VP);
        Notifications::virtualPlayerRebuilds($match, self::REBUILD_VP);
        self::triggerEndOfGame();
    }

    /** Merchants, RB p.15 */
    private static function attackDeals(Location $card): void
    {
        $player = Players::getActive();
        $deal = VirtualAttack::findMatchingDeal($card, $player->getDeals());
        if ($deal === null) {
            Notifications::virtualPlayerMissesDeals($player);
            return;
        }
        Globals::setVpSuccess(true);
        $discarded = Locations::discardByDeal($deal, $player->getId());
        Notifications::dealLostToVirtualPlayer($player, $discarded, $deal);
    }

    private static function attack(Location $attackCard): void
    {
        $player = Players::getActive();
        $targets = VirtualAttack::findTargets($attackCard, $player->getBoard()->toArray());
        if ($targets === []) {
            Notifications::virtualPlayerMisses($player);
            return;
        }
        Globals::setVpSuccess(true);
        // Tie-break 7, `[H18]`
        $target = $targets[bga_rand(0, count($targets) - 1)];
        if (count($targets) > 1) {
            Notifications::attackTargetPickedAtRandom($target);
        }
        // `[H20]`
        if ($target->hasPrintedShield()) {
            Notifications::printedShieldStopsVirtualPlayer($player, $target);
            return;
        }
        if ($target->isDefended()) {
            Locations::removeDefence($target->getId());
            Notifications::shieldStopsVirtualPlayer($player, $target);
            return;
        }
        self::raze($target, $player);
    }

    private static function raze(Location $location, Player $owner): void
    {
        LocationRules::giveDealAndRuin($location, $owner);
        Globals::incVpScore(self::RAZE_VP);
        Notifications::virtualPlayerRazes($owner, $location, self::RAZE_VP);
        Stats::incPlayer($owner, STAT_PLAYER_VICTIM_OF_RAZE);
        // A Deal of points may have brought the player to the end of the game
        if (Globals::getLastRoundNotify()) {
            Globals::setLastRoundNotify(false);
            Notifications::lastRound($owner);
        }
        self::triggerEndOfGame();
    }

    /** Of the current mode */
    private static function discardPile(): void
    {
        $pile = self::MODE_PILES[Globals::getVpMode()] ?? null;
        if ($pile === null) {
            return;
        }
        // In the order they were revealed, so the last one ends up on top
        $ids = array_values(Locations::getInLocation($pile, null, 'location_state')->getIds());
        if ($ids === []) {
            return;
        }
        Locations::discard($ids);
        Notifications::virtualPlayerDiscardsPile(Locations::get(end($ids)));
    }

    private static function pass(): void
    {
        self::discardPile();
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
        self::triggerEndOfGame();
        return true;
    }

    /** Null: of no faction. By the rules it uses no board (RB p.13): the client shows one, and its color */
    private static function getFaction(): ?int
    {
        return match (GameOptions::getSoloOpponent()) {
            SOLO_MUTANTS => FACTION_MUTANTS,
            SOLO_NEW_YORK => FACTION_NEW_YORK,
            SOLO_MERCHANTS => FACTION_MERCHANTS,
            SOLO_APPALACHIANS => FACTION_APPALACHIAN,
            default => null,
        };
    }

    public static function getUiData(): array
    {
        $faction = self::getFaction();

        return [
            'id' => VIRTUAL_PLAYER_ID,
            'name' => self::getName(),
            'color' => $faction === null ? self::COLOR : Player::getColorForFaction($faction),
            'opponent' => GameOptions::getSoloOpponent(),
            'faction' => $faction === null ? null : Players::getFactionUI($faction),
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
