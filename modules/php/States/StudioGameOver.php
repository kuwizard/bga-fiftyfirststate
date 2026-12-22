<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Game;

/** Studio only: a finished game stops here, so the table stays alive for debug_undo. */
class StudioGameOver extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_STUDIO_GAME_OVER,
            type: StateType::ACTIVE_PLAYER,
            name: 'studioGameOver',
            description: 'The game is over (Studio only)',
            descriptionMyTurn: 'The game is over (Studio only)',
        );
    }

    public function zombie(int $playerId): void
    {
        $this->gamestate->jumpToState(NextRound::getEndState());
    }
}
