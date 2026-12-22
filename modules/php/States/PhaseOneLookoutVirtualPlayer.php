<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;

/** Solo: the Virtual Player gets a card of the Lookout, or `fromDeck` cards from the deck */
class PhaseOneLookoutVirtualPlayer extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_ONE_LOOKOUT_VIRTUAL_PLAYER,
            type: StateType::GAME,
            name: 'phaseOneLookoutVirtualPlayer',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        $fromDeck = Stack::getCtx()['fromDeck'] ?? 0;
        if ($fromDeck > 0) {
            VirtualPlayer::takeFromDeck($fromDeck);
        } else {
            VirtualPlayer::takeFromLookout();
        }
        Stack::finishState();
    }
}
