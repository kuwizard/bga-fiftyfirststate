<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Core;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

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
}
