<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ActivateAgainRules;
use Bga\Games\Fiftyfirststate\Game;

class ActivateSecondTime extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_ACTIVATE_SECOND_TIME,
            type: StateType::ACTIVE_PLAYER,
            name: 'activateSecondTime',
            description: clienttranslate('${actplayer} may choose to activate the same location again'),
            descriptionMyTurn: clienttranslate('Do ${you} want to activate the same location again?'),
        );
    }

    public function getArgs(): array
    {
        return [
            'locationId' => Stack::getCtx()['locationId'] ?? null,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    public function onEnteringState(): void
    {
        // Happens when after first activation there's not enough resources to activate second time
        if (!in_array(Stack::getCtx()['locationId'], array_keys(Players::getActive()->getPlayableLocationsWithCardWarnings()))) {
            ActivateAgainRules::addConfirmIfNeeded();
            Stack::finishState();
        }
    }

    #[PossibleAction]
    public function actActivateAgain(): void
    {
        Snapshots::take();
        Locations::get(Stack::getCtx()['locationId'])->activate(Players::getActive());
        Stack::finishState();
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
