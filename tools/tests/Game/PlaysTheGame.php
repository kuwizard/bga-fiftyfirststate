<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;

/**
 * Drives the real game: sets a table up, arranges cards and Goods through the game's own managers,
 * sends actions and reads the table back.
 */
trait PlaysTheGame
{
    private const A = 2001;
    private const B = 2002;
    private const C = 2003;
    private const D = 2004;

    private const MAX_ANSWERS = 500;

    private Harness $h;

    protected function tearDown(): void
    {
        if (isset($this->h)) {
            $this->h->dropTable();
        }
    }

    // ── Setting up ───────────────────────────────────────────────────────────

    /** @param string $stopAt name of the first state to leave unanswered */
    private function startGame(
        int $players,
        int $option = NEW_ERA,
        int $seed = 1,
        string $stopAt = 'phaseOneLookoutChoose',
        string $environment = 'prod',
        ?int $opponent = null,
    ): Harness {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Fiftyfirststate', $environment);
        Watch::over($this->h, $this->playerIds($players));
        $this->h->createTable($this->playerIds($players), [OPT_EXPANSION => $option] + ($opponent === null ? [] : [OPT_SOLO => $opponent]), $seed);
        $this->answerUntil($stopAt);

        return $this->h;
    }

    /** One player against the Virtual Player. */
    private function startSolo(int $opponent = SOLO_STANDARD, int $option = NEW_ERA, int $seed = 1, string $stopAt = 'phaseOneLookoutChoose'): Harness
    {
        return $this->startGame(1, $option, $seed, $stopAt, opponent: $opponent);
    }

    /** @return list<int> in table order */
    private function playerIds(int $players): array
    {
        return array_slice([self::A, self::B, self::C, self::D], 0, $players);
    }

    /** The plainest answer to every prompt until `$stateName`. */
    private function answerUntil(string $stateName): void
    {
        for ($i = 0; $i < self::MAX_ANSWERS; $i++) {
            $state = $this->state();
            if ($state === $stateName) {
                return;
            }
            match ($state) {
                'chooseFaction' => $this->actAsEachActive(fn(int $pId) => $this->actAs($pId, 'actIDontCare')),
                'discardCardsGameStart' => $this->actAsEachActive(
                    fn(int $pId) => $this->actAs($pId, 'actDiscardCardsGameStart', [
                        'locationsIds' => implode(';', array_slice($this->hand($pId), 0, 2)),
                    ])
                ),
                'phaseOneLookoutChoose' => $this->actAs($this->active(), 'actChooseCardLookout', ['id' => $this->lookout()[0]]),
                'confirmTurnEnd' => $this->actAs($this->active(), 'actConfirmTurnEnd'),
                'phaseThreeAction' => $this->actAs($this->active(), 'actActionPass'),
                'chooseResourceSource' => $this->payFromFirstSource(),
                'chooseResourceToStore' => $this->actAs($this->active(), 'actPassStoringResource'),
                'activateSecondTime', 'activateSpendWorkersAgain' => $this->actAs($this->active(), 'actDoNotActivateAgain'),
                default => throw new \LogicException("answerUntil('{$stateName}'): no plain answer for {$state}"),
            };
        }
        throw new \LogicException("answerUntil('{$stateName}'): still at {$this->state()}");
    }

    private function actAsEachActive(\Closure $answer): void
    {
        $active = $this->h->read(fn(Game $game) => array_map('intval', $game->gamestate->getActivePlayerList()));
        foreach ($active as $pId) {
            $answer($pId);
        }
    }

    /** Lookout skipped, Production run, `$activePId` first player and on their Action turn. */
    private function toActionPhase(int $activePId): void
    {
        if ($this->state() !== 'phaseOneLookoutChoose') {
            throw new \LogicException("toActionPhase() starts from the Lookout, not {$this->state()}");
        }
        $this->h->arrange(function () use ($activePId): void {
            Locations::moveAllInLocation(LOCATION_LOOKOUT, LOCATION_DISCARD);
            Globals::setFirstPlayerId($activePId);
            Stack::setup([ST_PHASE_TWO_PRODUCTION, ST_PHASE_THREE_ACTION, ST_PHASE_FOUR_CLEANUP, ST_NEXT_ROUND]);
            Stack::finishState();
        });
    }

    // ── Arrangers ────────────────────────────────────────────────────────────

