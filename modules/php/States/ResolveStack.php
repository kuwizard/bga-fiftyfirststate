<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Game;

class ResolveStack extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_RESOLVE_STACK,
            type: StateType::GAME,
            name: 'resolveStack',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }
}
