<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Players;

class WorkersRules
{
    /** Spending 2 workers for a resource: from the action phase, or when offered again after the first time. */
    public static function spendWorkers(): void
    {
        if (Players::getActive()->getResource(RESOURCE_WORKER, false) < 2) {
            throw new VisibleSystemException('You need 2 workers to spend them');
        }
        if (Players::getActive()->getResource(RESOURCE_WORKER, false) > 3) {
            Stack::insertOnTop(ST_ACTIVATE_SPEND_WORKERS_AGAIN);
        }
        Stack::insertOnTopAndFinish(ST_SPEND_WORKERS);
    }
}
