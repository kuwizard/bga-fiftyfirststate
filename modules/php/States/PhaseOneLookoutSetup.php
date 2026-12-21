<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;

class PhaseOneLookoutSetup extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_ONE_LOOKOUT_SETUP,
            type: StateType::GAME,
            name: 'phaseOneLookoutSetup',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        Connections::flipForNewRound();
        Notifications::newConnections(Connections::getBothAvailable()->toArray());
        $firstPlayer = Players::get(Globals::getFirstPlayerId());
        $players = Players::getPlayerIdsSortedByNo($firstPlayer);
        Stack::insertOnTop(ST_PHASE_ONE_LOOKOUT_DISCARD);
        foreach (($players) as $pId) {
            Stack::insertOnTop(ST_PHASE_ONE_LOOKOUT_CHOOSE, ['pId' => $pId]);
        }
        Stack::insertOnTop(ST_PHASE_ONE_LOOKOUT_DRAW, ['amount' => count($players) + 1]);
        Stack::insertOnTop(ST_PHASE_ONE_LOOKOUT_DISCARD);
        foreach (array_reverse($players) as $pId) {
            Stack::insertOnTop(ST_PHASE_ONE_LOOKOUT_CHOOSE, ['pId' => $pId]);
        }
        Stack::insertOnTopAndFinish(ST_PHASE_ONE_LOOKOUT_DRAW, ['amount' => count($players) + 1]);
    }
}
