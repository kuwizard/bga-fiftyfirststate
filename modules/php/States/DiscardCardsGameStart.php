<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ConfirmTurnEndRules;

class DiscardCardsGameStart extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_DISCARD_CARDS_GAME_START,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            name: 'discardCardsGameStart',
            description: clienttranslate('Other players must choose 2 cards to discard'),
            descriptionMyTurn: clienttranslate('${you} must choose 2 cards to discard'),
            transitions: ['' => ST_NEXT_ROUND],
        );
    }

    public function getArgs(): array
    {
        return ConfirmTurnEndRules::args();
    }

    public function onEnteringState(): void
    {
        $this->gamestate->setAllPlayersMultiactive();
    }

    #[PossibleAction]
    public function actDiscardCardsGameStart(string $locationsIds): void
    {
        Snapshots::take();
        $locationsIdsArray = array_map(function ($locationsId) {
            return (int) $locationsId;
        }, explode(';', $locationsIds));
        $currentPlayer = Players::getCurrent();
        if (count($locationsIdsArray) !== 2 || count(array_unique($locationsIdsArray)) !== 2) {
            throw new VisibleSystemException('You have to discard exactly 2 Locations');
        }
        foreach ($locationsIdsArray as $locationId) {
            $this->game->checkOffered($locationId, $currentPlayer->getHand()->getIds());
        }
        $currentPlayer->discard($locationsIdsArray);
        Notifications::resourcesChanged($currentPlayer, ['card' => $currentPlayer->getHandAmount()]);
        foreach ($locationsIdsArray as $locationId) {
            Notifications::locationDiscarded($currentPlayer, Locations::get($locationId));
        }
        Notifications::discardTwoCards($currentPlayer);
        $this->gamestate->setPlayerNonMultiactive($currentPlayer->getId(), '');
    }

    public function zombie(int $playerId): void
    {
        $this->gamestate->setPlayerNonMultiactive($playerId, '');
    }
}
