<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ResourceSourceRules;
use Bga\Games\Fiftyfirststate\Game;

class ChooseDealToLose extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_DEAL_TO_LOSE,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseDealToLose',
            description: clienttranslate('${actplayer} must choose a deal to lose'),
            descriptionMyTurn: clienttranslate('${you} must choose a deal to lose'),
        );
    }

    public function getArgs(): array
    {
        $resourcesOnDeals = Players::getActive()->getDeals();
        return [
            'resources' => ResourcesHelper::getResourceNames(array_values(array_unique($resourcesOnDeals))),
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actChooseDeal(string $resourceName): void
    {
        Snapshots::take();
        $this->game->checkOffered($resourceName, $this->getArgs()['resources']);
        $player = Players::getActive();
        $discarded = Locations::discardByDeal(ResourcesHelper::getResourceType($resourceName), $player->getId());
        Notifications::dealDiscarded($player, $discarded, Locations::countInLocation(LOCATION_DISCARD), $resourceName);
        ResourceSourceRules::addAtomToContinueProcessResources(Stack::getCtx(), [$discarded], ['isDeal' => true]);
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
