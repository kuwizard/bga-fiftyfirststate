<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\Production;
use Bga\Games\Fiftyfirststate\Game;

class ActivateProduction extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_ACTIVATE_PRODUCTION,
            type: StateType::ACTIVE_PLAYER,
            name: 'activateProduction',
            description: clienttranslate('${actplayer} must choose a Production to activate'),
            descriptionMyTurn: clienttranslate('${you} must choose a Production to activate'),
        );
    }

    public function getArgs(): array
    {
        $args = [];
        $player = Players::getActive();
        /** @var Production $location */
        foreach ($player->getProductionLocations() as $location) {
            $args[$location->getId()] = in_array(RESOURCE_CARD, $location->getProduct($player));
        }
        return [
            'locations' => $args,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actActivateProduction(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        if (!in_array($id, $player->getProductionLocations()->getIds())) {
            throw new VisibleSystemException('Cannot activate a Production with id ' . $id);
        }
        /** @var Production $production */
        $production = Locations::get($id);
        $productionResources = $production->getProduct($player);
        $this->game->giveExtraTime($player->getId());
        Stack::insertOnTopAndFinish(
            ST_CREATE_RESOURCE_SOURCE_MAP,
            [
                'spend' => [RESOURCE_WORKER, RESOURCE_WORKER],
                'bonus' => $productionResources,
                'activatorId' => Stack::getCtx()['productionManagerId'],
            ]
        );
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