    /** From `$activePId`'s Action turn to a Wreck pick, as `debug_wreck` but on a table of either environment. */
    private function toWreckPick(string ...$picks): void
    {
        $this->h->arrange(function () use ($picks): void {
            Stack::insertOnTop(ST_PHASE_THREE_ACTION);
            Stack::insertOnTopAndFinish(ST_CHOOSE_WRECK_TARGET, ['picks' => $picks]);
        });
    }

    /**
     * In an Action turn the arranged table becomes the turn's start, so "Reset turn" comes back to it.
     */
    private function arranged(\Closure $arrange): void
    {
        $this->h->arrange(function (Game $game) use ($arrange): void {
            $arrange();
            if ($game->gamestate->state()['name'] === 'phaseThreeAction') {
                Snapshots::savepoint();
            }
        });
    }

    /** Solo: as if every Connection of the round were taken, so its next turn is the first attack, or the first one of another `VP_MODE_*`. */
    private function virtualPlayerAttacks(string $mode = VP_MODE_RAZE): void
    {
        $this->arranged(fn() => Globals::setVpMode($mode));
    }

    /** Solo: both scores, below the 25 VP that end the game. */
    private function soloScores(int $score, int $virtualScore): void
    {
        $this->arranged(function () use ($score, $virtualScore): void {
            $player = Players::get(self::A);
            $player->increaseResource(RESOURCE_VP, $score - $player->getScore());
            Globals::setVpScore($virtualScore);
        });
    }

    private function putWreckage(int $locationId, int $position): void
    {
        $this->arranged(fn() => Locations::get($locationId)->wreck($position));
    }

    /** @param array<string, int> $goods added to what the player has, by name: `['fuel' => 2]` */
    private function giveGoods(int $pId, array $goods): void
    {
        $this->arranged(function () use ($pId, $goods): void {
            $player = Players::get($pId);
            foreach ($goods as $name => $amount) {
                $type = ResourcesHelper::getResourceType($name);
                if (!in_array($type, ALL_RESOURCES_LIST, true)) {
                    throw new \LogicException("'{$name}' is not Goods a player holds");
                }
                $player->increaseResource($type, $amount);
            }
        });
    }

    private function toHand(int $pId, string $card): int
    {
        return $this->take($card, [LOCATION_HAND, $pId]);
    }

    private function toDeal(int $pId, string $card): int
    {
        return $this->take($card, [LOCATION_DEALS, $pId]);
    }

    /** Straight onto the board: no production, building bonus or placed Goods. */
    private function build(int $pId, string $card, bool $ruined = false, bool $defended = false): int
    {
        $id = $this->take($card, [LOCATION_BOARD, $pId]);
        $this->arranged(function () use ($id, $ruined, $defended): void {
            if ($ruined) {
                Locations::ruin(Locations::get($id));
            }
            if ($defended) {
                Locations::addDefence($id);
            }
        });

        return $id;
    }

    /** @param list<string> $cards the next cards drawn, first one first */
    private function deckTop(array $cards): void
    {
        $this->arranged(function () use ($cards): void {
            $ids = [];
            foreach ($cards as $card) {
                $ids[] = $this->findCard($card, $ids);
            }
            foreach (array_reverse($ids) as $id) {
                Locations::insertOnTop($id, LOCATION_DECK);
            }
        });
    }

    /** A faction another player holds is swapped with them. */
    private function setFaction(int $pId, int $faction, int $side = 1): void
    {
        $this->arranged(function () use ($pId, $faction, $side): void {
            $player = Players::get($pId);
            $old = $player->getFaction();
            if ($faction !== $old) {
                $holder = Players::getAll()->filter(fn($other) => $other->getFaction() === $faction)->first();
                if ($holder !== null) {
                    $holder->setFaction($old, (int) $holder->getFactionSide());
                }
                $player->setFaction($faction, $side);
                if ($holder === null) {
                    Factions::DB()->delete()->where('faction', $old)->run();
                    Factions::setupNewGame([Players::get($pId)]);
                }
            } else {
                $player->setFaction($faction, $side);
            }
            Game::get()->reloadPlayersBasicInfos();
        });
    }

    private function take(string $card, array $location): int
    {
        $id = 0;
        $this->arranged(function () use ($card, $location, &$id): void {
            $alreadyThere = array_values(Locations::getInLocation($location)->getIds());
            $id = $this->findCard($card, $alreadyThere);
            Locations::move($id, $location);
        });

        return $id;
    }

