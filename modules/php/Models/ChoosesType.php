<?php

namespace Bga\Games\Fiftyfirststate\Models;

/** A card that says "choose 1 Type": the Type paying the most is picked for the player, and logged (PLAN D-18) */
interface ChoosesType
{
    public function chosenType(Player $player): int;
}
