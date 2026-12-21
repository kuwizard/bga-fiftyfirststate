<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Rules\ConfirmTurnEndRules;

class ConfirmTurnEnd extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CONFIRM_TURN_END,
            type: StateType::ACTIVE_PLAYER,
            name: 'confirmTurnEnd',
            description: clienttranslate('${actplayer} must confirm turn end'),
            descriptionMyTurn: clienttranslate('${you} must confirm turn end'),
        );
    }

    public function getArgs(): array
    {
        return ConfirmTurnEndRules::args();
    }

    public function onEnteringState(): void
    {
        Globals::setActionDone(true);
    }

    #[PossibleAction]
    public function actConfirmTurnEnd(): void
    {
        Globals::setActionDone(false);
        Stack::finishState();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actEnablePlaceDefenceState(): void
    {
        $this->game->actEnablePlaceDefenceState();
    }

    public function zombie(int $playerId): void
    {
        Globals::setActionDone(false);
        Stack::finishState();
    }
}
