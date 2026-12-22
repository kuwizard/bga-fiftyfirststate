<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\AfterWrecks;
use Bga\Games\Fiftyfirststate\Rules\NewTypeRules;
use Bga\Games\Fiftyfirststate\Rules\ResourceSourceRules;
use Bga\Games\Fiftyfirststate\Rules\WreckageMove;
use Bga\Games\Fiftyfirststate\Rules\WreckScope;

class ProcessSourceMap extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PROCESS_SOURCE_MAP,
            type: StateType::GAME,
            name: 'processSourceMap',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        $ctx = Stack::getCtx();
        $sourcesRaw = $ctx['sourcesRaw'] ?? null;
        $processed = $ctx['processed'] ?? [];
        $player = Players::getActive();
        while (count($sourcesRaw) > 0) {
            $sourceRaw = array_shift($sourcesRaw);
            $resource = array_key_first($sourceRaw);
            $sources = $sourceRaw[$resource];

            $onlyNotLocation = count($sources) === 1 && !isset($sources['locations']);
            $onlyLocation = count($sources) === 1 && isset($sources['locations']) && count($sources['locations']) === 1;
            $onlyJokerOnLocation = count($sources) === 1 && isset($sources['locationsWithJoker']) && count(
                    $sources['locationsWithJoker']
                ) === 1;
            if ($onlyNotLocation || $onlyLocation || $onlyJokerOnLocation) {
                if (isset($sources['faction'])) {
                    $sourceId = 0;
                } else if (isset($sources['locations'])) {
                    $sourceId = $sources['locations'][0]->getId();
                } else if (isset($sources['joker'])) {
                    $sourceId = $sources['joker'];
                } else {
                    $sourceId = $sources['locationsWithJoker'][0]->getId();
                    $resource = Resources::getJokerFor($resource);
                }
                if (!in_array($resource, [RESOURCE_DEAL, RESOURCE_ANY_OF_MAIN])) {
                    $processed[] = $sources['joker'] ?? $resource;
                }
                if ($resource === RESOURCE_DEAL) {
                    Stack::insertOnTopAndFinish(
                        ST_CHOOSE_DEAL_TO_LOSE,
                        ResourceSourceRules::getCommonChooseResourceData($ctx, $sourcesRaw, $processed)
                    );
                    break;
                } else if ($resource === RESOURCE_ANY_OF_MAIN) {
                    Stack::insertOnTopAndFinish(
                        ST_CHOOSE_RESOURCE_TO_SPEND,
                        [
                            'resources' => MAIN_RESOURCES_LIST,
                            ...ResourceSourceRules::getCommonChooseResourceData($ctx, $sourcesRaw, $processed),
                        ]
                    );
                    break;
                } else if ($resource === RESOURCE_CARD) {
                    Stack::insertOnTopAndFinish(
                        ST_DISCARD_LOCATION_FOR_RESOURCES,
                        ResourceSourceRules::getCommonChooseResourceData($ctx, $sourcesRaw, $processed)
                    );
                    break;
                } else {
                    ResourceSourceRules::decreaseResource($sourceId, $player, $resource, $ctx['activatorId']);
                }
            } else {
                Stack::insertOnTopAndFinish(ST_CHOOSE_RESOURCE_SOURCE, [
                    'resourceIcon' => $resource,
                    'sources' => $sources,
                    ...ResourceSourceRules::getCommonChooseResourceData($ctx, $sourcesRaw, $processed),
                ]);
                break;
            }
        }
        if (empty($sourcesRaw)
            && !Stack::isSomeAtomsIn(
                [
                    ST_CHOOSE_RESOURCE_SOURCE,
                    ST_CHOOSE_DEAL_TO_LOSE,
                    ST_CHOOSE_RESOURCE_TO_SPEND,
                    ST_DISCARD_LOCATION_FOR_RESOURCES,
                ]
            )) {
            // Paid: the Wrecks come next, and the gain after the last of them
            if (!empty($ctx['wrecks'])) {
                Stack::insertOnTopAndFinish(ST_CHOOSE_WRECK_TARGET, [
                    'picks' => $ctx['wrecks'],
                    'source' => $ctx['activatorId'],
                    'then' => AfterWrecks::afterAction($ctx['activatorId'], $ctx['bonus'], $processed)->toAtom(),
                ]);

                return;
            }
            $gotNewLocations = ResourceSourceRules::postActions($player, $processed);
            if ($ctx['activatorId']) {
                if ($ctx['activatorId'] < FACTION_NEW_YORK) {
                    // None for a Location of the Virtual Player
                    $owner = Players::getOwner($ctx['activatorId']);
                    if ($owner !== null && $owner->getId() !== $player->getId()) {
                        $victim = $owner;
                    }
                }
                Notifications::actionUsed(
                    $player,
                    $ctx['activatorId'],
                    $processed,
                    $ctx['bonus'],
                    $victim ?? null,
                    $ctx['isDeal'] ?? null,
                    $ctx['wrecked'] ?? []
                );
            }
            $drew = $gotNewLocations || ResourceSourceRules::gotNewLocations($ctx);
            $built = ResourceSourceRules::getBuiltLocation($ctx);
            if (!empty($built?->getBuildingWrecks())) {
                // The turn goes on with the Wrecks, the turn end is confirmed after the last one
                if ($drew) {
                    Snapshots::savepoint();
                }
                Stack::insertOnTop(ST_CHOOSE_WRECK_TARGET, [
                    'picks' => array_map(static fn(WreckScope $scope): string => $scope->value, $built->getBuildingWrecks()),
                    'source' => $built->getId(),
                    'then' => AfterWrecks::afterBuilding($built->getGainAfterBuildingWrecks())->toAtom(),
                ]);
                NewTypeRules::offerGains($player, $built);
                Stack::finishState();

                return;
            }
            if ($drew) {
                Snapshots::savepoint();
            } else {
                if (Stack::isSomeAtomsIn([ST_ACTIVATE_SECOND_TIME, ST_ACTIVATE_SPEND_WORKERS_AGAIN])) {
                    Globals::setAddConfirmTurnEnd(true);
                } else {
                    Stack::insertOnTop(ST_CONFIRM_TURN_END);
                }
            }
            if ($ctx['activatorId'] && $ctx['activatorId'] < FACTION_NEW_YORK) {
                Locations::get($ctx['activatorId'])->afterPayment($player);
            }
            // A Production produces when built (RB p.9)
            if ($built !== null) {
                WreckageMove::offerMove($player, $built);
                NewTypeRules::offerGains($player, $built);
            }
            Stack::finishState();
        }
    }
}
