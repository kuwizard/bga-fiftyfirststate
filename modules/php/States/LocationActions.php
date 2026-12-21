<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\LocationRules;
use Bga\Games\Fiftyfirststate\Game;

class LocationActions extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_LOCATION_ACTIONS,
            type: StateType::ACTIVE_PLAYER,
            name: 'locationActions',
            description: clienttranslate('${actplayer} must choose what to do with a location'),
            descriptionMyTurn: clienttranslate('${you} must choose what to do with the chosen location'),
        );
    }

    public function getArgs(): array
    {
        $location = LocationRules::getFromCtx();
        return [
            'id' => null,
            'actions' => [],
            '_private' => ['active' => [
                'id' => $location->getId(),
                'actions' => Players::getActive()->getAvailableLocationActions($location),
            ]],
            'locationActionsLexemes' => [
                LOCATION_ACTION_RAZE => clienttranslate('Raze'),
                LOCATION_ACTION_DEAL => clienttranslate('Make a deal'),
                LOCATION_ACTION_BUILD => clienttranslate('Build'),
            ],
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actLocationRaze(): void
    {
        Snapshots::take();
        $location = LocationRules::getFromCtx();
        LocationRules::razeBuildDealCommon($location, RESOURCE_ARROW_RED, LOCATION_ACTION_RAZE, 'getSpoils');
    }

    #[PossibleAction]
    public function actLocationDeal(): void
    {
        Snapshots::take();
        $location = LocationRules::getFromCtx();
        LocationRules::razeBuildDealCommon($location, RESOURCE_ARROW_BLUE, LOCATION_ACTION_DEAL, 'getDeals');
    }

    #[PossibleAction]
    public function actLocationBuild(): void
    {
        Snapshots::take();
        $location = LocationRules::getFromCtx();
        LocationRules::razeBuildDealCommon($location, RESOURCE_ARROW_GREY, LOCATION_ACTION_BUILD);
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
