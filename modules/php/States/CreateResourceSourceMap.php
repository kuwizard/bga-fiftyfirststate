<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Rules\ResourceSourceRules;

class CreateResourceSourceMap extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CREATE_RESOURCE_SOURCE_MAP,
            type: StateType::GAME,
            name: 'createResourceSourceMap',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        $ctx = Stack::getCtx();
        $spend = $ctx['spend'];
        $player = Players::getActive();
        $sources = [];
        foreach ($spend as $resource) {
            if ($resource === RESOURCE_DEAL || $resource === RESOURCE_CARD) {
                $sources[] = [$resource => ['faction' => true]];
            } else {
                $joker = Resources::getJokerFor($resource);
                $sourcesSingle = [
                    'faction' => $player->getResource($resource) === 0 ? null : true,
                    'joker' => is_null($joker) || $player->getResource($joker) === 0 ? null : $joker,
                    'locations' => ResourceSourceRules::getPlayerLocationsWithResource($resource, $player),
                    'locationsWithJoker' => is_null($joker) ? null : ResourceSourceRules::getPlayerLocationsWithResource($joker, $player),
                ];
                foreach (array_keys($sourcesSingle) as $source) {
                    if (!$sourcesSingle[$source]) {
                        unset($sourcesSingle[$source]);
                    }
                }
                $sources[] = [$resource => $sourcesSingle];
            }
        }
        Stack::insertOnTopAndFinish(
            ST_PROCESS_SOURCE_MAP,
            ResourceSourceRules::getCommonChooseResourceData($ctx, $sources, $ctx['processed'] ?? null)
        );
    }
}
