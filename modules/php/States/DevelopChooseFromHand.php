<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\DevelopRules;

class DevelopChooseFromHand extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_DEVELOP_CHOOSE_FROM_HAND,
            type: StateType::ACTIVE_PLAYER,
            name: 'developChooseFromHand',
            description: clienttranslate('${actplayer} must choose which card to develop'),
            descriptionMyTurn: clienttranslate('${you} must choose which card to develop'),
        );
    }

    public function getArgs(): array
    {
        $resource = ResourcesHelper::getResourceType(Stack::getCtx()['resource']);
        $availableLocationIds = DevelopRules::getLocationsAvailableToDevelop($resource)->getIds();
        return [
            'possibleHandIds' => [],
            '_private' => ['active' => [
                'possibleHandIds' => DevelopRules::getMapWithCardConfirmation($availableLocationIds, false),
            ]],
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actDevelopChooseFromHand(int $id): void
    {
        Snapshots::take();
        $this->game->checkOffered($id, array_keys($this->getArgs()['_private']['active']['possibleHandIds']));
        Stack::insertOnTopAndFinish(
            ST_DEVELOP_CHOOSE_DESTINATION,
            ['resource' => Stack::getCtx()['resource'], 'newLocationId' => $id]
        );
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
