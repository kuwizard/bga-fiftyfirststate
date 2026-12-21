<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ResourceSourceRules;
use Bga\Games\Fiftyfirststate\Game;

class DiscardLocationForResources extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_DISCARD_LOCATION_FOR_RESOURCES,
            type: StateType::ACTIVE_PLAYER,
            name: 'discardLocationForResources',
            description: clienttranslate('${actplayer} must choose a card from hand to discard'),
            descriptionMyTurn: clienttranslate('${you} must choose a card from hand to discard'),
        );
    }

    #[PossibleAction]
    public function actDiscardLocation(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $this->game->checkOffered($id, $player->getHand()->getIds());
        $player->discardSingle($id);
        $location = Locations::get($id);
        Notifications::locationDiscarded($player, $location);
        $this->game->giveExtraTime($player->getId());
        ResourceSourceRules::addAtomToContinueProcessResources(Stack::getCtx(), [$location]);
    }

    #[PossibleAction]
    public function actDiscardConnection(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $this->game->checkOffered($id, Connections::getInLocation([LOCATION_HAND, $player->getId()])->getIds());
        $player->discardConnection($id);
        Notifications::connectionDiscarded($player, $id);
        $this->game->giveExtraTime($player->getId());
        Notifications::resourcesChanged($player, ['card' => $player->getHandAmount()]);
        ResourceSourceRules::addAtomToContinueProcessResources(Stack::getCtx(), []);
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }
}