    /**
     * A copy from the deck or discard pile first, then one already dealt. Inside a request only.
     *
     * @param list<int> $except
     */
    private function findCard(string $card, array $except = []): int
    {
        foreach ([LOCATION_DECK, LOCATION_DISCARD] as $location) {
            foreach (Locations::getInLocation($location) as $candidate) {
                if ($candidate->getType() === $card && !in_array($candidate->getId(), $except, true)) {
                    return $candidate->getId();
                }
            }
        }
        foreach (Locations::getAll() as $candidate) {
            if ($candidate->getType() === $card && !in_array($candidate->getId(), $except, true)) {
                return $candidate->getId();
            }
        }
        throw new \LogicException("No unused copy of '{$card}' left");
    }

    // ── Actions ──────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $args */
    private function actAs(int $pId, string $action, array $args = []): array
    {
        return $this->h->act($pId, $action, $args);
    }

    /** @param array<string, mixed> $args */
    private function assertActionRefused(int $pId, string $action, array $args, string $message): void
    {
        try {
            $this->actAs($pId, $action, $args);
        } catch (\Throwable $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("{$action} was accepted: " . json_encode($args));
    }

    /** Builds a Location the player holds, paying from the first legal source, and ends the turn. */
    private function buildFromHand(int $pId, string $card): int
    {
        return $this->useLocationFromHand($pId, $card, 'actLocationBuild');
    }

    /** Uses a Build, Deal or Raze action on a held Location, pays from the first legal source and ends the turn. */
    private function useLocationFromHand(int $pId, string $card, string $action): int
    {
        $ids = array_values(array_filter($this->hand($pId), fn(int $id) => $this->cardType($id) === $card));
        if ($ids === []) {
            throw new \LogicException("Player {$pId} holds no '{$card}'");
        }
        $this->actAs($pId, 'actUseLocation', ['id' => $ids[0]]);
        $this->actAs($pId, $action);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        // An action that draws cards ends the turn by itself
        if ($this->state() === 'confirmTurnEnd') {
            $this->actAs($pId, 'actConfirmTurnEnd');
        }

        return $ids[0];
    }

    /** What a click on the first source the client offers sends. */
    private function payFromFirstSource(): void
    {
        $pId = $this->active();
        $sources = $this->h->loadPage($pId)['args']['sources'];
        $id = match (true) {
            isset($sources['faction']) => 0,
            isset($sources['joker']) => $sources['joker'],
            isset($sources['locations']) => $sources['locations'][0]['id'],
            default => array_values($sources['locationsWithJoker'])[0]['id'],
        };
        $this->actAs($pId, 'actChooseSource', ['id' => $id]);
    }

    // ── Readers ──────────────────────────────────────────────────────────────

    private function state(): string
    {
        return $this->h->read(fn(Game $game): string => $game->gamestate->state()['name']);
    }

    private function active(): int
    {
        return $this->h->activePlayerId();
    }

    private function stack(): array
    {
        return $this->h->read(fn() => Globals::getStack());
    }

    /** @return array<string, int> what the player holds, Goods stored on Locations not included */
    private function goods(int $pId): array
    {
        return $this->h->read(fn() => Players::get($pId)->getResourcesWithNames(ALL_RESOURCES_LIST));
    }

    private function score(int $pId): int
    {
        return $this->h->read(fn() => Players::get($pId)->getScore());
    }

    /** @return list<int> Location ids; Connections not included */
    private function hand(int $pId): array
    {
        return $this->cardsIn([LOCATION_HAND, $pId]);
    }

    /** @return list<int> Ruins included */
    private function board(int $pId): array
    {
        return $this->cardsIn([LOCATION_BOARD, $pId]);
    }

    /** @return list<int> */
    private function deals(int $pId): array
    {
        return $this->cardsIn([LOCATION_DEALS, $pId]);
    }

    /** @return list<int> */
    private function lookout(): array
    {
        return $this->cardsIn(LOCATION_LOOKOUT);
    }

    private function deckCount(): int
    {
        return $this->h->read(fn() => Locations::countInLocation(LOCATION_DECK));
    }

    private function cardType(int $id): string
    {
        return $this->h->read(fn() => Locations::get($id)->getType());
    }

    /** @return list<int> */
    private function cardsIn(string|array $location): array
    {
        return $this->h->read(fn() => array_values(Locations::getInLocation($location)->getIds()));
    }
}
