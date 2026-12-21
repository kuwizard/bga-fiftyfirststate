<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Game;

class SpendWorkers extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_SPEND_WORKERS,
            type: StateType::ACTIVE_PLAYER,
            name: 'spendWorkers',
            description: clienttranslate('${actplayer} must choose a resource to gain'),
            descriptionMyTurn: clienttranslate('${you} must choose a resource to gain'),
        );
    }

    #[PossibleAction]
    public function actGainResourceForWorkers(string $resourceName): void
    {
        Snapshots::take();
        $this->game->checkOffered($resourceName, ResourcesHelper::getResourceNames(
            [RESOURCE_FUEL, RESOURCE_GUN, RESOURCE_IRON, RESOURCE_BRICK, RESOURCE_CARD]
        ));
        $player = Players::getActive();
        $resource = ResourcesHelper::getResourceType($resourceName);
        Stats::getResourceForWorkers($player, $resource);
        Stack::insertOnTopAndFinish(ST_CREATE_RESOURCE_SOURCE_MAP, [
            'spend' => [RESOURCE_WORKER, RESOURCE_WORKER],
            'bonus' => [$resource],
            // 3 is a magic number for spending workers. 0-2 are for faction actions
            'activatorId' => $player->getFaction() + 3,
        ]);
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
