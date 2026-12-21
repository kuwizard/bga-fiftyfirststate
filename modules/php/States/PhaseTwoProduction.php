<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Rules\StorageRules;
use Bga\Games\Fiftyfirststate\Rules\WreckageMove;

class PhaseTwoProduction extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_TWO_PRODUCTION,
            type: StateType::GAME,
            name: 'phaseTwoProduction',
        );
    }

    public function onEnteringState(): void
    {
        Notifications::message(clienttranslate('{highlight}Phase 2: Production'));
        /** @var Player $player */
        foreach (Players::getAll() as $player) {
            $resourcesFromCards = StorageRules::getResourcesFromCards($player, true);
            $factionProd = $player->getFactionProduction();
            $dealsProd = $player->getDeals();
            $prodLocations = $player->getProduction();
            $combinedResources = array_count_values(array_merge($factionProd, $dealsProd, $prodLocations));
            $player->increaseResources($combinedResources);
            $combinedPlusFromCards = array_unique(array_merge(array_keys($combinedResources), array_keys($resourcesFromCards)));
            Notifications::resourcesChanged($player, $player->getResourcesWithNames($combinedPlusFromCards));
            Notifications::locationsDrawn($player);
            Notifications::deckChanged();
            if (!empty($factionProd)) {
                Notifications::playerPhaseTwoProductionFaction($player, $factionProd);
            }
            if (!empty($prodLocations)) {
                Notifications::playerPhaseTwoProductionLocations($player, $prodLocations);
            }
            if (!empty($dealsProd)) {
                Notifications::playerPhaseTwoDeals($player, $dealsProd);
            }
            if (Globals::getLastRoundNotify()) {
                Globals::setLastRoundNotify(false);
                Notifications::lastRound($player);
            }
        }
        // After everybody's Production, in turn order: each owner of a card that moves Wreckage chooses
        $movers = [];
        foreach (Players::getPlayerIdsSortedByNo(Players::get(Globals::getFirstPlayerId())) as $pId) {
            $player = Players::get($pId);
            foreach ($player->getProductionLocations() as $location) {
                $movers[] = [$player, $location];
            }
        }
        // The last one offered goes to the bottom, and announces the next phase when it is done
        $offered = false;
        foreach (array_reverse($movers) as [$player, $location]) {
            if (WreckageMove::offerMove($player, $location, ['inProduction' => true, 'isLast' => !$offered])) {
                $offered = true;
            }
        }
        if (!$offered) {
            Notifications::actionPhaseStarted();
        }
        Stack::finishState();
    }
}
