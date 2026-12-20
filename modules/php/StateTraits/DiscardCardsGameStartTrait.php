<?php

namespace Bga\Games\Fiftyfirststate\StateTraits;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

trait DiscardCardsGameStartTrait
{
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
            $this->checkOffered($locationId, $currentPlayer->getHand()->getIds());
        }
        $currentPlayer->discard($locationsIdsArray);
        Notifications::resourcesChanged($currentPlayer, ['card' => $currentPlayer->getHandAmount()]);
        foreach ($locationsIdsArray as $locationId) {
            Notifications::locationDiscarded($currentPlayer, Locations::get($locationId));
        }
        Notifications::discardTwoCards($currentPlayer);
        $this->gamestate->setPlayerNonMultiactive($currentPlayer->getId(), '');
    }
}
