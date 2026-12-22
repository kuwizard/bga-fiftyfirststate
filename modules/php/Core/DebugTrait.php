<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Core;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\WreckScope;

/* `debug_*` functions of Game, run from the Studio debug toolbar */
trait DebugTrait
{
    /** Takes back the last player action; call again to go further back. The log keeps its lines. */
    public function debug_undo(): void
    {
        if ($this->getBgaEnvironment() !== 'studio') {
            throw new VisibleSystemException('debug_undo is only available in Studio');
        }
        if (!Snapshots::restoreLast()) {
            Notifications::message('DEBUG undo: nothing to take back');

            return;
        }
        Notifications::message('DEBUG undo: one action taken back (stats are not restored)');
        Notifications::studioReload();
    }

    /**
     * Sends the active player to pick Wreck targets, then back to their Action turn.
     * `$scope`: own, opponent, any, or pair (own, then an opponent's).
     */
    public function debug_wreck(string $scope = 'own', int $count = 1): void
    {
        if ($this->getBgaEnvironment() !== 'studio') {
            throw new VisibleSystemException('debug_wreck is only available in Studio');
        }
        $scopes = $scope === 'pair' ? ['own', 'opponent'] : [$scope];
        if (array_diff($scopes, array_column(WreckScope::cases(), 'value')) !== [] || $count < 1) {
            throw new VisibleSystemException('Usage: debug_wreck own|opponent|any|pair, count of 1 or more');
        }
        if ($this->gamestate->getCurrentMainState()->name !== 'phaseThreeAction') {
            throw new VisibleSystemException('debug_wreck starts from an Action turn');
        }
        Stack::insertOnTop(ST_PHASE_THREE_ACTION);
        Stack::insertOnTopAndFinish(ST_CHOOSE_WRECK_TARGET, ['picks' => array_merge(...array_fill(0, $count, $scopes))]);
    }

    /** Puts the Wreckage cards `$from`…`$from + $count - 1` (card numbers) into the current player's hand. */
    public function debug_wreckageCards(int $from = 1, int $count = 10): void
    {
        if ($this->getBgaEnvironment() !== 'studio') {
            throw new VisibleSystemException('debug_wreckageCards is only available in Studio');
        }
        Locations::putWreckageInHand((int) $this->getCurrentPlayerId(), $from, $count);
        Notifications::studioReload();
    }
}
