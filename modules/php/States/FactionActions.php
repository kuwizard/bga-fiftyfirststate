<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Game;

class FactionActions extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_FACTION_ACTIONS,
            type: StateType::ACTIVE_PLAYER,
            name: 'factionActions',
            description: clienttranslate('${actplayer} must choose a Faction action to activate'),
            descriptionMyTurn: clienttranslate('${you} must choose a Faction action to activate'),
        );
    }

    public function getArgs(): array
    {
        $actions = Players::getActive()->getAvailableFactionActions();
        $ctx = Stack::getCtx();
        $player = Players::getActive();
        if (isset($ctx['combined']) && $ctx['combined'] && $player->getResource(RESOURCE_WORKER, false) >= 2) {
            $spendWorkersAction = new Act([RESOURCE_WORKER, RESOURCE_WORKER], [RESOURCE_ANY_OF_MAIN_PLUS_CARD]);
            // 0, 1 and 2 might be faction actions, we don't want to conflict with them. Maybe new factions will have 3 or 4 as well...
            $actions[10] = $spendWorkersAction;
        }
        return [
            'actions' => $actions,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actFactionAct(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $availableActions = $player->getAvailableFactionActions();
        if (isset($availableActions[$id])) {
            /** @var Act $actionChosen */
            $actionChosen = $availableActions[$id];
            $actionChosen->activate($id + $player->getFaction());
            Factions::setAsUsed($player->getFaction(), $id);
            $this->game->giveExtraTime($player->getId());
            Stack::finishState();
        } else {
            throw new VisibleSystemException(
                'You\'re trying to activate an unavailable action. Please create a bug in this state so developer can investigate what happened!'
            );
        }
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actSpendWorkers(): void
    {
        $this->game->actSpendWorkers();
    }

    /** Undo is valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actUndo(): void
    {
        $this->game->actUndo();
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }
}
