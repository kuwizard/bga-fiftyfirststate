<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ActivateAgainRules;
use Bga\Games\Fiftyfirststate\Rules\WorkersRules;
use Bga\Games\Fiftyfirststate\Game;

class ActivateSpendWorkersAgain extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_ACTIVATE_SPEND_WORKERS_AGAIN,
            type: StateType::ACTIVE_PLAYER,
            name: 'activateSpendWorkersAgain',
            description: clienttranslate('${actplayer} may choose to activate the same faction action (spend 2 workers) again'),
            descriptionMyTurn: clienttranslate('Do ${you} want to activate the same faction action (spend 2 workers) again?'),
        );
    }

    public function getArgs(): array
    {
        return [
            'locationId' => Stack::getCtx()['locationId'] ?? null,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actActivateAgain(): void
    {
        Snapshots::take();
        WorkersRules::spendWorkers();
    }

    #[PossibleAction]
    public function actDoNotActivateAgain(): void
    {
        Snapshots::take();
        ActivateAgainRules::addConfirmIfNeeded();
        Stack::finishState();
    }

    public function zombie(int $playerId): void
    {
        ActivateAgainRules::forgetConfirm();
        Stack::finishState();
    }
}
