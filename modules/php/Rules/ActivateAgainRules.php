<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;

/** What the two "activate again" states (45, 47) have in common. */
class ActivateAgainRules
{
    public static function addConfirmIfNeeded(): void
    {
        if (Globals::isAddConfirmTurnEnd()) {
            self::forgetConfirm();
            Stack::insertOnTop(ST_CONFIRM_TURN_END);
        }
    }

    /** For a zombie: the turn ends without the confirmation, and the next player must not get it. */
    public static function forgetConfirm(): void
    {
        Globals::setAddConfirmTurnEnd(false);
    }
}
