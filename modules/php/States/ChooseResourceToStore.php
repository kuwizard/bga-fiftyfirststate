<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\StorageRules;

class ChooseResourceToStore extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_RESOURCE_TO_STORE,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseResourceToStore',
            description: clienttranslate('Other players must choose a resource to store'),
            descriptionMyTurn: clienttranslate('${you} must choose a resource to store'),
        );
    }

    public function getArgs(): array
    {
        $args = [];
        $player = Players::getActive();
        $nonZeroResources = StorageRules::getPlayersAvailableResources($player);
        $args[$player->getId()] = ResourcesHelper::getResourceNames($nonZeroResources);
        return [
            '_private' => $args,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actPassStoringResource(): void
    {
        Snapshots::take();
        Stack::insertOnTopAndFinish(ST_CONFIRM_TURN_END);
    }

    #[PossibleAction]
    public function actChooseResourceToStore(string $resourceName): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $this->game->checkOffered($resourceName, $this->getArgs()['_private'][$player->getId()]);
        $resource = ResourcesHelper::getResourceType($resourceName);
        $player->decreaseResource($resource);
        $notificationData = [$resourceName => $player->getResource($resource)];
        Notifications::resourcesChanged($player, $notificationData);
        $location = StorageRules::getFirstStorageLocationByResource($player, $resource);
        $location->addResource($resource);
        Notifications::resourcesPlacedOnLocation(
            $player,
            $location->getId(),
            ResourcesHelper::getResourceNames([$resource])
        );
        $nonFilledStorageLocations = StorageRules::getAllNonFilledStorageLocations($player);
        if (!empty(StorageRules::getPlayersAvailableResources($player, $nonFilledStorageLocations))) {
            Stack::insertOnTop(ST_CHOOSE_RESOURCE_TO_STORE, ['pId' => $player->getId()]);
        } else {
            Stack::insertOnTop(ST_CONFIRM_TURN_END, ['pId' => $player->getId()]);
        }
        Stack::finishState();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }
}
