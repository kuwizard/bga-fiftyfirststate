<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Rules\DevelopRules;

class DevelopChooseDestination extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_DEVELOP_CHOOSE_DESTINATION,
            type: StateType::ACTIVE_PLAYER,
            name: 'developChooseDestination',
            description: clienttranslate('${actplayer} must choose which card to replace'),
            descriptionMyTurn: clienttranslate('${you} must choose which card to replace'),
        );
    }

    public function getArgs(): array
    {
        $locationToBuildId = Stack::getCtx()['newLocationId'];
        $locationToBuild = Locations::get($locationToBuildId);
        $player = Players::getActive();
        $isToBuildVoid = in_array(ICON_VOID, $locationToBuild->getIcons());
        if (ResourcesHelper::getResourceType(Stack::getCtx()['resource']) === RESOURCE_DEVELOPMENT || $isToBuildVoid) {
            $possibleDestinations = $player->getBoard(true);
        } else {
            $possibleDestinations = $player->getBoard(true)->filter(
                function (Location $location) use ($locationToBuild) {
                    return $location->isRuined()
                        || in_array(ICON_VOID, $location->getIcons())
                        || !empty(array_intersect($location->getIcons(), $locationToBuild->getIcons()));
                }
            );
        }
        $cardWarning = in_array(RESOURCE_CARD, $locationToBuild->getBuildingBonus($player));
        return [
            'newLocationId' => null,
            'possibleDestinations' => [],
            '_private' => ['active' => [
                'newLocationId' => $locationToBuildId,
                'possibleDestinations' => DevelopRules::getMapWithCardConfirmation($possibleDestinations->getIds(), $cardWarning),
            ]],
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actDevelopChooseDestination(int $id): void
    {
        Snapshots::take();
        $destinations = $this->getArgs()['_private']['active']['possibleDestinations'];
        $this->game->checkOffered($id, array_keys($destinations));
        $resource = ResourcesHelper::getResourceType(Stack::getCtx()['resource']);
        if (!in_array($resource, [RESOURCE_BRICK, RESOURCE_DEVELOPMENT, RESOURCE_AMMO])) {
            throw new VisibleSystemException('Unexpected resource while developing: ' . $resource);
        }
        Stack::insertOnTopAndFinish(ST_CREATE_RESOURCE_SOURCE_MAP, [
            'spend' => [$resource],
            'bonus' => [RESOURCE_VP],
            'postActions' => [
                'type' => 'develop',
                'old' => $id,
                'id' => Stack::getCtx()['newLocationId'],
                'resource' => $resource,
            ],
        ]);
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
