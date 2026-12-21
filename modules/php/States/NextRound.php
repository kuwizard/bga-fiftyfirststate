<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Rules\StorageRules;

class NextRound extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_NEXT_ROUND,
            type: StateType::GAME,
            name: 'nextRound',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        $firstPlayer = Globals::getFirstPlayerId();
        if ($firstPlayer === 0) {
            $nextPlayerId = Players::getFirstFirstPlayerId();
            // If for some reason Factions never called setupNewGame(), let's call it now (it might happen in debug only!)
            $playerFaction = Players::get($nextPlayerId)->getFaction();
            if (empty(Factions::getAllForFaction($playerFaction))) {
                Factions::setupNewGame(Players::getAll()->toArray());
            }
        } else {
            $nextPlayerId = Players::getNextId($firstPlayer);
        }
        Globals::setFirstPlayerId($nextPlayerId);
        Notifications::firstPlayerChanged(Players::get($nextPlayerId));

        $stack = [
            ST_PHASE_ONE_LOOKOUT_SETUP,
            ST_PHASE_TWO_PRODUCTION,
            ST_PHASE_THREE_ACTION,
            ST_PHASE_FOUR_CLEANUP,
            ST_NEXT_ROUND,
        ];

        if (Globals::isLastRound()) {
            $this->setTieBreakersAndVPForLocations();
            Globals::setLastRound(false);
            Notifications::removeLastRound();
            $stack = [$this->game->getBgaEnvironment() === 'studio' ? ST_STUDIO_GAME_OVER : ST_END_GAME];
        } else {
            Globals::incRoundNumber();
            Notifications::roundChanged(Globals::getRoundNumber());
            $this->gamestate->changeActivePlayer($nextPlayerId);
            $this->game->giveExtraTime($nextPlayerId);
        }
        Stack::setup($stack);
        Stack::finishState();
    }

    private function setTieBreakersAndVPForLocations()
    {
        /** @var Player $player */
        foreach (Players::getAll() as $player) {
            $resourcesCount = $player->getTotalResourcesCount();
            $resourcesCount = $resourcesCount + array_sum(array_values(StorageRules::getResourcesFromCards($player)));
            $locationsCount = $player->getBoard()->count();
            $player->setTieBreaker(intval($resourcesCount . str_pad((string) $locationsCount, 2, '0', STR_PAD_LEFT)));
            $totalAmount = $player->increaseResource(RESOURCE_VP, $locationsCount, true);
            Notifications::endOfGameVPGained($player, $locationsCount, $totalAmount);
            Stats::incPlayer($player, STAT_PLAYER_SCORE_LOCATIONS, $locationsCount);
            Stats::incPlayer($player, STAT_PLAYER_TOTAL_SCORE, $totalAmount);
        }
    }
}
