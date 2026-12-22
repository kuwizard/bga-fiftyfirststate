<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;

/** Solo: the Virtual Player's turn, between two Action turns of the player. PhaseThreeAction queues it */
class VirtualPlayerTurn extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_VIRTUAL_PLAYER_TURN,
            type: StateType::GAME,
            name: 'virtualPlayerTurn',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        VirtualPlayer::takeTurn();
        Stack::finishState();
    }
}
