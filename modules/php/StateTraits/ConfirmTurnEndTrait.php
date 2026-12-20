<?php

namespace Bga\Games\Fiftyfirststate\StateTraits;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

trait ConfirmTurnEndTrait
{
    public function argConfirmTurnEnd()
    {
        $player = Players::getActive();
        $showPassNextTurn = Stack::getCtx()['showPassNextTurn'] ?? true;
        return [
            'mayPlaceDefence' => $player ? $player->getResource(RESOURCE_DEFENCE) > 0 && $player->getBoard()->count() > 0 : null,
            'forceTimer' => Stack::getCtx()['forceTimer'] ?? false,
            'willPlayNextTurn' => $showPassNextTurn ? Globals::willPlayNextTurn() : null,
        ];
    }

    public function stConfirmTurnEnd()
    {
        Globals::setActionDone(true);
    }

    public function actConfirmTurnEnd()
    {
        Globals::setActionDone(false);
        Stack::finishState();
    }

    public function actResetTurn()
    {
        Snapshots::take();
        $this->undoRestorePoint();
        Resources::forget();
        $this->gamestate->reloadState();
    }
}
