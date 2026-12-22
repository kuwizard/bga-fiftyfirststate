<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\GameResult\GameResult;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use Bga\Games\Fiftyfirststate\Rules\SoloResult;

/** Ends a 1-player table: BGA would otherwise count any score above 0 as won, `[F6]`. The scoring is done by NextRound */
class SoloGameEnd extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_SOLO_GAME_END,
            type: StateType::GAME,
            name: 'soloGameEnd',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): GameResult
    {
        $score = Players::getAll()->first()->getScore();

        return GameResult::solo(score: $score, win: SoloResult::isWon($score, VirtualPlayer::getScore()));
    }
}
