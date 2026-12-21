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

class PhaseOneLookoutDraw extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_ONE_LOOKOUT_DRAW,
            type: StateType::GAME,
            name: 'phaseOneLookoutDraw',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        $amount = Stack::getCtx()['amount'];
        if (Locations::pickForLocation($amount, LOCATION_DECK, LOCATION_LOOKOUT)->empty()) {
            Notifications::message(clienttranslate('There are no Locations left to draw for the Lookout'));
        }
        Stack::finishState();
    }
}
