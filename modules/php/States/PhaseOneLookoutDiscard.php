<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;

class PhaseOneLookoutDiscard extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_ONE_LOOKOUT_DISCARD,
            type: StateType::GAME,
            name: 'phaseOneLookoutDiscard',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        $leftoverLocations = Locations::getInLocation(LOCATION_LOOKOUT);
        // With the deck and the discard pile run out, every card drawn may have been chosen
        if ($leftoverLocations->empty()) {
            Stack::finishState();
            return;
        }
        if ($leftoverLocations->count() !== 1) {
            throw new VisibleSystemException('Incorrect leftover locations amount: ' . $leftoverLocations->count());
        }
        Locations::move($leftoverLocations->getIds(), LOCATION_DISCARD);
        Notifications::locationDiscarded(Players::getActive(), $leftoverLocations->first());
        Stack::finishState();
    }
}
