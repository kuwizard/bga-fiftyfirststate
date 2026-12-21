<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\StealRules;

class ChooseResourceToSteal extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_RESOURCE_TO_STEAL,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseResourceToSteal',
            description: clienttranslate('${actplayer} must choose a resource to take'),
            descriptionMyTurn: clienttranslate('${you} must choose a resource to take from ${player_name}'),
        );
    }

    public function getArgs(): array
    {
        $ctx = Stack::getCtx();
        if ($ctx['state'] === ST_CREATE_RESOURCE_SOURCE_MAP) {
            return [];
        }
        $victim = Players::get($ctx['victimId']);
        return [
            'playerId' => $victim->getId(),
            'player_name' => $victim->getName(),
            'resources' => array_values(
                ResourcesHelper::getResourceNames($victim->getResourcesNotZero($ctx['resourcesAllowed']))
            ),
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actChooseResourceToSteal(string $resourceName): void
    {
        Snapshots::take();
        $this->game->checkOffered($resourceName, $this->getArgs()['resources']);
        $ctx = Stack::getCtx();
        $victim = Players::get($ctx['victimId']);
        StealRules::stealResourceFromPlayer($victim, $resourceName, $ctx['spend'], $ctx['activatorId']);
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
