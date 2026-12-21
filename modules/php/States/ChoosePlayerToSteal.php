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
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Rules\StealRules;

class ChoosePlayerToSteal extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_PLAYER_TO_STEAL,
            type: StateType::ACTIVE_PLAYER,
            name: 'choosePlayerToSteal',
            description: clienttranslate('${actplayer} must choose another player and a resource to take'),
            descriptionMyTurn: clienttranslate('${you} must choose another player and a resource to take'),
        );
    }

    public function getArgs(): array
    {
        $args = [];
        $ctx = Stack::getCtx();
        if ($ctx['state'] === ST_CREATE_RESOURCE_SOURCE_MAP) {
            // BGA framework, why do you ever call that if the state is ST_CREATE_RESOURCE_SOURCE_MAP???
            return [];
        }
        Players::getAllNonPassed(Players::getActiveId())->map(function (Player $player) use (&$args, $ctx) {
            $args[] = $this->getResourcesOfPlayer($player, $ctx['resourcesAllowed']);
        });
        return ['players' => $args, 'willPlayNextTurn' => Globals::willPlayNextTurn()];
    }

    private function getResourcesOfPlayer(Player $player, $resourcesAllowed): array
    {
        $resourcesPlayerHas = $player->getResourcesNotZero($resourcesAllowed);
        return [
            'playerId' => $player->getId(),
            'playerName' => $player->getName(),
            'resources' => array_values(ResourcesHelper::getResourceNames($resourcesPlayerHas)),
        ];
    }

    #[PossibleAction]
    public function actChoosePlayerToSteal(int $pId): void
    {
        Snapshots::take();
        $this->getOfferedVictim($pId);
        $ctx = Stack::getCtx();
        Stack::insertOnTopAndFinish(
            ST_CHOOSE_RESOURCE_TO_STEAL,
            [
                'victimId' => $pId,
                'resourcesAllowed' => $ctx['resourcesAllowed'],
                'activatorId' => $ctx['activatorId'],
                'spend' => $ctx['spend'],
            ],
        );
    }

    #[PossibleAction]
    public function actChoosePlayerAndResourceToSteal(string $resource, int $pId): void
    {
        Snapshots::take();
        $this->game->checkOffered($resource, $this->getOfferedVictim($pId)['resources']);
        $ctx = Stack::getCtx();
        $victim = Players::get($pId);
        StealRules::stealResourceFromPlayer($victim, $resource, $ctx['spend'], $ctx['activatorId']);
    }

    /** The victim's entry in the state args, with what may be taken from them. */
    private function getOfferedVictim(int $pId): array
    {
        $victims = array_column($this->getArgs()['players'], null, 'playerId');
        $this->game->checkOffered($pId, array_keys($victims));
        return $victims[$pId];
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
