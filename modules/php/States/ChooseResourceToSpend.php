<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ResourceSourceRules;
use Bga\Games\Fiftyfirststate\Game;

class ChooseResourceToSpend extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_RESOURCE_TO_SPEND,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseResourceToSpend',
            description: clienttranslate('${actplayer} must choose a resource to spend'),
            descriptionMyTurn: clienttranslate('${you} must choose a resource to spend'),
        );
    }

    public function getArgs(): array
    {
        $player = Players::getActive();
        $filteredResources = array_filter(Stack::getCtx()['resources'], function ($resource) use ($player) {
            return $player->getResource($resource, false) > 0;
        });
        return [
            'resources' => ResourcesHelper::getResourceNames(array_values($filteredResources)),
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actChooseResourceToSpend(string $resourceName): void
    {
        Snapshots::take();
        $this->game->checkOffered($resourceName, $this->getArgs()['resources']);
        $resourceType = ResourcesHelper::getResourceType($resourceName);
        $ctx = Stack::getCtx();
        $spend = empty($ctx['sourcesRaw']) ? [] : array_map('key', $ctx['sourcesRaw']);
        // Paid before the rest: a second "any of" (Map Trader) must not offer the same Good again
        ResourceSourceRules::addAtomToContinueProcessResources($ctx, [], ['spend' => array_merge([$resourceType], $spend)]);
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }
}
